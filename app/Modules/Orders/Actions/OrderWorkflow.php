<?php

namespace App\Modules\Orders\Actions;

use App\Modules\Content\Models\StoreSetting;
use App\Modules\Identity\Models\Customer;
use App\Modules\Inventory\Services\InventoryGateway;
use App\Modules\Marketing\Services\MarketingGateway;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\ReturnRequest;
use App\Modules\Payments\Services\PaymobClient;
use App\Shared\Http\BusinessException;
use App\Shared\Money\Piasters;
use Illuminate\Support\Facades\DB;

final class OrderWorkflow
{
    public function __construct(
        private InventoryGateway $inventory,
        private MarketingGateway $marketing,
        private PaymobClient $paymob,
    ) {}

    public function cancel(Order $order, string $reason, ?string $mobile = null): Order
    {
        if ($mobile !== null) {
            $expected = $order->guest_mobile ?: $order->customer?->mobile;
            if ($expected !== $mobile) {
                throw new BusinessException('not_found', [
                    'ar' => 'الطلب غير موجود',
                    'en' => 'Order was not found',
                ], 404);
            }
        }
        if (! in_array($order->status, ['confirmed', 'being_prepared'], true)) {
            throw new BusinessException('invalid_status_transition', [
                'ar' => 'لا يمكن إلغاء الطلب في هذه الحالة',
                'en' => 'The order cannot be cancelled in this status',
            ], 409);
        }

        return DB::transaction(function () use ($order, $reason) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->inventory->release($order);
            $this->marketing->forOrder($order);
            $this->marketing->releasePromotions();
            $paymentStatus = $order->payment_status;
            if ($order->payment_method === 'cod' && $paymentStatus === 'cod_pending') {
                $paymentStatus = 'unpaid';
            } elseif (in_array($paymentStatus, ['cod_collected', 'paid'], true)) {
                $paymentStatus = 'refund_pending';
            }
            $from = $order->status;
            $order->update([
                'status' => 'cancelled',
                'payment_status' => $paymentStatus,
                'cancelled_at' => now(),
            ]);
            $order->payments()->update(['status' => $paymentStatus]);
            $this->history($order, $from, 'cancelled', null, $reason);
            ReturnRequest::query()->create([
                'order_id' => $order->id,
                'type' => 'cancellation',
                'reason' => $reason,
                'status' => 'approved',
            ]);
            if ($paymentStatus === 'refund_pending' && $order->payment_method === 'paymob') {
                $this->paymob->refund($order->fresh());
            }

            return $order->fresh();
        });
    }

    public function requestReturn(Order $order, string $reason, bool $unopened): Order
    {
        if ($order->status !== 'delivered') {
            throw new BusinessException('invalid_status_transition', [
                'ar' => 'الاسترجاع بعد التسليم فقط',
                'en' => 'A return is only available after delivery',
            ], 409);
        }
        if (! $unopened) {
            throw new BusinessException('opened_not_returnable', [
                'ar' => 'المنتج المفتوح غير قابل للاسترجاع',
                'en' => 'An opened product cannot be returned',
            ], 422);
        }
        $hours = (int) StoreSetting::current()->return_window_hours;
        if ($order->delivered_at === null || $order->delivered_at->copy()->addHours($hours)->isPast()) {
            throw new BusinessException('return_window_closed', [
                'ar' => 'انتهت مهلة الاسترجاع',
                'en' => 'The return window has closed',
            ], 422);
        }

        return DB::transaction(function () use ($order, $reason) {
            $from = $order->status;
            $order->update(['status' => 'return_requested', 'unopened_ack' => true]);
            ReturnRequest::query()->create([
                'order_id' => $order->id,
                'type' => 'return',
                'reason' => $reason,
                'unopened_ack' => true,
                'status' => 'pending',
            ]);
            $this->history($order, $from, 'return_requested', null, $reason);

            return $order->fresh();
        });
    }

    public function transition(Order $order, string $to, ?int $adminId, ?string $note = null): Order
    {
        $allowed = [
            'confirmed' => ['being_prepared', 'cancelled'],
            'being_prepared' => ['out_for_delivery', 'cancelled'],
            'out_for_delivery' => ['delivered'],
            'delivered' => ['return_requested'],
            'return_requested' => ['returned', 'delivered'],
        ];
        $from = $order->status;
        if (! in_array($to, $allowed[$from] ?? [], true)) {
            throw new BusinessException('invalid_status_transition', [
                'ar' => 'انتقال الحالة غير مسموح',
                'en' => 'This status transition is not allowed',
            ], 409);
        }

        return DB::transaction(function () use ($order, $from, $to, $adminId, $note) {
            if ($to === 'cancelled') {
                return $this->cancel($order, $note ?: 'cancelled');
            }
            $payload = ['status' => $to];
            if ($to === 'delivered') {
                $payload['delivered_at'] = now();
            }
            $order->update($payload);
            $this->history($order, $from, $to, $adminId, $note);
            if ($to === 'returned') {
                $this->inventory->release($order->fresh());
            }

            return $order->fresh();
        });
    }

    public function decideReturn(int $id, string $decision, ?int $adminId, ?string $note): Order
    {
        $request = ReturnRequest::query()->findOrFail($id);
        $order = $request->order()->firstOrFail();
        if ($decision === 'approved') {
            $order = $this->transition($order, 'returned', $adminId, $note);
            $request->update(['status' => 'approved', 'admin_id' => $adminId, 'resolution_note' => $note]);
            if ($order->payment_method === 'paymob' && $order->payment_status === 'paid') {
                $order->update(['payment_status' => 'refund_pending']);
                $this->paymob->refund($order->fresh());
            }

            return $order->fresh();
        }
        if ($decision === 'rejected' && $order->status === 'return_requested') {
            $order = $this->transition($order, 'delivered', $adminId, $note);
        }
        $request->update(['status' => 'rejected', 'admin_id' => $adminId, 'resolution_note' => $note]);

        return $order->fresh();
    }

    public function track(string $number, string $mobile): array
    {
        $order = Order::query()->with(['lines', 'customer'])->where('number', $number)->first();
        $expected = $order?->guest_mobile ?: $order?->customer?->mobile;
        if ($order === null || $expected !== $mobile) {
            throw new BusinessException('not_found', [
                'ar' => 'الطلب غير موجود',
                'en' => 'Order was not found',
            ], 404);
        }

        return [
            'number' => $order->number,
            'status' => $order->status,
            'tracking_number' => $order->tracking_number,
            'lines' => $order->lines->map(fn ($line) => [
                'name' => ['ar' => $line->product_name_ar, 'en' => $line->product_name_en],
                'qty' => (int) $line->qty,
            ])->all(),
        ];
    }

    public function invoice(Order $order): string
    {
        $order->load('lines');
        $rows = '';
        foreach ($order->lines as $line) {
            $rows .= '<tr><td>'.e($line->product_name_ar).' / '.e($line->product_name_en).'</td><td>'.(int) $line->qty.'</td><td>'.Piasters::display((int) $line->line_total_piasters).'</td></tr>';
        }
        $address = e(($order->address_snapshot['governorate']['ar'] ?? '').' '.($order->address_snapshot['area']['ar'] ?? '').' '.$order->address_line);
        $tax = number_format(((int) StoreSetting::current()->tax_rate_bp) / 100, 2, '.', '');

        return '<!doctype html><html><body><h1>'.e($order->number).'</h1><p>'.$address.'</p><table>'.$rows.'</table><p>Shipping '.Piasters::display((int) $order->shipping_fee_piasters).'</p><p>Tax rate '.$tax.'%</p><p>Total '.Piasters::display((int) $order->total_piasters).'</p></body></html>';
    }

    public function waybill(Order $order): string
    {
        $snap = $order->address_snapshot ?? [];
        $address = e(($snap['governorate']['ar'] ?? '').' / '.($snap['governorate']['en'] ?? '').' '.($snap['area']['ar'] ?? '').' '.$order->address_line.' '.$order->building.' '.$order->floor.' '.$order->apartment);

        return '<!doctype html><html><body><h1>Waybill '.e($order->number).'</h1><p>'.$address.'</p><p>Tracking '.e((string) $order->tracking_number).'</p></body></html>';
    }

    public function owns(Order $order, Customer $customer): void
    {
        if ((int) $order->customer_id !== (int) $customer->id) {
            throw new BusinessException('not_found', [
                'ar' => 'الطلب غير موجود',
                'en' => 'Order was not found',
            ], 404);
        }
    }

    private function history(Order $order, ?string $from, string $to, ?int $adminId, ?string $note): void
    {
        DB::table('order_status_histories')->insert([
            'order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'admin_id' => $adminId,
            'note' => $note,
            'created_at' => now(),
        ]);
    }
}
