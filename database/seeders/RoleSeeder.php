<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'Super Admin', 'slug' => 'admin', 'description' => 'Store administration'],
            ['name' => 'Content Manager', 'slug' => 'content-manager', 'description' => 'Website content and communications'],
            ['name' => 'Product Manager', 'slug' => 'product-manager', 'description' => 'Products and categories'],
            ['name' => 'Order Manager', 'slug' => 'order-manager', 'description' => 'Orders and fulfilment'],
            ['name' => 'Customer', 'slug' => 'customer', 'description' => 'Store customer'],
            ['name' => 'Fulfilment Staff', 'slug' => 'fulfilment-staff', 'description' => 'Order fulfilment staff'],
        ] as $role) {
            Role::query()->updateOrCreate(
                ['slug' => $role['slug']],
                ['name' => $role['name'], 'description' => $role['description']]
            );
        }
    }
}
