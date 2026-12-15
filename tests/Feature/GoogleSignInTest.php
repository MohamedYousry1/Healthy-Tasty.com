<?php

namespace Tests\Feature;

use App\Modules\Identity\Models\Customer;
use App\Modules\Identity\Notifications\CustomerVerifyEmail;
use App\Modules\Identity\Services\GoogleIdToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_google_sign_in_creates_a_verified_customer(): void
    {
        $response = $this->google('sub-new', 'soha@example.com', 'Soha');

        $response->assertOk()
            ->assertJsonPath('data.customer.email', 'soha@example.com')
            ->assertJsonPath('data.customer.name', 'Soha')
            ->assertJsonPath('data.customer.email_verified', true)
            ->assertJsonPath('data.customer.mobile', null);

        $customer = Customer::query()->where('email', 'soha@example.com')->first();
        $this->assertNotNull($customer);
        $this->assertSame('sub-new', $customer->google_sub);
        $this->assertNotNull($customer->email_verified_at);
        $this->assertSame(1, Customer::query()->count());
    }

    public function test_google_sign_in_links_a_verified_password_account(): void
    {
        $customer = $this->customer(['email_verified_at' => now()]);
        $existing = $customer->createToken('customer', ['customer'])->plainTextToken;

        $response = $this->google('sub-link', 'soha@example.com');

        $response->assertOk()
            ->assertJsonPath('data.customer.id', $customer->id)
            ->assertJsonPath('data.customer.email_verified', true);
        $this->assertSame('sub-link', $customer->fresh()->google_sub);
        $this->assertTrue(Hash::check('secret12', (string) $customer->fresh()->password));

        $this->flushHeaders();
        $this->withToken($existing)->getJson('/api/v1/customer/me')->assertOk();
        $this->flushHeaders();
        $this->postJson('/api/v1/auth/login', [
            'email' => 'soha@example.com',
            'password' => 'secret12',
        ])->assertOk();
    }

    public function test_google_sign_in_rejects_an_email_linked_to_another_google_account(): void
    {
        $customer = $this->customer([
            'google_sub' => 'sub-existing',
            'email_verified_at' => now(),
        ]);

        $this->google('sub-other', 'soha@example.com')
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', 'conflict');

        $fresh = $customer->fresh();
        $this->assertSame('sub-existing', $fresh->google_sub);
        $this->assertTrue(Hash::check('secret12', (string) $fresh->password));
        $this->assertSame(1, Customer::query()->count());
    }

    public function test_google_sign_in_claims_an_unverified_account_and_revokes_its_sessions(): void
    {
        Notification::fake();
        $customer = $this->customer();
        $existing = $customer->createToken('customer', ['customer'])->plainTextToken;

        $response = $this->google('sub-claim', 'soha@example.com');

        $response->assertOk()
            ->assertJsonPath('data.customer.id', $customer->id)
            ->assertJsonPath('data.customer.email_verified', true);

        $fresh = $customer->fresh();
        $this->assertSame('sub-claim', $fresh->google_sub);
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertFalse(Hash::check('secret12', (string) $fresh->password));
        Notification::assertNothingSent();

        $this->flushHeaders();
        $this->withToken($existing)->getJson('/api/v1/customer/me')->assertUnauthorized();
        $this->flushHeaders();
        $this->postJson('/api/v1/auth/login', [
            'email' => 'soha@example.com',
            'password' => 'secret12',
        ])->assertUnauthorized();
        $this->withToken($response->json('data.token'))->getJson('/api/v1/customer/me')->assertOk();
    }

    public function test_changing_email_detaches_google_and_revokes_sessions(): void
    {
        Notification::fake();
        $customer = $this->customer([
            'google_sub' => 'sub-old',
            'email_verified_at' => now(),
        ]);
        $existing = $customer->createToken('customer', ['customer'])->plainTextToken;

        $this->withToken($existing)->patchJson('/api/v1/customer/me', [
            'email' => 'other@example.com',
        ])->assertOk()
            ->assertJsonPath('data.email', 'other@example.com')
            ->assertJsonPath('data.email_verified', false);

        $fresh = $customer->fresh();
        $this->assertSame('other@example.com', $fresh->email);
        $this->assertNull($fresh->google_sub);
        $this->assertNull($fresh->email_verified_at);
        $this->assertFalse(Hash::check('secret12', (string) $fresh->password));
        $this->assertSame(0, $fresh->tokens()->count());
        Notification::assertSentTo($fresh, CustomerVerifyEmail::class);

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->withToken($existing)->getJson('/api/v1/customer/me')->assertUnauthorized();
        $this->flushHeaders();
        $this->postJson('/api/v1/auth/login', [
            'email' => 'other@example.com',
            'password' => 'secret12',
        ])->assertUnauthorized();

        $this->flushHeaders();
        $claimed = $this->google('sub-owner', 'other@example.com');
        $claimed->assertOk()
            ->assertJsonPath('data.customer.id', $customer->id)
            ->assertJsonPath('data.customer.email_verified', true);
        $this->assertSame('sub-owner', $customer->fresh()->google_sub);
    }

    private function customer(array $overrides = []): Customer
    {
        return Customer::query()->create(array_merge([
            'name' => 'Soha',
            'email' => 'soha@example.com',
            'mobile' => null,
            'password' => 'secret12',
        ], $overrides));
    }

    private function google(string $sub, string $email, string $name = 'Soha'): \Illuminate\Testing\TestResponse
    {
        $this->app->instance(GoogleIdToken::class, new class($sub, $email, $name) extends GoogleIdToken
        {
            public function __construct(
                private string $sub,
                private string $email,
                private string $name,
            ) {}

            public function verify(string $idToken): array
            {
                return [
                    'sub' => $this->sub,
                    'email' => $this->email,
                    'email_verified' => true,
                    'name' => $this->name,
                ];
            }
        });

        return $this->postJson('/api/v1/auth/google', ['id_token' => 'test-token']);
    }
}
