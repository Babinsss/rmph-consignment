<?php

namespace Tests\Feature;

use App\Enums\ItemCategory;
use App\Enums\RecipientType;
use App\Enums\UserRole;
use App\Filament\Pages\ReportsPage;
use App\Models\Item;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Ward;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Pharmacist Tester',
            'email' => 'pharma@rmph.test',
            'password' => bcrypt('secret'),
            'role' => UserRole::Pharmacist,
            'is_active' => true,
        ]);

        $supplier = Supplier::create(['name' => 'MHJ', 'code' => 'MHJ', 'is_active' => true]);
        $ward = Ward::create(['name' => 'CSR', 'code' => 'CSR', 'type' => 'unit', 'is_active' => true]);
        $this->item = Item::create([
            'stock_no' => 'MS-01',
            'description' => 'SURGICAL GLOVES 7.0',
            'category' => ItemCategory::MedicalSupply,
            'unit' => 'PAIR',
            'reorder_point' => 50,
            'is_active' => true,
        ]);

        $service = app(InventoryService::class);
        $service->recordDelivery([
            'dr_number' => 'DR-RPT-01',
            'supplier_id' => $supplier->id,
            'delivery_date' => now()->toDateString(),
        ], [
            [
                'item_id' => $this->item->id,
                'batch_number' => 'B-NEAR',
                'expiry_date' => now()->addDays(20)->toDateString(),
                'quantity' => 100,
                'unit_cost' => 25.00,
            ],
        ], $this->user->id);

        $service->recordIssuance([
            'reference_no' => 'ISS-RPT-01',
            'issuance_date' => now()->toDateString(),
            'recipient_type' => RecipientType::Ward->value,
            'ward_id' => $ward->id,
        ], [
            [
                'item_id' => $this->item->id,
                'quantity' => 60,
            ],
        ], $this->user->id);
    }

    public function test_unauthenticated_users_cannot_export_reports(): void
    {
        $this->get(route('reports.export', ['type' => 'stock_on_hand', 'format' => 'pdf']))
            ->assertRedirect();
    }

    public function test_all_reports_export_successfully_in_pdf_and_csv(): void
    {
        $this->actingAs($this->user);

        foreach (['stock_on_hand', 'deliveries', 'utilization', 'near_expiry'] as $type) {
            $pdf = $this->get(route('reports.export', ['type' => $type, 'format' => 'pdf']));
            $pdf->assertOk();
            $pdf->assertHeader('content-type', 'application/pdf');

            $csv = $this->get(route('reports.export', ['type' => $type, 'format' => 'csv']));
            $csv->assertOk();
            $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));
        }

        $cardPdf = $this->get(route('reports.export', [
            'type' => 'stock_card',
            'format' => 'pdf',
            'item_id' => $this->item->id,
        ]));
        $cardPdf->assertOk();
        $cardPdf->assertHeader('content-type', 'application/pdf');

        $cardCsv = $this->get(route('reports.export', [
            'type' => 'stock_card',
            'format' => 'csv',
            'item_id' => $this->item->id,
        ]));
        $cardCsv->assertOk();
        $this->assertStringContainsString('DR-RPT-01', $cardCsv->streamedContent());
        $this->assertStringContainsString('ISS-RPT-01', $cardCsv->streamedContent());
    }

    public function test_reports_page_preview_and_date_validation(): void
    {
        $this->actingAs($this->user);

        $page = new ReportsPage;
        $preview = $page->getPreviewData();
        $this->assertSame(1, $preview['total']);
        $this->assertContains('SURGICAL GLOVES 7.0', $preview['rows'][0]);

        $page->data['date_from'] = '2026-12-10';
        $page->data['date_to'] = '2026-12-01';
        $this->assertTrue($page->hasInvalidDateRange());
        $this->assertFalse($page->canExport());

        $page->data['date_from'] = null;
        $page->data['date_to'] = null;
        $page->data['type'] = 'stock_card';
        $page->data['item_id'] = null;
        $this->assertFalse($page->canExport());

        $page->data['item_id'] = $this->item->id;
        $this->assertTrue($page->canExport());
        $cardPreview = $page->getPreviewData();
        $this->assertSame(2, $cardPreview['total']);
    }
}
