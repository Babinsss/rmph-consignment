<?php

namespace Tests\Feature;

use App\Enums\ItemCategory;
use App\Enums\MovementType;
use App\Enums\StockRequestStatus;
use App\Enums\UserRole;
use App\Filament\Pages\RequestTrackerPage;
use App\Models\Item;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Ward;
use App\Services\InventoryService;
use App\Services\StockRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Js;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $pharmacist;

    private User $erUser;

    private User $icuUser;

    private Ward $erWard;

    private Ward $icuWard;

    private Item $gloves;

    private Item $syringes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->erWard = Ward::create(['code' => 'ER', 'name' => 'ER', 'type' => 'ward', 'is_active' => true]);
        $this->icuWard = Ward::create(['code' => 'ICU', 'name' => 'ICU', 'type' => 'ward', 'is_active' => true]);

        $this->pharmacist = User::create([
            'name' => 'Pharmacist',
            'email' => 'pharma@rmph.test',
            'password' => bcrypt('secret'),
            'role' => UserRole::Pharmacist,
            'is_active' => true,
        ]);

        $this->erUser = User::create([
            'name' => 'ER Nurse',
            'email' => 'er@rmph.test',
            'password' => bcrypt('secret'),
            'role' => UserRole::Ward,
            'ward_id' => $this->erWard->id,
            'is_active' => true,
        ]);

        $this->icuUser = User::create([
            'name' => 'ICU Nurse',
            'email' => 'icu@rmph.test',
            'password' => bcrypt('secret'),
            'role' => UserRole::Ward,
            'ward_id' => $this->icuWard->id,
            'is_active' => true,
        ]);

        $supplier = Supplier::create(['name' => 'MedCore', 'code' => 'MC', 'is_active' => true]);

        $this->gloves = Item::create([
            'stock_no' => 'MS-100',
            'description' => 'Surgical Gloves 7.0',
            'category' => ItemCategory::MedicalSupply,
            'unit' => 'PAIR',
            'reorder_point' => 20,
            'is_active' => true,
        ]);

        $this->syringes = Item::create([
            'stock_no' => 'MS-200',
            'description' => '10cc Syringe',
            'category' => ItemCategory::MedicalSupply,
            'unit' => 'PIECE',
            'reorder_point' => 50,
            'is_active' => true,
        ]);

        app(InventoryService::class)->recordDelivery([
            'dr_number' => 'DR-REQ-01',
            'supplier_id' => $supplier->id,
            'delivery_date' => now()->toDateString(),
        ], [
            [
                'item_id' => $this->gloves->id,
                'batch_number' => 'B-EARLY',
                'expiry_date' => now()->addMonths(2)->toDateString(),
                'quantity' => 15,
                'unit_cost' => 12.00,
            ],
            [
                'item_id' => $this->gloves->id,
                'batch_number' => 'B-LATER',
                'expiry_date' => now()->addMonths(8)->toDateString(),
                'quantity' => 20,
                'unit_cost' => 12.50,
            ],
            [
                'item_id' => $this->syringes->id,
                'batch_number' => 'SY-01',
                'expiry_date' => now()->addMonths(10)->toDateString(),
                'quantity' => 100,
                'unit_cost' => 4.00,
            ],
        ], $this->pharmacist->id);
    }

    public function test_ward_user_access_is_strictly_scoped_to_own_requests_and_tracker(): void
    {
        $service = app(StockRequestService::class);
        $icuRequest = $service->createRequest([
            'request_date' => now()->toDateString(),
        ], [
            ['item_id' => $this->gloves->id, 'quantity_requested' => 5],
        ], $this->icuUser);

        $this->actingAs($this->erUser);

        $this->get('/admin')->assertOk();
        $this->get('/admin/stock-requests')->assertOk();
        $this->get('/admin/stock-requests/create')->assertOk();
        $this->get('/admin/request-tracker-page')->assertOk();
        $this->get("/admin/stock-requests/{$icuRequest->id}")->assertNotFound();
        $this->assertTrue($this->erUser->cannot('view', $icuRequest));

        $this->get('/admin/items')->assertForbidden();
        $this->get('/admin/stock-batches')->assertForbidden();
        $this->get('/admin/stock-movements')->assertForbidden();
        $this->get('/admin/deliveries')->assertForbidden();
        $this->get('/admin/issuances')->assertForbidden();
        $this->get('/admin/supplier-returns')->assertForbidden();
        $this->get('/admin/suppliers')->assertForbidden();
        $this->get('/admin/wards')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/reports-page')->assertForbidden();
        $this->get(route('reports.export', ['type' => 'stock_on_hand', 'format' => 'pdf']))->assertForbidden();
    }

    public function test_ward_request_forces_own_ward_and_fulfills_via_fefo_issuance(): void
    {
        $service = app(StockRequestService::class);

        $request = $service->createRequest([
            'ward_id' => $this->icuWard->id,
            'request_date' => now()->toDateString(),
            'notes' => 'ER shift stock',
        ], [
            ['item_id' => $this->gloves->id, 'quantity_requested' => 25],
            ['item_id' => $this->syringes->id, 'quantity_requested' => 40],
        ], $this->erUser);

        $this->assertSame($this->erWard->id, $request->ward_id);
        $this->assertSame(StockRequestStatus::Pending, $request->status);

        $lineGloves = $request->items->firstWhere('item_id', $this->gloves->id);
        $lineSyringes = $request->items->firstWhere('item_id', $this->syringes->id);

        $fulfilled = $service->fulfillRequest(
            $request->id,
            [
                $lineGloves->id => 20,
                $lineSyringes->id => 40,
            ],
            $this->pharmacist
        );

        $this->assertSame(StockRequestStatus::PartiallyFulfilled, $fulfilled->status);
        $this->assertNotNull($fulfilled->issuance_id);
        $this->assertSame(20, $fulfilled->items->firstWhere('item_id', $this->gloves->id)->quantity_issued);
        $this->assertSame(40, $fulfilled->items->firstWhere('item_id', $this->syringes->id)->quantity_issued);

        $earlyBatch = StockBatch::where('batch_number', 'B-EARLY')->firstOrFail();
        $laterBatch = StockBatch::where('batch_number', 'B-LATER')->firstOrFail();
        $this->assertSame(0, $earlyBatch->quantity_remaining);
        $this->assertSame(15, $laterBatch->quantity_remaining);

        $this->assertSame(2, StockMovement::where('movement_type', MovementType::Issue)->where('item_id', $this->gloves->id)->count());

        $this->expectException(ValidationException::class);
        $service->fulfillRequest($request->id, [$lineGloves->id => 5], $this->pharmacist);
    }

    public function test_ward_can_cancel_pending_and_staff_can_reject_pending(): void
    {
        $service = app(StockRequestService::class);

        $req1 = $service->createRequest(['request_date' => now()->toDateString()], [
            ['item_id' => $this->syringes->id, 'quantity_requested' => 10],
        ], $this->erUser);

        $cancelled = $service->cancelRequest($req1->id, $this->erUser);
        $this->assertSame(StockRequestStatus::Cancelled, $cancelled->status);

        $req2 = $service->createRequest(['request_date' => now()->toDateString()], [
            ['item_id' => $this->syringes->id, 'quantity_requested' => 10],
        ], $this->erUser);

        $rejected = $service->rejectRequest($req2->id, 'Duplicate slip', $this->pharmacist);
        $this->assertSame(StockRequestStatus::Rejected, $rejected->status);
        $this->assertSame('Duplicate slip', $rejected->rejection_reason);
        $this->assertSame(100, $this->syringes->fresh()->current_stock);
    }

    public function test_day_month_and_year_request_tracker_aggregates_accurately(): void
    {
        $service = app(StockRequestService::class);

        $rToday = $service->createRequest(['request_date' => '2026-12-06'], [
            ['item_id' => $this->gloves->id, 'quantity_requested' => 10],
        ], $this->erUser);
        $service->fulfillRequest($rToday->id, [$rToday->items->first()->id => 8], $this->pharmacist, '2026-12-06');

        $service->createRequest(['request_date' => '2026-12-02'], [
            ['item_id' => $this->gloves->id, 'quantity_requested' => 15],
            ['item_id' => $this->syringes->id, 'quantity_requested' => 30],
        ], $this->erUser);

        $service->createRequest(['request_date' => '2026-05-14'], [
            ['item_id' => $this->gloves->id, 'quantity_requested' => 25],
        ], $this->erUser);

        $rCancelled = $service->createRequest(['request_date' => '2026-12-06'], [
            ['item_id' => $this->gloves->id, 'quantity_requested' => 99],
        ], $this->erUser);
        $service->cancelRequest($rCancelled->id, $this->erUser);

        $service->createRequest(['request_date' => '2026-12-06'], [
            ['item_id' => $this->gloves->id, 'quantity_requested' => 50],
        ], $this->icuUser);

        $day = $service->wardPeriodSummary($this->erWard->id, 'day', ['date' => '2026-12-06']);
        $this->assertSame(1, $day['totals']['requests']);
        $this->assertSame(10, $day['totals']['requested_qty']);
        $this->assertSame(8, $day['totals']['issued_qty']);
        $this->assertSame(0, $day['totals']['pending_qty']);

        $month = $service->wardPeriodSummary($this->erWard->id, 'month', ['year' => 2026, 'month' => 12]);
        $this->assertSame(2, $month['totals']['requests']);
        $this->assertSame(55, $month['totals']['requested_qty']);
        $this->assertSame(8, $month['totals']['issued_qty']);
        $this->assertSame(45, $month['totals']['pending_qty']);

        $year = $service->wardPeriodSummary($this->erWard->id, 'year', ['year' => 2026]);
        $this->assertSame(3, $year['totals']['requests']);
        $this->assertSame(80, $year['totals']['requested_qty']);
        $this->assertSame(8, $year['totals']['issued_qty']);
        $this->assertSame(70, $year['totals']['pending_qty']);

        $this->actingAs($this->erUser);
        $page = new RequestTrackerPage;
        $page->data = ['period' => 'year', 'year' => 2026, 'ward_id' => $this->icuWard->id];
        $tracker = $page->getTrackerData();
        $this->assertSame(80, $tracker['totals']['requested_qty']);
    }

    public function test_consignment_replenishment_form_can_be_printed_by_authorized_users(): void
    {
        $service = app(StockRequestService::class);
        $request = $service->createRequest([
            'reference_no' => 'REQ-CON-001',
            'request_date' => '2026-12-07',
        ], [
            ['item_id' => $this->gloves->id, 'quantity_requested' => 10],
        ], $this->erUser);

        $service->fulfillRequest($request->id, [$request->items->first()->id => 7], $this->pharmacist, '2026-12-07');

        $expectedHandler = 'window.printStockRequestForm('.Js::from(route('stock-requests.print', $request)).')';

        $this->actingAs($this->erUser);
        $this->get('/admin/stock-requests')
            ->assertOk()
            ->assertSee('window.printStockRequestForm = window.printStockRequestForm', false)
            ->assertSee($expectedHandler, false)
            ->assertDontSee('target="_blank"', false);

        $this->get("/admin/stock-requests/{$request->id}")
            ->assertOk()
            ->assertSee($expectedHandler, false)
            ->assertSee('Print Form (RMH-CON-F01)');

        $printResponse = $this->get(route('stock-requests.print', $request))
            ->assertOk()
            ->assertDontSee('page-break-after: always')
            ->assertSee('CONSIGNMENT REPLENISHMENT FORM')
            ->assertSee('RMH-CON-F01')
            ->assertSee('FOR CONSIGNMENT UNIT ONLY')
            ->assertSee('REQ-CON-001')
            ->assertSee('Surgical Gloves 7.0')
            ->assertSee('PAIR')
            ->assertSeeInOrder(['10', '7', '3']);
        $this->assertSame(1, substr_count($printResponse->getContent(), '<div class="paper-preview">'));

        $this->flushSession();
        $this->actingAs($this->pharmacist);
        $response = $this->get(route('stock-requests.print', ['stockRequest' => $request, 'copies' => 2]))
            ->assertOk()
            ->assertSee('class="cut-line"', false);
        $this->assertSame(2, substr_count($response->getContent(), '<div class="form-container">'));

        $this->flushSession();
        $this->actingAs($this->icuUser);
        $this->get(route('stock-requests.print', $request))->assertForbidden();
    }
}
