<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('endpoints')]
class AllEndpointsSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_api_route_responds_without_a_server_error(): void
    {
        $this->seed();
        $admin = \App\Modules\Identity\Models\Admin::query()->first();
        $admin->password = 'password';
        $admin->save();
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'admin@healthy-testy.local',
            'password' => 'password',
        ])->assertOk()->json('data.token');

        $failures = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/v1')) {
                continue;
            }
            $method = collect($route->methods())->first(fn ($item) => in_array($item, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true));
            if ($method === null) {
                continue;
            }
            $path = '/'.preg_replace('/\{key\}/', 'about', $uri);
            $path = preg_replace('/\{number\}/', 'HT-MISSING', $path);
            $path = preg_replace('/\{[^}]+\}/', '1', $path);
            if (str_contains($path, '/admin/reports/overview')) {
                $path .= '?period=month';
            }
            if (str_contains($path, '/sales/export')) {
                $path .= '?format=xlsx';
            }
            $headers = [];
            if (str_contains($path, '/admin/') && ! str_ends_with($path, '/admin/auth/login')) {
                $headers['Authorization'] = 'Bearer '.$token;
            }
            $response = $this->withHeaders($headers)->json($method, $path, []);
            $this->flushHeaders();
            if ($response->status() >= 500) {
                $failures[] = $method.' '.$path.' -> '.$response->status().' '.$response->getContent();
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
    }
}
