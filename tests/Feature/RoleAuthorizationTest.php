<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $officer;
    private User $pharmacist;

    protected function setUp(): void
    {
        parent::setUp();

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
            'email' => 'pharmacist@rmph.test',
            'password' => bcrypt('secret'),
            'role' => UserRole::Pharmacist,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_access_all_resources(): void
    {
        $this->actingAs($this->admin);

        $this->get('/admin')->assertOk();
        $this->get('/admin/users')->assertOk();
        $this->get('/admin/items')->assertOk();
        $this->get('/admin/deliveries/create')->assertOk();
        $this->get('/admin/issuances/create')->assertOk();
        $this->get('/admin/supplier-returns/create')->assertOk();
        $this->get('/admin/reports-page')->assertOk();
    }

    public function test_consignment_officer_cannot_manage_users_but_manages_inventory(): void
    {
        $this->actingAs($this->officer);

        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/items/create')->assertOk();
        $this->get('/admin/deliveries/create')->assertOk();
        $this->get('/admin/issuances/create')->assertOk();
        $this->get('/admin/supplier-returns/create')->assertOk();
    }

    public function test_pharmacist_can_dispense_and_view_but_cannot_receive_deliveries_or_manage_users(): void
    {
        $this->actingAs($this->pharmacist);

        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/deliveries/create')->assertForbidden();
        $this->get('/admin/items')->assertOk();
        $this->get('/admin/stock-batches')->assertOk();
        $this->get('/admin/issuances/create')->assertOk();
        $this->get('/admin/reports-page')->assertOk();
    }
}
