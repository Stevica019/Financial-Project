<?php

namespace Tests\Feature;

use App\Models\RecurringRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class MobileAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function registration(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Alex',
            'email' => 'alex@example.com',
            'password' => 'a-long-test-password',
            'password_confirmation' => 'a-long-test-password',
            'device_name' => 'Pixel (android)',
        ], $overrides);
    }

    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_registration_returns_a_working_token_without_starting_a_session(): void
    {
        $response = $this->postJson('/api/mobile/register', $this->registration(['email' => 'Alex@Example.COM']))
            ->assertCreated()
            ->assertJsonPath('user.email', 'alex@example.com')
            ->assertJsonMissingPath('user.password');

        $user = User::sole();
        $this->assertGuest('web');
        $this->assertSame('Pixel (android)', PersonalAccessToken::sole()->name);
        $this->assertGreaterThan(0, $user->categories()->count(), 'Default categories are seeded.');

        $this->getJson('/api/settings', $this->bearer($response->json('token')))
            ->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_registration_uses_the_same_validation_as_the_web_app(): void
    {
        $this->postJson('/api/mobile/register', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password']);
        $this->postJson('/api/mobile/register', $this->registration(['password' => 'short', 'password_confirmation' => 'short']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        User::factory()->create(['email' => 'alex@example.com']);
        $this->postJson('/api/mobile/register', $this->registration(['email' => 'ALEX@example.com']))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_login_returns_a_token_and_hides_whether_the_email_exists(): void
    {
        $user = User::factory()->create(['email' => 'alex@example.com']);

        $token = $this->postJson('/api/mobile/login', ['email' => 'ALEX@example.com', 'password' => 'password', 'device_name' => 'Phone'])
            ->assertOk()->assertJsonPath('user.id', $user->id)->assertJsonMissingPath('user.password')->json('token');
        $this->assertGuest('web');
        $this->getJson('/api/user', $this->bearer($token))->assertOk()->assertJsonPath('id', $user->id);

        $wrong = $this->postJson('/api/mobile/login', ['email' => 'alex@example.com', 'password' => 'wrong-password'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $unknown = $this->postJson('/api/mobile/login', ['email' => 'unknown@example.com', 'password' => 'wrong-password'])
            ->assertUnprocessable();
        $this->assertSame($wrong->json(), $unknown->json());
        $this->assertSame(1, PersonalAccessToken::count());
    }

    public function test_login_and_registration_share_the_web_rate_limits(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/mobile/login', ['email' => 'alex@example.com', 'password' => 'wrong-password'])->assertUnprocessable();
        }
        $this->postJson('/api/mobile/login', ['email' => 'alex@example.com', 'password' => 'wrong-password'])
            ->assertStatus(429)->assertHeader('Retry-After');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/mobile/register', [])->assertUnprocessable();
        }
        $this->postJson('/api/mobile/register', [])->assertStatus(429);
    }

    public function test_forged_forwarded_for_entries_cannot_reset_the_login_limit_behind_render(): void
    {
        // Render: client -> Cloudflare (104.22.17.40) -> Render proxy (10.x) -> app. Each
        // proxy appends, so anything left of the address Cloudflare saw is client-controlled.
        $viaRender = fn (string $forwardedFor) => $this->withServerVariables([
            'REMOTE_ADDR' => '10.21.157.68',
            'HTTP_X_FORWARDED_FOR' => $forwardedFor,
        ]);
        $wrong = ['email' => 'alex@example.com', 'password' => 'wrong-password'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $viaRender("203.0.113.{$attempt}, 198.51.100.7, 104.22.17.40")->postJson('/api/mobile/login', $wrong)->assertUnprocessable();
        }
        $viaRender('203.0.113.99, 198.51.100.7, 104.22.17.40')->postJson('/api/mobile/login', $wrong)->assertStatus(429);

        // A different real client is limited separately.
        $viaRender('198.51.100.8, 104.22.17.40')->postJson('/api/mobile/login', $wrong)->assertUnprocessable();
    }

    public function test_logout_deletes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $phone = $user->createToken('Phone')->plainTextToken;
        $tablet = $user->createToken('Tablet')->plainTextToken;

        $this->postJson('/api/mobile/logout', [], $this->bearer($phone))->assertNoContent();
        Auth::forgetGuards();

        $this->getJson('/api/settings', $this->bearer($phone))->assertUnauthorized();
        Auth::forgetGuards();
        $this->getJson('/api/settings', $this->bearer($tablet))->assertOk();
        $this->assertSame(['Tablet'], PersonalAccessToken::pluck('name')->all());
    }

    public function test_tokens_only_reach_their_owners_finances(): void
    {
        $owner = User::factory()->create(['currency' => 'EUR', 'timezone' => 'UTC']);
        $account = $owner->accounts()->create(['name' => 'Bank', 'type' => 'checking', 'opening_balance' => 0, 'opening_date' => '2026-01-01', 'is_active' => true]);
        $intruder = User::factory()->create()->createToken('Phone')->plainTextToken;

        $this->getJson('/api/accounts/'.$account->id, $this->bearer($intruder))->assertNotFound();
        $this->getJson('/api/accounts', $this->bearer($intruder))->assertOk()->assertJsonCount(0, 'data');
        Auth::forgetGuards();
        $this->getJson('/api/accounts')->assertUnauthorized();
    }

    public function test_cron_endpoint_is_hidden_unless_the_secret_matches(): void
    {
        config(['finance.cron_secret' => '']);
        $this->postJson('/api/cron/recurring', [], $this->bearer(''))->assertNotFound();

        config(['finance.cron_secret' => 'a-long-random-secret']);
        $this->postJson('/api/cron/recurring')->assertNotFound();
        $this->postJson('/api/cron/recurring', [], $this->bearer('wrong'))->assertNotFound();
    }

    public function test_cron_endpoint_generates_due_recurring_entries(): void
    {
        config(['finance.cron_secret' => 'a-long-random-secret']);
        $this->travelTo(now('UTC')->setDate(2026, 3, 31)->setTime(12, 0));
        $user = User::factory()->create(['currency' => 'EUR', 'timezone' => 'UTC']);
        $account = $user->accounts()->create(['name' => 'Bank', 'type' => 'checking', 'opening_balance' => 0, 'opening_date' => '2026-01-01', 'is_active' => true]);
        $category = $user->categories()->create(['name' => 'Rent', 'name_key' => 'rent', 'type' => 'expense']);
        $user->recurringRules()->save(new RecurringRule([
            'account_id' => $account->id, 'category_id' => $category->id, 'type' => 'expense', 'amount' => 50000,
            'description' => 'Rent', 'frequency' => 'monthly', 'start_date' => '2026-01-31',
            'next_execution_date' => '2026-01-31', 'is_active' => true,
        ]));

        $this->postJson('/api/cron/recurring', [], $this->bearer('a-long-random-secret'))
            ->assertOk()->assertJsonPath('processed', 3);
        $this->assertSame(3, $user->transactions()->count());

        // A repeated call finds nothing new to create.
        $this->postJson('/api/cron/recurring', [], $this->bearer('a-long-random-secret'))
            ->assertOk()->assertJsonPath('processed', 0);
    }
}
