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

class WasteLogWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_barista_reports_waste_and_supervisor_approves_zeroing_stock(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);
        $supervisor = User::factory()->create(['role' => 'supervisor']);

        $category = Category::create(['name' => 'Dairy', 'slug' => 'dairy']);
        $ingredient = Ingredient::create([
            'category_id'   => $category->id,
            'name'          => 'Oat Milk',
            'unit'          => 'ml',
            'minimum_stock' => 500,
            'warning_days'  => 7,
        ]);
        $batch = IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => 'BCH-WASTE-01',
            'initial_stock' => 1000,
            'current_stock' => 600,
            'received_date' => Carbon::today()->subDays(1),
            'expiry_date'   => Carbon::today()->addDays(3),
            'cost_per_unit' => 35,
            'status'        => 'active',
        ]);

        $this->actingAs($barista)->post(route('waste-logs.store'), [
            'ingredient_batch_id' => $batch->id,
            'waste_quantity'      => 600,
            'reason'              => 'Kemasan bocor',
        ])->assertRedirect(route('waste-logs.create'));

        $wasteLog = WasteLog::firstOrFail();
        $this->assertSame('pending', $wasteLog->status);

        // Barista tidak boleh approve
        $this->actingAs($barista)
            ->patch(route('waste-logs.approve', $wasteLog))
            ->assertForbidden();

        // Supervisor approve -> stok jadi 0, status disposed, financial_loss = 600 * 35 = 21000
        $this->actingAs($supervisor)
            ->patch(route('waste-logs.approve', $wasteLog))
            ->assertRedirect();

        $this->assertDatabaseHas('waste_logs', [
            'id'             => $wasteLog->id,
            'status'         => 'approved',
            'approved_by'    => $supervisor->id,
            'financial_loss' => 21000.00,
        ]);

        $this->assertDatabaseHas('ingredient_batches', [
            'id'            => $batch->id,
            'current_stock' => 0,
            'status'        => 'disposed',
        ]);
    }

    public function test_only_supervisor_can_access_waste_approval_center(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);
        $owner = User::factory()->create(['role' => 'owner']);
        $supervisor = User::factory()->create(['role' => 'supervisor']);

        $this->actingAs($barista)->get(route('waste-logs.index'))->assertForbidden();
        $this->actingAs($owner)->get(route('waste-logs.index'))->assertForbidden();
        $this->actingAs($supervisor)->get(route('waste-logs.index'))->assertOk();
    }

    public function test_cannot_submit_duplicate_pending_waste_report_for_same_batch(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);
        $category = Category::create(['name' => 'Syrup', 'slug' => 'syrup']);
        $ingredient = Ingredient::create([
            'category_id'   => $category->id,
            'name'          => 'Vanilla Syrup',
            'unit'          => 'botol',
            'minimum_stock' => 2,
            'warning_days'  => 7,
        ]);
        $batch = IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => 'BCH-DUP-01',
            'initial_stock' => 10,
            'current_stock' => 10,
            'received_date' => Carbon::today()->subDays(1),
            'expiry_date'   => Carbon::today()->addDays(5),
            'cost_per_unit' => 1000,
            'status'        => 'active',
        ]);

        $this->actingAs($barista)->post(route('waste-logs.store'), [
            'ingredient_batch_id' => $batch->id,
            'waste_quantity'      => 5,
            'reason'              => 'Botol retak',
        ])->assertRedirect(route('waste-logs.create'));

        $this->actingAs($barista)->post(route('waste-logs.store'), [
            'ingredient_batch_id' => $batch->id,
            'waste_quantity'      => 3,
            'reason'              => 'Laporan ganda',
        ])->assertSessionHasErrors('ingredient_batch_id');

        $this->assertSame(1, WasteLog::where('ingredient_batch_id', $batch->id)->where('status', 'pending')->count());
    }

    public function test_approve_validates_current_stock_and_rejects_remaining_pending_logs(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $category = Category::create(['name' => 'Dairy', 'slug' => 'dairy']);
        $ingredient = Ingredient::create([
            'category_id'   => $category->id,
            'name'          => 'Fresh Milk',
            'unit'          => 'botol',
            'minimum_stock' => 2,
            'warning_days'  => 3,
        ]);

        $batchShortStock = IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => 'BCH-SHORT-01',
            'initial_stock' => 10,
            'current_stock' => 4,
            'received_date' => Carbon::today()->subDay(),
            'expiry_date'   => Carbon::today()->addDays(3),
            'cost_per_unit' => 1000,
            'status'        => 'active',
        ]);

        $overClaimLog = WasteLog::create([
            'ingredient_batch_id' => $batchShortStock->id,
            'reported_by'         => $barista->id,
            'waste_quantity'      => 8,
            'reason'              => 'Rusak sebelum dipakai 6 unit',
            'status'              => 'pending',
        ]);

        $this->actingAs($supervisor)
            ->patch(route('waste-logs.approve', $overClaimLog))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('waste_logs', ['id' => $overClaimLog->id, 'status' => 'pending']);
        $this->assertDatabaseHas('ingredient_batches', ['id' => $batchShortStock->id, 'status' => 'active', 'current_stock' => 4]);

        // Sibling pending logs auto-rejected saat salah satu disetujui
        $batchDual = IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => 'BCH-DUAL-02',
            'initial_stock' => 5,
            'current_stock' => 5,
            'received_date' => Carbon::today()->subDay(),
            'expiry_date'   => Carbon::today()->addDays(4),
            'cost_per_unit' => 2000,
            'status'        => 'active',
        ]);
        $logA = WasteLog::create([
            'ingredient_batch_id' => $batchDual->id,
            'reported_by'         => $barista->id,
            'waste_quantity'      => 5,
            'reason'              => 'Basi A',
            'status'              => 'pending',
        ]);
        $logB = WasteLog::create([
            'ingredient_batch_id' => $batchDual->id,
            'reported_by'         => $barista->id,
            'waste_quantity'      => 5,
            'reason'              => 'Basi B',
            'status'              => 'pending',
        ]);

        $this->actingAs($supervisor)
            ->patch(route('waste-logs.approve', $logA))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('waste_logs', ['id' => $logA->id, 'status' => 'approved', 'financial_loss' => 10000.00]);
        $this->assertDatabaseHas('waste_logs', ['id' => $logB->id, 'status' => 'rejected']);

        $this->actingAs($supervisor)
            ->patch(route('waste-logs.approve', $logB))
            ->assertSessionHas('warning');
    }

    public function test_archive_batch_blocks_pending_waste_and_zeroes_stock_when_clean(): void
    {
        $barista = User::factory()->create(['role' => 'barista']);
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $category = Category::create(['name' => 'Beans', 'slug' => 'beans']);
        $ingredient = Ingredient::create([
            'category_id'   => $category->id,
            'name'          => 'Arabica 1kg',
            'unit'          => 'kg',
            'minimum_stock' => 1,
            'warning_days'  => 7,
        ]);
        $batch = IngredientBatch::create([
            'ingredient_id' => $ingredient->id,
            'batch_code'    => 'BCH-ARC-01',
            'initial_stock' => 5,
            'current_stock' => 5,
            'received_date' => Carbon::today()->subDay(),
            'expiry_date'   => Carbon::today()->addDays(10),
            'cost_per_unit' => 50000,
            'status'        => 'active',
        ]);
        $pendingLog = WasteLog::create([
            'ingredient_batch_id' => $batch->id,
            'reported_by'         => $barista->id,
            'waste_quantity'      => 2,
            'reason'              => 'Pending waste',
            'status'              => 'pending',
        ]);

        // Ditolak saat masih ada waste pending
        $this->actingAs($supervisor)
            ->delete(route('batches.destroy', $batch))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('ingredient_batches', ['id' => $batch->id, 'status' => 'active', 'current_stock' => 5]);

        // Setelah direject, arsip berhasil dan current_stock wajib jadi 0
        $this->actingAs($supervisor)->patch(route('waste-logs.reject', $pendingLog))->assertSessionHas('success');
        $this->actingAs($supervisor)
            ->delete(route('batches.destroy', $batch))
            ->assertRedirect(route('inventory.index'));

        $this->assertDatabaseHas('ingredient_batches', [
            'id'            => $batch->id,
            'status'        => 'disposed',
            'current_stock' => 0,
        ]);
    }
}
