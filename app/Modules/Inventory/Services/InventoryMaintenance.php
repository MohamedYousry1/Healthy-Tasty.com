<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Identity\Models\Admin;
use App\Modules\Inventory\Mail\AdminAlertMail;
use App\Modules\Inventory\Models\AdminNotification;
use App\Modules\Inventory\Models\Batch;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class InventoryMaintenance
{
    public function expireBatches(): int
    {
        $today = now(config('store.timezone'))->toDateString();
        $count = 0;
        Batch::query()
            ->whereDate('expires_on', '<', $today)
            ->where('qty_on_hand', '>', 0)
            ->where('qty_reserved', 0)
            ->orderBy('id')
            ->each(function (Batch $batch) use (&$count) {
                $expired = DB::transaction(function () use ($batch) {
                    $locked = Batch::query()->whereKey($batch->id)->lockForUpdate()->first();
                    if ($locked === null || (int) $locked->qty_reserved !== 0 || (int) $locked->qty_on_hand === 0) {
                        return false;
                    }
                    $qty = (int) $locked->qty_on_hand;
                    $locked->movements()->create([
                        'product_variant_id' => $locked->product_variant_id,
                        'type' => 'expired',
                        'qty_delta' => -$qty,
                        'note' => 'expired',
                        'created_at' => now(),
                    ]);
                    $locked->update(['qty_on_hand' => 0]);
                    Cache::forget('catalog:qty:'.$locked->product_variant_id);

                    return true;
                });
                if ($expired) {
                    $count++;
                }
            });

        return $count;
    }

    public function raiseAlerts(): int
    {
        $today = now(config('store.timezone'));
        $date = $today->toDateString();
        $created = 0;
        $windows = ['expiry_30' => 30, 'expiry_60' => 60, 'expiry_90' => 90];
        foreach ($windows as $type => $days) {
            $until = $today->copy()->addDays($days)->toDateString();
            Batch::query()
                ->where('qty_on_hand', '>', 0)
                ->whereDate('expires_on', '>=', $date)
                ->whereDate('expires_on', '<=', $until)
                ->orderBy('id')
                ->each(function (Batch $batch) use ($type, $date, $days, &$created) {
                    if ($this->notify(
                        $type,
                        'batch',
                        (int) $batch->id,
                        $date,
                        'صلاحية خلال '.$days.' يومًا',
                        'Batch '.$batch->id.' expires on '.$batch->expires_on->toDateString().' / الدفعة تنتهي في '.$batch->expires_on->toDateString(),
                    )) {
                        $created++;
                    }
                });
        }

        $gateway = app(InventoryGateway::class);
        \App\Modules\Catalog\Models\ProductVariant::query()
            ->where('reorder_qty', '>', 0)
            ->orderBy('id')
            ->each(function ($variant) use ($gateway, $date, &$created) {
                $available = $gateway->availableQty((int) $variant->id);
                if ($available >= (int) $variant->reorder_qty) {
                    return;
                }
                if ($this->notify(
                    'low_stock',
                    'variant',
                    (int) $variant->id,
                    $date,
                    'نقص مخزون',
                    'SKU '.$variant->sku.' available '.$available.' below reorder '.$variant->reorder_qty,
                )) {
                    $created++;
                }
            });

        return $created;
    }

    private function notify(string $type, string $subjectType, int $subjectId, string $date, string $title, string $body): bool
    {
        $exists = AdminNotification::query()
            ->where('type', $type)
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->whereDate('alert_on', $date)
            ->exists();
        if ($exists) {
            return false;
        }
        try {
            $notification = AdminNotification::query()->create([
                'type' => $type,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'alert_on' => $date,
                'title' => $title,
                'body' => $body,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
        $this->mail($notification);

        return true;
    }

    private function mail(AdminNotification $notification): void
    {
        if (config('mail.default') !== 'smtp') {
            return;
        }
        foreach (Admin::query()->pluck('email') as $email) {
            try {
                Mail::to($email)->send(new AdminAlertMail($notification));
            } catch (\Throwable) {
                // A mail failure keeps the stored notification.
            }
        }
    }
}
