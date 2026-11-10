<?php

namespace App\Modules\Payments\Services;

final class PaymobHmac
{
    public function concatenate(array $obj): string
    {
        $values = [
            $obj['amount_cents'] ?? '',
            $obj['created_at'] ?? '',
            $obj['currency'] ?? '',
            $this->bool($obj['error_occured'] ?? false),
            $this->bool($obj['has_parent_transaction'] ?? false),
            $obj['id'] ?? '',
            $obj['integration_id'] ?? '',
            $this->bool($obj['is_3d_secure'] ?? false),
            $this->bool($obj['is_auth'] ?? false),
            $this->bool($obj['is_capture'] ?? false),
            $this->bool($obj['is_refunded'] ?? false),
            $this->bool($obj['is_standalone_payment'] ?? false),
            $this->bool($obj['is_voided'] ?? false),
            $obj['order']['id'] ?? '',
            $obj['owner'] ?? '',
            $this->bool($obj['pending'] ?? false),
            $obj['source_data']['pan'] ?? '',
            $obj['source_data']['sub_type'] ?? '',
            $obj['source_data']['type'] ?? '',
            $this->bool($obj['success'] ?? false),
        ];

        return implode('', array_map(fn ($value) => (string) $value, $values));
    }

    public function valid(array $obj, string $given): bool
    {
        $calculated = hash_hmac('sha512', $this->concatenate($obj), (string) config('services.paymob.hmac_secret'));

        return $given !== '' && hash_equals($calculated, $given);
    }

    private function bool(mixed $value): string
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
    }
}
