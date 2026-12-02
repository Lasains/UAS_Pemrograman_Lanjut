<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard.barista', absolute: false));
    }

    public function test_users_are_redirected_based_on_role_after_login(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $this->post('/login', ['email' => $owner->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard.owner', absolute: false));
        $this->post('/logout');

        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $this->post('/login', ['email' => $supervisor->email, 'password' => 'password'])
            ->assertRedirect(route('inventory.index', absolute: false));
    }

    public function test_barista_cannot_access_owner_dashboard(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);

        $this->actingAs($barista)
            ->get('/dashboard/owner')
            ->assertStatus(403);
    }

    public function test_barista_can_access_waste_report_page(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);

        $this->actingAs($barista)
            ->get(route('waste-logs.create'))
            ->assertStatus(200);
    }

    public function test_barista_can_access_stock_usage_page(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);

        $this->actingAs($barista)
            ->get(route('stock-usages.index'))
            ->assertStatus(200);
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_authenticated_routes_send_anti_cache_headers_and_block_post_logout_access(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);

        $dashboardResponse = $this->actingAs($barista)->get(route('dashboard.barista'));
        $dashboardResponse->assertOk();
        $cacheControl = (string) $dashboardResponse->headers->get('Cache-Control');

        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);
        $this->assertStringContainsString('must-revalidate', $cacheControl);
        $this->assertStringContainsString('max-age=0', $cacheControl);
        $this->assertSame('no-cache', $dashboardResponse->headers->get('Pragma'));
        $this->assertTrue((bool) ($dashboardResponse->viewData('page')['encryptHistory'] ?? false));

        $profileResponse = $this->actingAs($barista)->get(route('profile.edit'));
        $profileResponse->assertOk();
        $this->assertStringContainsString('no-store', (string) $profileResponse->headers->get('Cache-Control'));

        $logoutResponse = $this->actingAs($barista)->post('/logout');
        $logoutResponse->assertRedirect('/');
        $this->assertGuest();

        $loginAfterLogout = $this->get(route('login'));
        $loginAfterLogout->assertOk();
        $this->assertTrue((bool) ($loginAfterLogout->viewData('page')['clearHistory'] ?? false));

        $this->get(route('dashboard.barista'))->assertRedirect(route('login'));
    }
}
