<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Ingredient;
use App\Models\IngredientBatch;
use App\Models\StockUsage;
use App\Models\User;
use App\Models\WasteLog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_user_with_stock_usage_history_cannot_delete_account(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);
        $batch = $this->createTestBatch('BCH-PROF-USAGE');

        StockUsage::create([
            'ingredient_batch_id' => $batch->id,
            'user_id'             => $barista->id,
            'quantity_used'       => 1,
            'usage_date'          => Carbon::today()->toDateString(),
            'is_fefo_compliant'   => true,
        ]);

        $response = $this
            ->actingAs($barista)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasErrors('account')
            ->assertRedirect('/profile');

        $this->assertNotNull($barista->fresh());
        $this->assertAuthenticatedAs($barista);
    }

    public function test_user_with_waste_log_history_cannot_delete_account(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $batch = $this->createTestBatch('BCH-PROF-WASTE');

        $wasteLog = new WasteLog([
            'ingredient_batch_id' => $batch->id,
            'reported_by'         => $barista->id,
            'waste_quantity'      => 1,
            'reason'              => 'Basi saat pemeriksaan shift',
            'status'              => 'approved',
        ]);
        $wasteLog->approved_by = $supervisor->id;
        $wasteLog->financial_loss = 15000;
        $wasteLog->save();

        $reporterResponse = $this
            ->actingAs($barista)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $reporterResponse
            ->assertSessionHasErrors('account')
            ->assertRedirect('/profile');

        $this->assertNotNull($barista->fresh());
        $this->assertAuthenticatedAs($barista);

        $approverResponse = $this
            ->actingAs($supervisor)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $approverResponse
            ->assertSessionHasErrors('account')
            ->assertRedirect('/profile');

        $this->assertNotNull($supervisor->fresh());
        $this->assertAuthenticatedAs($supervisor);
    }

    private function createTestBatch(string $batchCode): IngredientBatch
    {
        $category = Category::create([
            'name' => 'Kategori ' . $batchCode,
            'slug' => 'kategori-' . strtolower($batchCode),
        ]);

        $ingredient = Ingredient::create([
            'category_id'   => $category->id,
            'name'          => 'Bahan ' . $batchCode,
            'unit'          => 'botol',
            'minimum_stock' => 2,
            'warning_days'  => 3,
        ]);

        return IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => $batchCode,
            'initial_stock' => 10,
            'current_stock' => 8,
            'received_date' => Carbon::today()->subDay(),
            'expiry_date'   => Carbon::today()->addDays(5),
            'cost_per_unit' => 15000,
            'status'        => 'active',
        ]);
    }
}
