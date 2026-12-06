<?php

namespace Database\Seeders;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ProcurePilotDemoSeeder extends Seeder
{
    public function run(): void
    {
        $roles = collect([
            'requester' => 'Requester', 'procurement_reviewer' => 'Procurement reviewer', 'finance_approver' => 'Finance approver', 'administrator' => 'Administrator',
        ])->mapWithKeys(fn (string $name, string $code) => [$code => Role::firstOrCreate(['code' => $code], ['name' => $name])]);

        foreach ([['Northwind Demo', 'northwind-demo'], ['Contoso Demo', 'contoso-demo']] as [$name, $slug]) {
            $organization = Organization::firstOrCreate(['slug' => $slug], ['name' => $name]);
            $category = Category::firstOrCreate(['organization_id' => $organization->id, 'code' => 'IT-EQUIPMENT'], ['name' => 'IT Equipment']);
            Budget::firstOrCreate(['organization_id' => $organization->id, 'category_id' => $category->id, 'department' => 'Sales', 'fiscal_period' => '2026'], ['allocated_amount' => 500000, 'committed_amount' => 0]);
            foreach (['requester' => 'Requester', 'finance_approver' => 'Approver'] as $roleCode => $suffix) {
                $user = User::firstOrCreate(['email' => strtolower(str_replace(' ', '.', $slug)).".$roleCode@example.test"], ['organization_id' => $organization->id, 'name' => "$name $suffix", 'password' => Hash::make('synthetic-password')]);
                $user->roles()->syncWithoutDetaching([$roles[$roleCode]->id]);
            }
        }
    }
}
