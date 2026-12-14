<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\CsrStockCardPage;
use App\Models\User;
use App\Models\Ward;
use App\Services\CsrStockCardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CsrStockCardTest extends TestCase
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
            'name' => 'Consignment Officer',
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
            'email' => 'csr@rmph.test',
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

    public function test_csr_and_medical_supplies_consignment_staff_can_access_stock_card(): void
    {
        $this->actingAs($this->csrUser);
        $this->get('/admin/csr-stock-card')->assertOk();

        $this->flushSession();
        $this->actingAs($this->officer);
        $this->get('/admin/csr-stock-card')->assertOk();
        $this->get('/admin/csr-sales-report')->assertForbidden();

        $this->flushSession();
        $this->actingAs($this->admin);
        $this->get('/admin/csr-stock-card')->assertOk();
    }

    public function test_non_csr_wards_pharmacists_and_inactive_csr_cannot_access_stock_card(): void
    {
        $this->actingAs($this->erUser);
        $this->get('/admin/csr-stock-card')->assertForbidden();

        $this->flushSession();
        $this->actingAs($this->pharmacist);
        $this->get('/admin/csr-stock-card')->assertForbidden();

        $this->csrWard->update(['is_active' => false]);
        $this->csrUser->refresh();
        $this->assertFalse($this->csrUser->canAccessCsrStockCard());
    }

    public function test_item_stock_card_calculates_balances_and_shows_patient_names(): void
    {
        $card = app(CsrStockCardService::class)->itemStockCard('01825700042', [
            'date_from' => '2026-10-01',
            'date_to' => '2026-10-31',
        ]);

        $this->assertNull($card['error']);
        $this->assertNotNull($card['item']);
        $this->assertSame('MHJ MEDICAL AND LABORATORY SUPPLY', $card['item']->supplier_name);
        $this->assertSame(12.0, $card['item']->current_stock);

        // Current stock (12) = Nov net (-5 issued) => Oct ending = 17.
        // Oct net = +100 del + 10 adj(+) + 2 ret - 90 charged - 5 cash - 3 adj(-) = +14 => Oct opening = 3.
        $this->assertSame(3.0, $card['opening_balance']);
        $this->assertSame(100.0, $card['totals']['deliveries_qty']);
        $this->assertSame(10.0, $card['totals']['manual_in_qty']);
        $this->assertSame(2.0, $card['totals']['returns_qty']);
        $this->assertSame(90.0, $card['totals']['charged_out_qty']);
        $this->assertSame(5.0, $card['totals']['cash_out_qty']);
        $this->assertSame(3.0, $card['totals']['other_adj_out_qty']);
        $this->assertSame(17.0, $card['ending_balance']);
        $this->assertSame(2, $card['totals']['charge_slips']);

        $chargedMovements = $card['movements']->where('category', 'charged')->values();
        $this->assertCount(2, $chargedMovements);
        $this->assertSame('DELA CRUZ, JUAN SANTOS', $chargedMovements[0]->party_name);
        $this->assertSame('C26-100', $chargedMovements[0]->reference_no);
        $this->assertSame('REYES, MARIA', $chargedMovements[1]->party_name);
        $this->assertSame('C26-101', $chargedMovements[1]->reference_no);

        $returnMovement = $card['movements']->firstWhere('category', 'return');
        $this->assertNotNull($returnMovement);
        $this->assertSame('DELA CRUZ, JUAN SANTOS', $returnMovement->party_name);

        $this->actingAs($this->officer);

        Livewire::test(CsrStockCardPage::class)
            ->set('data.date_from', '2026-10-01')
            ->set('data.date_to', '2026-10-31')
            ->set('data.cl2comb', '01825700042')
            ->assertSee('DELA CRUZ, JUAN SANTOS')
            ->assertSee('REYES, MARIA')
            ->assertSee('C26-100')
            ->call('exportPdf')
            ->assertFileDownloaded('SYRINGE 3CC (MHJ).pdf')
            ->call('exportCsv')
            ->assertFileDownloaded('SYRINGE 3CC (MHJ).csv');
    }

    public function test_item_export_sanitizes_slashes_and_quotes_in_item_name(): void
    {
        DB::connection('ihomis')->table('hclass2')
            ->where('cl2comb', '01825700042')
            ->update(['cl2desc' => 'SYRINGE W/ NEEDLE 3CC G-23 X 1" STERILE (MHJ)']);

        $this->actingAs($this->officer);

        Livewire::test(CsrStockCardPage::class)
            ->set('data.date_from', '2026-10-01')
            ->set('data.date_to', '2026-10-31')
            ->set('data.cl2comb', '01825700042')
            ->call('exportPdf')
            ->assertFileDownloaded('SYRINGE W- NEEDLE 3CC G-23 X 1 STERILE (MHJ).pdf');
    }

    public function test_supplier_summary_filters_items_and_exports_reports(): void
    {
        $summary = app(CsrStockCardService::class)->supplierSummary('006', [
            'date_from' => '2026-10-01',
            'date_to' => '2026-10-31',
        ]);

        $this->assertNull($summary['error']);
        $this->assertSame('MHJ MEDICAL AND LABORATORY SUPPLY', $summary['supplier']['suppname']);
        $this->assertCount(1, $summary['rows']);

        $row = $summary['rows']->first();
        $this->assertSame('01825700042', $row->cl2comb);
        $this->assertSame(3.0, $row->opening_balance);
        $this->assertSame(110.0, $row->received_qty);
        $this->assertSame(90.0, $row->charged_qty);
        $this->assertSame(2.0, $row->return_qty);
        $this->assertSame(8.0, $row->cash_adj_out_qty);
        $this->assertSame(17.0, $row->ending_balance);

        $this->actingAs($this->csrUser);
        $slug = Str::slug('MHJ MEDICAL AND LABORATORY SUPPLY-Oct 01, 2026 - Oct 31, 2026');

        Livewire::test(CsrStockCardPage::class)
            ->set('data.date_from', '2026-10-01')
            ->set('data.date_to', '2026-10-31')
            ->set('data.supplier', '006')
            ->assertSee('SYRINGE 3CC (MHJ)')
            ->assertDontSee('IV CANNULA G.26 (BEROVAN)')
            ->call('exportPdf')
            ->assertFileDownloaded("rmph-csr-supplier-stock-card-{$slug}.pdf")
            ->call('exportCsv')
            ->assertFileDownloaded("rmph-csr-supplier-stock-card-{$slug}.csv")
            ->call('selectItem', '01825700042')
            ->assertSet('data.cl2comb', '01825700042')
            ->assertSee('DELA CRUZ, JUAN SANTOS');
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

        $schema->create('hsupplier', function ($table): void {
            $table->string('suppcode')->primary();
            $table->string('suppname')->nullable();
        });

        $schema->create('hclass1', function ($table): void {
            $table->string('cl1comb')->primary();
            $table->string('ptcode')->nullable();
            $table->string('cl1desc')->nullable();
        });

        $schema->create('hclass2', function ($table): void {
            $table->string('cl2comb')->primary();
            $table->string('cl1comb')->nullable();
            $table->string('cl2desc')->nullable();
            $table->string('uomcode')->nullable();
            $table->decimal('cl2retprc', 10, 2)->default(0);
            $table->string('cl2stat')->default('A');
        });

        $schema->create('hclass2h', function ($table): void {
            $table->string('cl2comb');
            $table->dateTime('cl2dteas');
            $table->string('hclass2sub')->nullable();
            $table->string('stockbal')->nullable();
            $table->string('begbal')->nullable();
            $table->decimal('costprc', 12, 2)->default(0);
            $table->decimal('cl2retprc', 8, 2)->default(0);
            $table->string('stockloc')->nullable();
        });

        $schema->create('hstkdelivery', function ($table): void {
            $table->string('intkey')->primary();
            $table->string('cl2comb');
            $table->dateTime('deldteas');
            $table->decimal('delqty', 12, 2);
            $table->string('delstat');
            $table->string('stockloc');
            $table->string('wardcode')->nullable();
            $table->string('itemcode')->nullable();
            $table->string('delno')->nullable();
            $table->string('sinvoice')->nullable();
            $table->string('risno')->nullable();
            $table->string('pono')->nullable();
            $table->string('lotno')->nullable();
            $table->dateTime('expiredte')->nullable();
            $table->decimal('uprice', 12, 2)->default(0);
        });

        $schema->create('hperson', function ($table): void {
            $table->string('hpercode')->primary();
            $table->string('patlast')->nullable();
            $table->string('patfirst')->nullable();
            $table->string('patmiddle')->nullable();
            $table->string('patsuffix')->nullable();
        });

        $schema->create('hrqdissue', function ($table): void {
            $table->string('docointkey');
            $table->string('hpercode')->nullable();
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
            $table->string('hpercode')->nullable();
            $table->string('cl2comb');
            $table->dateTime('returndate');
            $table->decimal('qty', 8, 2);
            $table->string('status');
            $table->string('locacode');
            $table->string('pcchrgcod')->nullable();
            $table->string('chrgcode')->nullable();
            $table->decimal('pchrgup', 12, 2)->nullable();
            $table->string('remarks')->nullable();
        });

        $schema->create('hadjust', function ($table): void {
            $table->string('refno');
            $table->dateTime('trandate');
            $table->string('itemtype');
            $table->string('itemcode');
            $table->decimal('qty', 12, 2);
            $table->string('plusminus');
            $table->string('adjremarks')->nullable();
            $table->string('adjlocation')->nullable();
            $table->string('locacode');
            $table->string('adjcancel')->nullable();
            $table->string('lotno')->nullable();
            $table->string('accounts')->nullable();
        });

        $ihomis = DB::connection('ihomis');

        $ihomis->table('hsupplier')->insert([
            ['suppcode' => '006', 'suppname' => 'MHJ MEDICAL AND LABORATORY SUPPLY'],
            ['suppcode' => '005', 'suppname' => 'BEROVAN MARKETING INC'],
        ]);

        $ihomis->table('hclass1')->insert([
            ['cl1comb' => '018257', 'ptcode' => '018', 'cl1desc' => 'MHJ CSR'],
            ['cl1comb' => '018261', 'ptcode' => '018', 'cl1desc' => 'BEROVAN CSR'],
        ]);

        $ihomis->table('hclass2')->insert([
            ['cl2comb' => '01825700042', 'cl1comb' => '018257', 'cl2desc' => 'SYRINGE 3CC (MHJ)', 'uomcode' => 'PC', 'cl2retprc' => 4.20, 'cl2stat' => 'A'],
            ['cl2comb' => '018261065', 'cl1comb' => '018261', 'cl2desc' => 'IV CANNULA G.26 (BEROVAN)', 'uomcode' => 'PC', 'cl2retprc' => 15.00, 'cl2stat' => 'A'],
        ]);

        $ihomis->table('hclass2h')->insert([
            ['cl2comb' => '01825700042', 'cl2dteas' => '2025-08-03 11:43:09', 'hclass2sub' => 'DRUMF', 'stockbal' => '12', 'begbal' => '3', 'costprc' => 2.80, 'cl2retprc' => 4.20, 'stockloc' => 'CSSR'],
            ['cl2comb' => '018261065', 'cl2dteas' => '2025-08-03 11:43:09', 'hclass2sub' => 'DRUMF', 'stockbal' => '50', 'begbal' => '50', 'costprc' => 10.00, 'cl2retprc' => 15.00, 'stockloc' => 'CSSR'],
        ]);

        $ihomis->table('hstkdelivery')->insert([
            ['intkey' => 'D-OCT-1', 'cl2comb' => '01825700042', 'deldteas' => '2026-10-05 09:00:00', 'delqty' => 100.00, 'delstat' => 'A', 'stockloc' => 'CSSR', 'wardcode' => '006', 'itemcode' => 'DRUMF', 'sinvoice' => 'SI400', 'risno' => 'RS400', 'pono' => 'PO400', 'lotno' => 'LOT1', 'uprice' => 2.80],
            ['intkey' => 'D-BER-1', 'cl2comb' => '018261065', 'deldteas' => '2026-10-02 09:00:00', 'delqty' => 25.00, 'delstat' => 'A', 'stockloc' => 'CSSR', 'wardcode' => '005', 'itemcode' => 'DRUMF', 'sinvoice' => 'SI401', 'risno' => 'RS401', 'pono' => 'PO401', 'lotno' => 'LOT2', 'uprice' => 10.00],
        ]);

        $ihomis->table('hperson')->insert([
            ['hpercode' => 'P001', 'patlast' => 'DELA CRUZ', 'patfirst' => 'JUAN', 'patmiddle' => 'SANTOS', 'patsuffix' => ''],
            ['hpercode' => 'P002', 'patlast' => 'REYES', 'patfirst' => 'MARIA', 'patmiddle' => '', 'patsuffix' => ''],
        ]);

        $ihomis->table('hrqdissue')->insert([
            ['docointkey' => 'ISS-1', 'hpercode' => 'P001', 'cl2comb' => '01825700042', 'issuedte' => '2026-10-10 10:00:00', 'qty' => 60, 'status' => 'A', 'locacode' => 'CSSR', 'pcchrgcod' => 'C26-100', 'chrgcode' => 'DRUMF', 'pchrgup' => 4.20, 'pcchrgamt' => 252.00],
            ['docointkey' => 'ISS-2', 'hpercode' => 'P002', 'cl2comb' => '01825700042', 'issuedte' => '2026-10-15 14:00:00', 'qty' => 30, 'status' => 'A', 'locacode' => 'CSSR', 'pcchrgcod' => 'C26-101', 'chrgcode' => 'DRUMF', 'pchrgup' => 4.20, 'pcchrgamt' => 126.00],
            // November issuance used to verify October rollback balance.
            ['docointkey' => 'ISS-3', 'hpercode' => 'P001', 'cl2comb' => '01825700042', 'issuedte' => '2026-11-02 08:00:00', 'qty' => 5, 'status' => 'A', 'locacode' => 'CSSR', 'pcchrgcod' => 'C26-200', 'chrgcode' => 'DRUMF', 'pchrgup' => 4.20, 'pcchrgamt' => 21.00],
            // Cancelled issue must be excluded.
            ['docointkey' => 'ISS-C', 'hpercode' => 'P002', 'cl2comb' => '01825700042', 'issuedte' => '2026-10-16 09:00:00', 'qty' => 50, 'status' => 'C', 'locacode' => 'CSSR', 'pcchrgcod' => 'C26-999', 'chrgcode' => 'DRUMF', 'pchrgup' => 4.20, 'pcchrgamt' => 210.00],
        ]);

        $ihomis->table('hrqdreturn')->insert([
            ['docointkey' => 'RET-1', 'hpercode' => 'P001', 'cl2comb' => '01825700042', 'returndate' => '2026-10-12 11:00:00', 'qty' => 2.00, 'status' => 'A', 'locacode' => 'CSSR', 'pcchrgcod' => 'C26-100', 'chrgcode' => 'DRUMF', 'pchrgup' => 4.20, 'remarks' => 'Unused'],
        ]);

        $ihomis->table('hadjust')->insert([
            ['refno' => '2026-1', 'trandate' => '2026-10-08 13:00:00', 'itemtype' => 'SM', 'itemcode' => '01825700042', 'qty' => 10.00, 'plusminus' => '+', 'adjremarks' => 'DELIVERY 10/08/26', 'adjlocation' => 'CSR', 'locacode' => 'CSR', 'adjcancel' => '', 'lotno' => 'LOT1', 'accounts' => 'DRUMF'],
            ['refno' => '2026-2', 'trandate' => '2026-10-18 15:00:00', 'itemtype' => 'SM', 'itemcode' => '01825700042', 'qty' => 5.00, 'plusminus' => '-', 'adjremarks' => 'cash', 'adjlocation' => 'CSR', 'locacode' => 'CSR', 'adjcancel' => '', 'lotno' => 'LOT1', 'accounts' => 'DRUMF'],
            ['refno' => '2026-3', 'trandate' => '2026-10-20 16:00:00', 'itemtype' => 'SM', 'itemcode' => '01825700042', 'qty' => 3.00, 'plusminus' => '-', 'adjremarks' => 'wrong entry', 'adjlocation' => 'CSR', 'locacode' => 'CSR', 'adjcancel' => '', 'lotno' => 'LOT1', 'accounts' => 'DRUMF'],
        ]);
    }
}
