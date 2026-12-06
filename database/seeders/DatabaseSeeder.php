<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            [
                'email' => 'admin@rmph.gov.ph',
                'name' => 'RMPH System Administrator',
                'password' => 'Admin123!',
                'role' => UserRole::Admin,
            ],
            [
                'email' => 'consignment@rmph.gov.ph',
                'name' => 'Consignment Officer',
                'password' => 'Consignment123!',
                'role' => UserRole::ConsignmentOfficer,
            ],
            [
                'email' => 'pharmacist@rmph.gov.ph',
                'name' => 'Consignment Pharmacist',
                'password' => 'Pharmacist123!',
                'role' => UserRole::Pharmacist,
            ],
        ];

        foreach ($users as $data) {
            User::query()->updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => Hash::make($data['password']),
                    'role' => $data['role'],
                    'is_active' => true,
                ]
            );
        }

        $wards = [
            ['code' => 'CSR', 'name' => 'CSR (Central Supply Room)', 'type' => 'unit'],
            ['code' => 'OPTHA', 'name' => 'OPTHA DEPT', 'type' => 'department'],
            ['code' => 'DIALYSIS', 'name' => 'DIALYSIS', 'type' => 'unit'],
            ['code' => 'GUGMA', 'name' => 'GUGMA DIALYSIS', 'type' => 'unit'],
            ['code' => 'LANOT', 'name' => 'LANOT DIALYSIS', 'type' => 'unit'],
            ['code' => 'ER', 'name' => 'ER', 'type' => 'ward'],
            ['code' => 'OR', 'name' => 'OR', 'type' => 'unit'],
            ['code' => 'ICU', 'name' => 'ICU', 'type' => 'ward'],
            ['code' => 'NICU', 'name' => 'NICU', 'type' => 'ward'],
            ['code' => 'DR', 'name' => 'DR', 'type' => 'unit'],
            ['code' => 'PEDIA', 'name' => 'PEDIA WARD', 'type' => 'ward'],
            ['code' => 'MEDICAL', 'name' => 'MEDICAL WARD', 'type' => 'ward'],
            ['code' => 'SURGICAL', 'name' => 'SURGICAL WARD', 'type' => 'ward'],
            ['code' => 'OBGYNE', 'name' => 'OB-GYNE WARD', 'type' => 'ward'],
            ['code' => 'PHARMMAIN', 'name' => 'PHARMACY MAIN', 'type' => 'pharmacy'],
            ['code' => 'PHARMOPD', 'name' => 'PHARMACY OPD', 'type' => 'pharmacy'],
        ];

        foreach ($wards as $ward) {
            Ward::query()->firstOrCreate(
                ['name' => $ward['name']],
                [
                    'code' => $ward['code'],
                    'type' => $ward['type'],
                    'is_active' => true,
                ]
            );
        }

        $this->call([
            StockCardCsvSeeder::class,
        ]);

        $erWard = Ward::query()->where('code', 'ER')->first();
        if ($erWard) {
            User::query()->updateOrCreate(
                ['email' => 'er@rmph.gov.ph'],
                [
                    'name' => 'ER Cost Center',
                    'password' => Hash::make('Ward123!'),
                    'role' => UserRole::Ward,
                    'ward_id' => $erWard->id,
                    'is_active' => true,
                ]
            );
        }
    }
}
