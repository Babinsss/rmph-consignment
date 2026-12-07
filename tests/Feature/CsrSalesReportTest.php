<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\CsrSalesReportPage;
use App\Filament\Widgets\CsrIhomisOverviewStats;
use App\Models\CsrCashEntry;
use App\Models\User;
use App\Models\Ward;
use App\Services\CsrSalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CsrSalesReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $officer;

    private User $pharmacist;

    private User $csrUser;

    private User $erUser;

    private Ward $csrWard;

    private Ward $erWard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->csrWard = Ward::create([
            'code' => 'CSR',
            'name' => 'Central Supply',
            'type' => 'unit',
            'is_active' => true,
        ]);

        $this->erWard = Ward::create([
            'code' => 'ER',
            'name' => 'Emergency Room',
            'type' => 'ward',
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@rmph.test',
            'password' => bcrypt('secret'),
            'role' => UserRole::Admin,
            'is_active' => true,
        ]);

        $this->officer = User::create([
            'name' => 'Officer',
            'email' => 'officer@rmph.test',
            'password' => bcrypt('secret'),
            'role' => UserRole::ConsignmentOfficer,
            'is_active' => true,
        ]);

        $this->pharmacist = User::create([
            'name' => 'Pharmacist',
            'email' => 'pharma@rmph.test',
            'password' => bcrypt('secret'),
            'role' => UserRole::Pharmacist,
            'is_active' => true,
        ]);

        $this->csrUser = User::create([
            'name' => 'Central Supply',
            'email' => 'csr@gmail.com',
            'password' => bcrypt('secret'),
            'role' => UserRole::Ward,
            'ward_id' => $this->csrWard->id,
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

        $this->configureFakeIhomisConnection();
    }

    public function test_csr_ward_user_can_access_csr_sales_module_and_widget(): void
    {
        $this->actingAs($this->csrUser);
        $this->assertTrue($this->csrUser->isCsr());
        $this->assertTrue(CsrIhomisOverviewStats::canView());
        $this->get('/admin/csr-sales-report')->assertOk();
    }

    public function test_admin_can_access_csr_sales_page_without_csr_dashboard_widget(): void
    {
        $this->actingAs($this->admin);
        $this->assertFalse($this->admin->isCsr());
        $this->assertFalse(CsrIhomisOverviewStats::canView());
        $this->get('/admin/csr-sales-report')->assertOk();
    }

    public function test_non_csr_wards_and_other_roles_cannot_access_csr_sales_module(): void
    {
        $this->actingAs($this->erUser);
        $this->assertFalse($this->erUser->isCsr());
        $this->assertFalse(CsrIhomisOverviewStats::canView());
        $this->get('/admin/csr-sales-report')->assertForbidden();

        $this->flushSession();
        $this->actingAs($this->officer);
        $this->get('/admin/csr-sales-report')->assertForbidden();

        $this->flushSession();
        $this->actingAs($this->pharmacist);
        $this->get('/admin/csr-sales-report')->assertForbidden();

        $this->csrWard->update(['is_active' => false]);
        $this->csrUser->refresh();
        $this->assertFalse($this->csrUser->canAccessCsrSalesReport());
    }

    public function test_period_summary_deduplicates_slips_splits_price_changes_and_separates_returns(): void
    {
        $today = now()->toDateString();

        $summary = app(CsrSalesService::class)->periodSummary('day', ['date' => $today]);

        $this->assertNull($summary['error']);
        // C26-001 has both DRUMF and DRUM3 lines; distinct slip count must be 2 (C26-001, C26-002), not 3.
        $this->assertSame(2, $summary['totals']['charge_slips']);
        $this->assertSame(5, $summary['totals']['charged_qty']);
        $this->assertEqualsWithDelta(19906.50, $summary['totals']['charged_sales'], 0.01);

        // Returns are reported separately and not deducted from gross charged totals.
        $this->assertSame(1, $summary['totals']['return_slips']);
        $this->assertEqualsWithDelta(1.0, $summary['totals']['return_qty'], 0.01);
        $this->assertEqualsWithDelta(100.00, $summary['totals']['return_amount'], 0.01);

        // Two price rows for the same cl2comb (5830.00 and 6727.50).
        $pigtailRows = $summary['rows']->where('cl2comb', '01825700099');
        $this->assertCount(2, $pigtailRows);

        // Items are sorted alphabetically by description, then by unit price.
        $this->assertSame([
            'CBG PACK (MHJ)',
            'IJ VEIN CATHETER, F.12 DOUBLE LUMEN (MHJ)',
            'PIGTAIL SET CATHETER (MHJ)',
            'PIGTAIL SET CATHETER (MHJ)',
        ], $summary['rows']->pluck('item_description')->all());
        $this->assertEqualsWithDelta(5830.00, $pigtailRows->first()->unit_price, 0.01);

        // Filtering by DRUM3 narrows down to dialysis item only.
        $drum3 = app(CsrSalesService::class)->periodSummary('day', [
            'date' => $today,
            'chrgcode' => 'DRUM3',
        ]);
        $this->assertSame(1, $drum3['totals']['charge_slips']);
        $this->assertSame(1, $drum3['totals']['charged_qty']);
        $this->assertEqualsWithDelta(7149.00, $drum3['totals']['charged_sales'], 0.01);
    }

    public function test_csr_user_can_save_cash_qty_and_roll_up_to_month_and_year_and_export_csv(): void
    {
        $today = now()->toDateString();
        $rowKey = '01825700026|100.00';

        $this->actingAs($this->csrUser);

        Livewire::test(CsrSalesReportPage::class)
            ->call('saveRowCashQty', $rowKey, 4)
            ->assertHasNoErrors();

        $saved = CsrCashEntry::query()
            ->whereDate('entry_date', $today)
            ->where('cl2comb', '01825700026')
            ->first();
        $this->assertNotNull($saved);
        $this->assertSame(4, $saved->cash_qty);
        $this->assertSame($this->csrUser->id, $saved->updated_by);

        // Updating an existing day entry updates in place without duplicate constraint errors.
        Livewire::test(CsrSalesReportPage::class)
            ->call('saveRowCashQty', $rowKey, 6)
            ->assertHasNoErrors();
        $this->assertSame(6, $saved->fresh()->cash_qty);

        // Also add a cash-only item that had 0 charged slips today.
        app(CsrSalesService::class)->saveCashQty([
            'entry_date' => $today,
            'cl2comb' => '01825700059',
            'unit_price' => 3.89,
            'item_description' => 'GLOVES LARGE (NON STERILE) (MHJ)',
            'supplier_name' => 'MHJ CSR',
            'chrgcode' => 'DRUMF',
            'cash_qty' => 10,
        ], $this->csrUser);

        $day = app(CsrSalesService::class)->periodSummary('day', ['date' => $today]);
        $this->assertSame(5, $day['totals']['charged_qty']);
        $this->assertSame(16, $day['totals']['cash_qty']);
        $this->assertSame(21, $day['totals']['total_qty_dispensed']);
        $this->assertEqualsWithDelta(638.90, $day['totals']['cash_sales'], 0.01);
        $this->assertEqualsWithDelta(20545.40, $day['totals']['total_sales'], 0.01);

        // Monthly and Yearly rollups include the saved daily cash entries.
        $month = app(CsrSalesService::class)->periodSummary('month', [
            'month' => (int) now()->month,
            'year' => (int) now()->year,
        ]);
        $this->assertSame(16, $month['totals']['cash_qty']);
        $this->assertEqualsWithDelta(638.90, $month['totals']['cash_sales'], 0.01);

        $year = app(CsrSalesService::class)->periodSummary('year', [
            'year' => (int) now()->year,
        ]);
        $this->assertSame(16, $year['totals']['cash_qty']);

        // Setting cash_qty to 0 removes the local entry cleanly.
        Livewire::test(CsrSalesReportPage::class)
            ->call('saveRowCashQty', $rowKey, 0);

        $this->assertSame(0, CsrCashEntry::query()->where('cl2comb', '01825700026')->count());

        // PDF export succeeds for CSR user.
        $slug = Str::slug(now()->format('M d, Y'));
        Livewire::test(CsrSalesReportPage::class)
            ->call('exportPdf')
            ->assertFileDownloaded("rmph-csr-sales-{$slug}.pdf");
    }

    public function test_day_period_can_filter_by_time_range(): void
    {
        $today = now()->toDateString();

        DB::connection('ihomis')->table('hrqdissue')->insert([
            'docointkey' => 'K-LATE',
            'cl2comb' => '01825700026',
            'issuedte' => now()->format('Y-m-d 16:30:00'),
            'qty' => 3,
            'status' => 'A',
            'locacode' => 'CSSR',
            'pcchrgcod' => 'C26-003',
            'chrgcode' => 'DRUMF',
            'pchrgup' => 100.00,
            'pcchrgamt' => 300.00,
        ]);

        app(CsrSalesService::class)->saveCashQty([
            'period_type' => 'day',
            'entry_date' => $today,
            'cl2comb' => '01825700026',
            'unit_price' => 100.00,
            'item_description' => 'CBG PACK (MHJ)',
            'supplier_name' => 'MHJ CSR',
            'chrgcode' => 'DRUMF',
            'cash_qty' => 2,
        ], $this->csrUser);

        // Morning window includes 10:00:00 rows, excludes 16:30:00 row, and preserves daily cash entry.
        $morning = app(CsrSalesService::class)->periodSummary('day', [
            'date' => $today,
            'time_from' => '08:00',
            'time_to' => '12:00',
        ]);
        $this->assertSame(2, $morning['totals']['charge_slips']);
        $this->assertSame(5, $morning['totals']['charged_qty']);
        $this->assertSame(2, $morning['totals']['cash_qty']);

        // Afternoon window includes only C26-003 (16:30:00).
        $afternoon = app(CsrSalesService::class)->periodSummary('day', [
            'date' => $today,
            'time_from' => '16:00',
            'time_to' => '17:00',
        ]);
        $this->assertSame(1, $afternoon['totals']['charge_slips']);
        $this->assertSame(3, $afternoon['totals']['charged_qty']);
        $this->assertEqualsWithDelta(300.00, $afternoon['totals']['charged_sales'], 0.01);

        $this->actingAs($this->csrUser);
        Livewire::test(CsrSalesReportPage::class)
            ->set('data.time_from', '08:00')
            ->set('data.time_to', '12:00')
            ->assertSee('08:00 - 12:00')
            ->assertDontSee('C26-003');
    }

    public function test_csr_user_can_edit_cash_qty_in_specific_month_without_double_counting(): void
    {
        $today = now()->toDateString();
        $rowKey = '01825700026|100.00';

        $this->actingAs($this->csrUser);

        // Enter daily cash qty = 4 on today.
        Livewire::test(CsrSalesReportPage::class)
            ->call('saveRowCashQty', $rowKey, 4)
            ->assertHasNoErrors();

        // Switch to Specific Month and edit Cash Qty to 10.
        Livewire::test(CsrSalesReportPage::class)
            ->set('data.period', 'month')
            ->set('data.month', (int) now()->month)
            ->set('data.year', (int) now()->year)
            ->call('saveRowCashQty', $rowKey, 10)
            ->assertHasNoErrors();

        $month = app(CsrSalesService::class)->periodSummary('month', [
            'month' => (int) now()->month,
            'year' => (int) now()->year,
        ]);
        $this->assertSame(10, $month['totals']['cash_qty']);
        $this->assertEqualsWithDelta(1000.00, $month['totals']['cash_sales'], 0.01);

        // Year rollup uses 10 (not 4 + 10 = 14).
        $year = app(CsrSalesService::class)->periodSummary('year', [
            'year' => (int) now()->year,
        ]);
        $this->assertSame(10, $year['totals']['cash_qty']);

        // Daily view still preserves the daily entry of 4.
        $day = app(CsrSalesService::class)->periodSummary('day', ['date' => $today]);
        $this->assertSame(4, $day['totals']['cash_qty']);

        // Setting monthly override to 0 keeps Month at 0 even though daily entry = 4 exists.
        Livewire::test(CsrSalesReportPage::class)
            ->set('data.period', 'month')
            ->set('data.month', (int) now()->month)
            ->set('data.year', (int) now()->year)
            ->call('saveRowCashQty', $rowKey, 0)
            ->assertHasNoErrors();

        $monthZero = app(CsrSalesService::class)->periodSummary('month', [
            'month' => (int) now()->month,
            'year' => (int) now()->year,
        ]);
        $this->assertSame(0, $monthZero['totals']['cash_qty']);
    }

    private function configureFakeIhomisConnection(): void
    {
        config([
            'database.connections.ihomis' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
        ]);
        DB::purge('ihomis');

        $schema = Schema::connection('ihomis');

        $schema->create('hclass1', function ($table): void {
            $table->string('cl1comb')->primary();
            $table->string('ptcode')->nullable();
            $table->string('cl1desc')->nullable();
        });

        $schema->create('hclass2', function ($table): void {
            $table->string('cl2comb')->primary();
            $table->string('cl1comb')->nullable();
            $table->string('cl2desc')->nullable();
            $table->decimal('cl2retprc', 10, 2)->default(0);
            $table->string('cl2stat')->default('A');
        });

        $schema->create('hrqdissue', function ($table): void {
            $table->string('docointkey');
            $table->string('cl2comb');
            $table->dateTime('issuedte');
            $table->integer('qty');
            $table->string('status');
            $table->string('locacode');
            $table->string('pcchrgcod')->nullable();
            $table->string('chrgcode')->nullable();
            $table->decimal('pchrgup', 12, 2)->nullable();
            $table->decimal('pcchrgamt', 12, 2)->nullable();
        });

        $schema->create('hrqdreturn', function ($table): void {
            $table->string('docointkey');
            $table->string('cl2comb');
            $table->dateTime('returndate');
            $table->decimal('qty', 8, 2);
            $table->string('status');
            $table->string('locacode');
            $table->string('pcchrgcod')->nullable();
            $table->string('chrgcode')->nullable();
            $table->decimal('pcchrgamt', 12, 2)->nullable();
        });

        $ihomis = DB::connection('ihomis');

        $ihomis->table('hclass1')->insert([
            ['cl1comb' => '018257', 'ptcode' => '018', 'cl1desc' => 'MHJ CSR'],
            ['cl1comb' => '018233', 'ptcode' => '018', 'cl1desc' => 'HDU MHJ'],
        ]);

        $ihomis->table('hclass2')->insert([
            ['cl2comb' => '01825700026', 'cl1comb' => '018257', 'cl2desc' => 'CBG PACK (MHJ)', 'cl2retprc' => 100.00, 'cl2stat' => 'A'],
            ['cl2comb' => '018233002', 'cl1comb' => '018233', 'cl2desc' => 'IJ VEIN CATHETER, F.12 DOUBLE LUMEN (MHJ)', 'cl2retprc' => 7149.00, 'cl2stat' => 'A'],
            ['cl2comb' => '01825700099', 'cl1comb' => '018257', 'cl2desc' => 'PIGTAIL SET CATHETER (MHJ)', 'cl2retprc' => 6727.50, 'cl2stat' => 'A'],
            ['cl2comb' => '01825700059', 'cl1comb' => '018257', 'cl2desc' => 'GLOVES LARGE (NON STERILE) (MHJ)', 'cl2retprc' => 3.89, 'cl2stat' => 'A'],
        ]);

        $nowStr = now()->format('Y-m-d 10:00:00');

        $ihomis->table('hrqdissue')->insert([
            // Slip C26-001 spans both DRUMF and DRUM3.
            ['docointkey' => 'K1', 'cl2comb' => '01825700026', 'issuedte' => $nowStr, 'qty' => 2, 'status' => 'A', 'locacode' => 'CSSR', 'pcchrgcod' => 'C26-001', 'chrgcode' => 'DRUMF', 'pchrgup' => 100.00, 'pcchrgamt' => 200.00],
            ['docointkey' => 'K2', 'cl2comb' => '018233002', 'issuedte' => $nowStr, 'qty' => 1, 'status' => 'A', 'locacode' => 'CSSR', 'pcchrgcod' => 'C26-001', 'chrgcode' => 'DRUM3', 'pchrgup' => 7149.00, 'pcchrgamt' => 7149.00],
            // Slip C26-002 has same item at two prices.
            ['docointkey' => 'K3', 'cl2comb' => '01825700099', 'issuedte' => $nowStr, 'qty' => 1, 'status' => 'A', 'locacode' => 'CSSR', 'pcchrgcod' => 'C26-002', 'chrgcode' => 'DRUMF', 'pchrgup' => 5830.00, 'pcchrgamt' => 5830.00],
            ['docointkey' => 'K4', 'cl2comb' => '01825700099', 'issuedte' => $nowStr, 'qty' => 1, 'status' => 'A', 'locacode' => 'CSSR', 'pcchrgcod' => 'C26-002', 'chrgcode' => 'DRUMF', 'pchrgup' => 6727.50, 'pcchrgamt' => 6727.50],
            // Non-CSR location or cancelled rows must be ignored.
            ['docointkey' => 'K5', 'cl2comb' => '01825700026', 'issuedte' => $nowStr, 'qty' => 9, 'status' => 'A', 'locacode' => 'PHARM', 'pcchrgcod' => 'P26-001', 'chrgcode' => 'DRUMP', 'pchrgup' => 100.00, 'pcchrgamt' => 900.00],
            ['docointkey' => 'K6', 'cl2comb' => '01825700026', 'issuedte' => $nowStr, 'qty' => 5, 'status' => 'C', 'locacode' => 'CSSR', 'pcchrgcod' => 'C26-999', 'chrgcode' => 'DRUMF', 'pchrgup' => 100.00, 'pcchrgamt' => 500.00],
        ]);

        $ihomis->table('hrqdreturn')->insert([
            ['docointkey' => 'R1', 'cl2comb' => '01825700026', 'returndate' => $nowStr, 'qty' => 1, 'status' => 'A', 'locacode' => 'CSSR', 'pcchrgcod' => 'C26-001', 'chrgcode' => 'DRUMF', 'pcchrgamt' => 100.00],
        ]);
    }
}
