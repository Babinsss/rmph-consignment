<?php

namespace Tests\Feature;

use App\Enums\ItemCategory;
use App\Enums\UserRole;
use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItemStockNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_generates_sequential_stock_numbers_per_category_and_assigns_on_create(): void
    {
        $this->assertSame('MS-0001', Item::generateNextStockNo(ItemCategory::MedicalSupply));
        $this->assertSame('DM-0001', Item::generateNextStockNo(ItemCategory::DrugMedicine));

        $firstSupply = Item::create([
            'description' => 'WADDING SHEET 4 INCHES',
            'category' => ItemCategory::MedicalSupply,
            'unit' => 'PIECE',
            'reorder_point' => 20,
        ]);
        $this->assertSame('MS-0001', $firstSupply->stock_no);

        Item::create([
            'stock_no' => 'MS-0336',
            'description' => 'ENDOTRACHEAL TUBE #7.0',
            'category' => ItemCategory::MedicalSupply,
            'unit' => 'PIECE',
            'reorder_point' => 20,
        ]);

        $nextSupply = Item::create([
            'description' => 'NEW SUPPLY ITEM',
            'category' => ItemCategory::MedicalSupply,
            'unit' => 'PIECE',
            'reorder_point' => 20,
        ]);
        $this->assertSame('MS-0337', $nextSupply->stock_no);

        $firstDrug = Item::create([
            'description' => 'CEFAZOLIN 1G VIAL',
            'category' => ItemCategory::DrugMedicine,
            'unit' => 'VIAL',
            'reorder_point' => 10,
        ]);
        $this->assertSame('DM-0001', $firstDrug->stock_no);
    }

    public function test_create_item_page_prefills_next_automatic_stock_number(): void
    {
        Item::create([
            'stock_no' => 'MS-0336',
            'description' => 'EXISTING ITEM',
            'category' => ItemCategory::MedicalSupply,
            'unit' => 'PIECE',
            'reorder_point' => 20,
        ]);

        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@rmph.test',
            'password' => bcrypt('secret'),
            'role' => UserRole::Admin,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get('/admin/items/create')
            ->assertOk()
            ->assertSee('MS-0337');
    }
}
