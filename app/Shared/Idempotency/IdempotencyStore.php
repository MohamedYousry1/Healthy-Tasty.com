<?php

namespace App\Shared\Idempotency;

use App\Shared\Http\BusinessException;
use Illuminate\Support\Facades\DB;

final class IdempotencyStore
{
    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>|null
     */
    public function replay(string $actorType, string $actorKey, string $key, string $hash): ?array
    {
        $row = DB::table('idempotency_keys')
            ->where('actor_type', $actorType)
            ->where('actor_key', $actorKey)
            ->where('idempotency_key', $key)
            ->first();

        if ($row === null) {
            return null;
        }

        if ($row->request_hash !== $hash) {
            throw new BusinessException('idempotency_conflict', [
                'ar' => 'مفتاح التكرار مستخدم بجسم مختلف',
                'en' => 'Idempotency key was already used with a different body',
            ], 409);
        }

        return json_decode($row->response_body, true);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    public function store(string $actorType, string $actorKey, string $key, string $hash, int $status, array $response): void
    {
        DB::table('idempotency_keys')->insert([
            'actor_type' => $actorType,
            'actor_key' => $actorKey,
            'idempotency_key' => $key,
            'request_hash' => $hash,
            'response_code' => $status,
            'response_body' => json_encode($response),
            'created_at' => now(),
        ]);
    }
}
