<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Ingredient;
use App\Models\IngredientBatch;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockUsageFefoTest extends TestCase
{
    use RefreshDatabase;

    private function seedIngredientWithTwoBatches(): array
    {
        $category = Category::create(['name' => 'Dairy', 'slug' => 'dairy']);
        $ingredient = Ingredient::create([
            'category_id'   => $category->id,
            'name'          => 'Fresh Milk 1L',
            'unit'          => 'ml',
            'minimum_stock' => 1000,
            'warning_days'  => 7,
        ]);

        $olderBatch = IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => 'BCH-OLD-01',
            'initial_stock' => 1000,
            'current_stock' => 1000,
            'received_date' => Carbon::today()->subDays(2),
            'expiry_date'   => Carbon::today()->addDays(2),
            'cost_per_unit' => 20,
            'status'        => 'active',
        ]);

        $newerBatch = IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => 'BCH-NEW-02',
            'initial_stock' => 1000,
            'current_stock' => 1000,
            'received_date' => Carbon::today(),
            'expiry_date'   => Carbon::today()->addDays(14),
            'cost_per_unit' => 20,
            'status'        => 'active',
        ]);

        return [$olderBatch, $newerBatch];
    }

    public function test_barista_can_record_fefo_compliant_usage_and_exhaust_batch(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);
        [$olderBatch] = $this->seedIngredientWithTwoBatches();

        $response = $this->actingAs($barista)->post(route('stock-usages.store'), [
            'ingredient_batch_id' => $olderBatch->id,
            'quantity_used'       => 1000,
            'notes'               => 'Latte shift pagi',
        ]);

        $response->assertRedirect(route('stock-usages.index'));
        $this->assertDatabaseHas('stock_usages', [
            'ingredient_batch_id' => $olderBatch->id,
            'is_fefo_compliant'   => true,
        ]);
        $this->assertDatabaseHas('ingredient_batches', [
            'id'            => $olderBatch->id,
            'current_stock' => 0,
            'status'        => 'exhausted',
        ]);
    }

    public function test_non_fefo_usage_requires_deviation_reason(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);
        [, $newerBatch] = $this->seedIngredientWithTwoBatches();

        $response = $this->actingAs($barista)->post(route('stock-usages.store'), [
            'ingredient_batch_id' => $newerBatch->id,
            'quantity_used'       => 200,
        ]);

        $response->assertSessionHasErrors('deviation_reason');

        $okResponse = $this->actingAs($barista)->post(route('stock-usages.store'), [
            'ingredient_batch_id' => $newerBatch->id,
            'quantity_used'       => 200,
            'deviation_reason'    => 'Kemasan sudah terbuka di chiller bar',
        ]);

        $okResponse->assertRedirect(route('stock-usages.index'));
        $this->assertDatabaseHas('stock_usages', [
            'ingredient_batch_id' => $newerBatch->id,
            'is_fefo_compliant'   => false,
            'deviation_reason'    => 'Kemasan sudah terbuka di chiller bar',
        ]);
    }

    public function test_usage_fails_when_stock_is_insufficient(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);
        [$olderBatch] = $this->seedIngredientWithTwoBatches();

        $response = $this->actingAs($barista)->post(route('stock-usages.store'), [
            'ingredient_batch_id' => $olderBatch->id,
            'quantity_used'       => 5000,
        ]);

        $response->assertSessionHasErrors('quantity_used');
    }

    public function test_expired_active_batch_cannot_be_used_and_is_excluded_from_fefo_recommendation(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);
        $category = Category::create(['name' => 'Bakery', 'slug' => 'bakery']);
        $ingredient = Ingredient::create([
            'category_id'   => $category->id,
            'name'          => 'Croissant Frozen',
            'unit'          => 'pcs',
            'minimum_stock' => 5,
            'warning_days'  => 3,
        ]);

        $expiredBatch = IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => 'BCH-EXP-01',
            'initial_stock' => 10,
            'current_stock' => 10,
            'received_date' => Carbon::today()->subDays(5),
            'expiry_date'   => Carbon::today()->subDay(),
            'cost_per_unit' => 15000,
            'status'        => 'active',
        ]);

        $validBatch = IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => 'BCH-VALID-02',
            'initial_stock' => 10,
            'current_stock' => 10,
            'received_date' => Carbon::today(),
            'expiry_date'   => Carbon::today()->addDays(4),
            'cost_per_unit' => 15000,
            'status'        => 'active',
        ]);

        $this->actingAs($barista)
            ->get(route('stock-usages.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('expiredBatchesCount', 1)
                ->has('ingredients.0.batches', 1)
                ->where('ingredients.0.batches.0.id', $validBatch->id)
                ->where('ingredients.0.batches.0.is_fefo_recommended', true)
            );

        $this->actingAs($barista)
            ->post(route('stock-usages.store'), [
                'ingredient_batch_id' => $expiredBatch->id,
                'quantity_used'       => 1,
            ])
            ->assertSessionHasErrors('ingredient_batch_id');

        $this->assertDatabaseHas('ingredient_batches', [
            'id'            => $expiredBatch->id,
            'current_stock' => 10,
        ]);

        // Valid batch berikutnya dianggap patuh FEFO tanpa deviation_reason
        $this->actingAs($barista)
            ->post(route('stock-usages.store'), [
                'ingredient_batch_id' => $validBatch->id,
                'quantity_used'       => 2,
            ])
            ->assertRedirect(route('stock-usages.index'));

        $this->assertDatabaseHas('stock_usages', [
            'ingredient_batch_id' => $validBatch->id,
            'is_fefo_compliant'   => true,
        ]);
    }

    public function test_usage_date_cannot_be_in_future_or_before_received_date(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);
        [$olderBatch] = $this->seedIngredientWithTwoBatches();

        $this->actingAs($barista)
            ->post(route('stock-usages.store'), [
                'ingredient_batch_id' => $olderBatch->id,
                'quantity_used'       => 100,
                'usage_date'          => Carbon::today()->addDays(5)->toDateString(),
            ])
            ->assertSessionHasErrors('usage_date');

        $this->actingAs($barista)
            ->post(route('stock-usages.store'), [
                'ingredient_batch_id' => $olderBatch->id,
                'quantity_used'       => 100,
                'usage_date'          => Carbon::today()->subDays(10)->toDateString(),
            ])
            ->assertSessionHasErrors('usage_date');
    }

    public function test_owner_cannot_access_stock_usage_routes(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        [$olderBatch] = $this->seedIngredientWithTwoBatches();

        $this->actingAs($owner)->get(route('stock-usages.index'))->assertForbidden();
        $this->actingAs($owner)->get(route('stock-usages.create'))->assertForbidden();
        $this->actingAs($owner)->post(route('stock-usages.store'), [
            'ingredient_batch_id' => $olderBatch->id,
            'quantity_used'       => 50,
        ])->assertForbidden();
    }
}
