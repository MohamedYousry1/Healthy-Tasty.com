<?php

namespace App\Modules\Orders\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Actions\OrderWorkflow;
use App\Modules\Orders\Models\Order;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\BusinessException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class OrderAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Order::query()->orderByDesc('id');
        foreach (['status', 'payment_method', 'governorate_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->query($field));
            }
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->query('date_to'));
        }
        if ($request->filled('q')) {
            $term = (string) $request->query('q');
            $query->where(fn ($inner) => $inner->where('number', 'like', '%'.$term.'%')->orWhere('guest_mobile', 'like', '%'.$term.'%'));
        }
        $page = $query->paginate(min(100, max(1, (int) $request->query('per_page', 20))));

        return ApiResponse::ok(collect($page->items())->map(fn (Order $order) => $this->card($order))->all(), [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function show(string $number): JsonResponse
    {
        return ApiResponse::ok($this->card($this->order($number)->load('lines')));
    }

    public function status(Request $request, string $number, OrderWorkflow $workflow): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string'],
            'note' => ['nullable', 'string'],
        ]);
        $order = $workflow->transition($this->order($number), $data['status'], $request->user()?->id, $data['note'] ?? null);

        return ApiResponse::ok($this->card($order));
    }

    public function tracking(Request $request, string $number): JsonResponse
    {
        $data = $request->validate(['tracking_number' => ['required', 'string']]);
        $order = $this->order($number);
        $order->update(['tracking_number' => $data['tracking_number']]);

        return ApiResponse::ok($this->card($order->fresh()));
    }

    public function note(Request $request, string $number): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string']]);
        $order = $this->order($number);
        DB::table('order_notes')->insert([
            'order_id' => $order->id,
            'admin_id' => $request->user()->id,
            'body' => $data['body'],
            'created_at' => now(),
        ]);

        return ApiResponse::ok(['status' => 'ok'], status: 201);
    }

    public function decide(Request $request, int $id, OrderWorkflow $workflow): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'note' => ['nullable', 'string'],
        ]);
        $order = $workflow->decideReturn($id, $data['decision'], $request->user()?->id, $data['note'] ?? null);

        return ApiResponse::ok($this->card($order));
    }

    public function collectCod(string $number): JsonResponse
    {
        $order = $this->order($number);
        if ($order->payment_method !== 'cod' || $order->payment_status !== 'cod_pending') {
            throw new BusinessException('invalid_status_transition', [
                'ar' => 'لا يمكن تحصيل هذا الطلب',
                'en' => 'This order cannot be collected',
            ], 409);
        }
        $order->update(['payment_status' => 'cod_collected']);
        $order->payments()->update(['status' => 'cod_collected']);

        return ApiResponse::ok($this->card($order->fresh()));
    }

    public function invoice(string $number, OrderWorkflow $workflow): Response
    {
        return response($workflow->invoice($this->order($number)), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function waybill(string $number, OrderWorkflow $workflow): Response
    {
        return response($workflow->waybill($this->order($number)), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private function order(string $number): Order
    {
        return Order::query()->where('number', $number)->firstOrFail();
    }

    private function card(Order $order): array
    {
        return [
            'number' => $order->number,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
            'total_piasters' => (int) $order->total_piasters,
            'tracking_number' => $order->tracking_number,
            'governorate_id' => $order->governorate_id,
            'address_snapshot' => $order->address_snapshot,
        ];
    }
}
