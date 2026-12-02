<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Ingredient;
use App\Models\IngredientBatch;
use App\Models\User;
use App\Models\WasteLog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataAndDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_supervisor_can_manage_categories_and_ingredients(): void
    {
        $supervisor = User::factory()->create(['role' => 'supervisor']);

        $this->actingAs($supervisor)
            ->post(route('categories.store'), ['name' => 'Syrup'])
            ->assertRedirect(route('ingredients.index'));

        $category = Category::where('slug', 'syrup')->firstOrFail();

        $this->actingAs($supervisor)
            ->post(route('ingredients.store'), [
                'category_id'   => $category->id,
                'name'          => 'Caramel Syrup',
                'unit'          => 'ml',
                'minimum_stock' => 500,
                'warning_days'  => 14,
            ])
            ->assertRedirect(route('ingredients.index'));

        $ingredient = Ingredient::where('name', 'Caramel Syrup')->firstOrFail();

        // Kategori yang masih dipakai tidak boleh dihapus
        $this->actingAs($supervisor)
            ->delete(route('categories.destroy', $category))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('categories', ['id' => $category->id]);
        $this->assertDatabaseHas('ingredients', ['id' => $ingredient->id]);
    }

    public function test_owner_can_access_dashboard_analytics_and_export_csv(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);

        $this->actingAs($owner)->get(route('dashboard.owner'))->assertOk();
        $this->actingAs($owner)->get(route('analytics.index'))->assertOk();
        $exportResponse = $this->actingAs($owner)
            ->get(route('analytics.export'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('no-store', (string) $exportResponse->headers->get('Cache-Control'));
    }

    public function test_owner_cannot_access_barista_dashboard_while_barista_and_supervisor_can(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $barista = User::factory()->create(['role' => 'barista']);
        $supervisor = User::factory()->create(['role' => 'supervisor']);

        $this->actingAs($owner)->get(route('dashboard.barista'))->assertForbidden();
        $this->actingAs($barista)->get(route('dashboard.barista'))->assertOk();
        $this->actingAs($supervisor)->get(route('dashboard.barista'))->assertOk();
    }

    public function test_barista_is_redirected_from_inventory_while_supervisor_and_owner_can_access(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $owner = User::factory()->create(['role' => 'owner']);

        $this->actingAs($barista)
            ->get(route('inventory.index'))
            ->assertRedirect(route('dashboard.barista'));
        $this->actingAs($supervisor)->get(route('inventory.index'))->assertOk();
        $this->actingAs($owner)->get(route('inventory.index'))->assertOk();
    }

    public function test_category_rejects_empty_slug_and_duplicate_slug(): void
    {
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $existing = Category::create(['name' => 'Kopi Uji', 'slug' => 'kopi-uji']);
        $other = Category::create(['name' => 'Teh Uji', 'slug' => 'teh-uji']);

        $this->actingAs($supervisor)
            ->post(route('categories.store'), ['name' => 'Kopi Uji!'])
            ->assertSessionHasErrors('name');

        $this->actingAs($supervisor)
            ->post(route('categories.store'), ['name' => '☕🔥'])
            ->assertSessionHasErrors('name');

        $this->actingAs($supervisor)
            ->post(route('categories.store'), ['name' => '---'])
            ->assertSessionHasErrors('name');

        $this->actingAs($supervisor)
            ->patch(route('categories.update', $other), ['name' => 'Kopi Uji!'])
            ->assertSessionHasErrors('name');

        $this->actingAs($supervisor)
            ->patch(route('categories.update', $existing), ['name' => '🔥--'])
            ->assertSessionHasErrors('name');
    }

    public function test_ingredient_rejects_unit_change_when_batches_exist_and_extreme_minimum_stock(): void
    {
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $category = Category::create(['name' => 'Dairy', 'slug' => 'dairy']);

        $this->actingAs($supervisor)
            ->post(route('ingredients.store'), [
                'category_id'   => $category->id,
                'name'          => 'Susu Overflow',
                'unit'          => 'ml',
                'minimum_stock' => '999999999999',
                'warning_days'  => 7,
            ])
            ->assertSessionHasErrors('minimum_stock');

        $ingredient = Ingredient::create([
            'category_id'   => $category->id,
            'name'          => 'Fresh Milk 1L',
            'unit'          => 'botol',
            'minimum_stock' => 5,
            'warning_days'  => 3,
        ]);

        IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => 'BCH-UNIT-01',
            'initial_stock' => 10,
            'current_stock' => 10,
            'received_date' => Carbon::today()->subDay(),
            'expiry_date'   => Carbon::today()->addDays(5),
            'cost_per_unit' => 18000,
            'status'        => 'active',
        ]);

        $this->actingAs($supervisor)
            ->patch(route('ingredients.update', $ingredient), [
                'category_id'   => $category->id,
                'name'          => 'Fresh Milk 1L',
                'unit'          => 'pcs',
                'minimum_stock' => 5,
                'warning_days'  => 3,
            ])
            ->assertSessionHasErrors('unit');

        $this->actingAs($supervisor)
            ->patch(route('ingredients.update', $ingredient), [
                'category_id'   => $category->id,
                'name'          => 'Fresh Milk Diamond 1L',
                'unit'          => 'botol',
                'minimum_stock' => 8,
                'warning_days'  => 4,
            ])
            ->assertRedirect(route('ingredients.index'));
    }

    public function test_batch_update_enforces_dates_stock_ceiling_empty_code_and_exhausted_status(): void
    {
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $category = Category::create(['name' => 'Syrup', 'slug' => 'syrup']);
        $ingredient = Ingredient::create([
            'category_id'   => $category->id,
            'name'          => 'Vanilla Syrup',
            'unit'          => 'botol',
            'minimum_stock' => 2,
            'warning_days'  => 5,
        ]);
        $batch = IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => 'BCH-EDT-01',
            'initial_stock' => 10,
            'current_stock' => 5,
            'received_date' => Carbon::today()->subDays(5),
            'expiry_date'   => Carbon::today()->addDays(5),
            'cost_per_unit' => 50000,
            'status'        => 'active',
        ]);

        // Kosongkan kode batch -> error validasi 422 pada batch_code
        $this->actingAs($supervisor)
            ->patch(route('batches.update', $batch), ['batch_code' => ''])
            ->assertSessionHasErrors('batch_code');

        // Tanggal kadaluwarsa lampau pada batch active
        $this->actingAs($supervisor)
            ->patch(route('batches.update', $batch), ['expiry_date' => Carbon::today()->subDay()->toDateString()])
            ->assertSessionHasErrors('expiry_date');

        // Partial PATCH received_date > expiry_date tersimpan -> ditolak
        $batchPastTarget = IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => 'BCH-EDT-02',
            'initial_stock' => 5,
            'current_stock' => 5,
            'received_date' => Carbon::today()->subDays(5),
            'expiry_date'   => Carbon::today()->subDay(),
            'cost_per_unit' => 50000,
            'status'        => 'active',
        ]);
        $this->actingAs($supervisor)
            ->patch(route('batches.update', $batchPastTarget), ['received_date' => Carbon::today()->toDateString()])
            ->assertSessionHasErrors('received_date');

        // current_stock > initial_stock -> ditolak
        $this->actingAs($supervisor)
            ->patch(route('batches.update', $batch), ['current_stock' => 999])
            ->assertSessionHasErrors('current_stock');

        // current_stock = 0 otomatis jadi exhausted
        $this->actingAs($supervisor)
            ->patch(route('batches.update', $batch), ['current_stock' => 0])
            ->assertRedirect(route('inventory.index'));

        $this->assertDatabaseHas('ingredient_batches', [
            'id'            => $batch->id,
            'current_stock' => 0,
            'status'        => 'exhausted',
        ]);
    }

    public function test_inventory_summary_stats_match_unique_ingredient_urgency_presence(): void
    {
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $category = Category::create(['name' => 'Syrup', 'slug' => 'syrup']);
        $ingredient = Ingredient::create([
            'category_id'   => $category->id,
            'name'          => 'Multi Batch Syrup',
            'unit'          => 'botol',
            'minimum_stock' => 2,
            'warning_days'  => 5,
        ]);

        foreach ([['C1', 2], ['W1', 3], ['W2', 7], ['S1', 10]] as [$code, $days]) {
            IngredientBatch::create([
                'ingredient_id' => $ingredient->id,
                'batch_code'    => $code,
                'initial_stock' => 5,
                'current_stock' => 5,
                'received_date' => Carbon::today()->subDay(),
                'expiry_date'   => Carbon::today()->addDays($days),
                'cost_per_unit' => 10000,
                'status'        => 'active',
            ]);
        }

        $this->actingAs($supervisor)
            ->get(route('inventory.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summaryStats.totalItems', 1)
                ->where('summaryStats.criticalCount', 1)
                ->where('summaryStats.warningCount', 1)
                ->where('summaryStats.safeCount', 1)
            );
    }

    public function test_export_csv_prevents_formula_injection_and_barista_dashboard_separates_expired(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $barista = User::factory()->create(['role' => 'barista']);
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $category = Category::create(['name' => 'Dairy', 'slug' => 'dairy']);
        $ingredient = Ingredient::create([
            'category_id'   => $category->id,
            'name'          => 'Milk Bar',
            'unit'          => 'botol',
            'minimum_stock' => 2,
            'warning_days'  => 3,
        ]);

        $expired = IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => 'BCH-BAR-EXP',
            'initial_stock' => 5,
            'current_stock' => 5,
            'received_date' => Carbon::today()->subDays(5),
            'expiry_date'   => Carbon::today()->subDay(),
            'cost_per_unit' => 15000,
            'status'        => 'active',
        ]);
        $valid = IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => 'BCH-BAR-OK',
            'initial_stock' => 5,
            'current_stock' => 4,
            'received_date' => Carbon::today()->subDay(),
            'expiry_date'   => Carbon::today()->addDays(5),
            'cost_per_unit' => 15000,
            'status'        => 'active',
        ]);

        $wasteLog = new WasteLog([
            'ingredient_batch_id' => $valid->id,
            'reported_by'         => $barista->id,
            'waste_quantity'      => 1,
            'reason'              => "=CMD|' /C calc'!A0",
            'status'              => 'approved',
        ]);
        $wasteLog->approved_by = $supervisor->id;
        $wasteLog->financial_loss = 15000;
        $wasteLog->save();

        $csvResponse = $this->actingAs($owner)->get(route('analytics.export'));
        $csvResponse->assertOk();
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString("'=CMD|' /C calc'!A0", $csvContent);

        $this->actingAs($barista)
            ->get(route('dashboard.barista'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('healthItems.0.priorityBatch', 'BCH-BAR-OK')
                ->where('healthItems.0.total_stock', 4)
                ->has('expiredBatches', 1)
                ->where('expiredBatches.0.batch_code', $expired->batch_code)
            );
    }
}
