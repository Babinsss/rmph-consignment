<?php

namespace Tests\Feature;

use App\Enums\ItemCategory;
use App\Enums\MovementType;
use App\Enums\RecipientType;
use App\Enums\ReturnReason;
use App\Enums\UserRole;
use App\Models\Item;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Ward;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    private InventoryService $service;
    private User $officer;
    private Supplier $supplier;
    private Ward $ward;
    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(InventoryService::class);
        $this->officer = User::create([
            'name' => 'Consignment Officer',
            'email' => 'officer@rmph.test',
            'password' => bcrypt('secret'),
            'role' => UserRole::ConsignmentOfficer,
            'is_active' => true,
        ]);
        $this->supplier = Supplier::create(['name' => 'TANN PHARMA', 'code' => 'TANN', 'is_active' => true]);
        $this->ward = Ward::create(['name' => 'ER', 'code' => 'ER', 'type' => 'ward', 'is_active' => true]);
        $this->item = Item::create([
            'stock_no' => 'DM-001',
            'description' => 'CEFAZOLIN 1G VIAL',
            'category' => ItemCategory::DrugMedicine,
            'unit' => 'VIAL',
            'reorder_point' => 20,
            'is_active' => true,
        ]);
    }

    public function test_delivery_issuance_fefo_return_and_adjustment_workflow(): void
    {
        // Receive Batch A (expiring sooner) and Batch B (expiring later)
        $delivery = $this->service->recordDelivery([
            'dr_number' => 'DR-1001',
            'supplier_id' => $this->supplier->id,
            'delivery_date' => '2026-10-01',
        ], [
            [
                'item_id' => $this->item->id,
                'batch_number' => 'LOT-LATER',
                'expiry_date' => '2027-12-31',
                'quantity' => 50,
                'unit_cost' => 120.00,
            ],
            [
                'item_id' => $this->item->id,
                'batch_number' => 'LOT-SOONER',
                'expiry_date' => '2026-12-31',
                'quantity' => 30,
                'unit_cost' => 115.00,
            ],
        ], $this->officer->id);

        $this->assertCount(2, $delivery->stockBatches);
        $this->assertEquals(80, $this->item->fresh()->current_stock);

        // Issue 40 units via FEFO to Ward -> must drain LOT-SOONER (30) then 10 from LOT-LATER
        $issuance = $this->service->recordIssuance([
            'reference_no' => 'ISS-1001',
            'issuance_date' => '2026-10-02',
            'recipient_type' => RecipientType::Ward->value,
            'ward_id' => $this->ward->id,
        ], [
            [
                'item_id' => $this->item->id,
                'quantity' => 40,
            ],
        ], $this->officer->id);

        $lotSooner = StockBatch::where('batch_number', 'LOT-SOONER')->firstOrFail();
        $lotLater = StockBatch::where('batch_number', 'LOT-LATER')->firstOrFail();

        $this->assertEquals(0, $lotSooner->quantity_remaining);
        $this->assertEquals(40, $lotLater->quantity_remaining);
        $this->assertCount(2, $issuance->items);
        $this->assertEquals(40, $this->item->fresh()->current_stock);

        // Dispense 5 units to a Patient
        $patientIssuance = $this->service->recordIssuance([
            'reference_no' => 'ISS-1002',
            'issuance_date' => '2026-10-03',
            'recipient_type' => RecipientType::Patient->value,
            'patient_name' => 'Juan Dela Cruz',
            'patient_hospital_no' => 'HOSP-9981',
        ], [
            [
                'item_id' => $this->item->id,
                'quantity' => 5,
            ],
        ], $this->officer->id);

        $this->assertEquals('Juan Dela Cruz (HOSP-9981)', $patientIssuance->recipient_display);
        $this->assertEquals(35, $lotLater->fresh()->quantity_remaining);

        // Return 10 units to Supplier
        $this->service->recordSupplierReturn([
            'reference_no' => 'RET-1001',
            'supplier_id' => $this->supplier->id,
            'return_date' => '2026-10-04',
            'reason' => ReturnReason::Overstock->value,
        ], [
            [
                'stock_batch_id' => $lotLater->id,
                'quantity' => 10,
            ],
        ], $this->officer->id);

        $this->assertEquals(25, $lotLater->fresh()->quantity_remaining);

        // Physical stock adjustment down to 20 units
        $adjMovement = $this->service->recordAdjustment($lotLater->id, 20, 'Physical count correction', $this->officer->id);
        $this->assertEquals(MovementType::Adjustment, $adjMovement->movement_type);
        $this->assertEquals(5, $adjMovement->quantity_out);
        $this->assertEquals(20, $adjMovement->balance_after);
        $this->assertEquals(20, $this->item->fresh()->current_stock);
        $this->assertTrue($this->item->fresh()->isLowStock());
    }

    public function test_insufficient_stock_rolls_back_atomically(): void
    {
        $this->service->recordDelivery([
            'dr_number' => 'DR-2001',
            'supplier_id' => $this->supplier->id,
            'delivery_date' => '2026-10-01',
        ], [
            [
                'item_id' => $this->item->id,
                'batch_number' => 'LOT-01',
                'expiry_date' => '2027-01-01',
                'quantity' => 10,
                'unit_cost' => 50,
            ],
        ], $this->officer->id);

        $beforeMovements = StockMovement::count();

        try {
            $this->service->recordIssuance([
                'reference_no' => 'ISS-FAIL',
                'issuance_date' => '2026-10-02',
                'recipient_type' => RecipientType::Ward->value,
                'ward_id' => $this->ward->id,
            ], [
                [
                    'item_id' => $this->item->id,
                    'quantity' => 25,
                ],
            ], $this->officer->id);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors());
        }

        $this->assertEquals(10, $this->item->fresh()->current_stock);
        $this->assertEquals($beforeMovements, StockMovement::count());
        $this->assertDatabaseMissing('issuances', ['reference_no' => 'ISS-FAIL']);
    }
}
