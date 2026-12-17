<?php

namespace Database\Seeders;

use App\Models\Doc;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $alice = User::factory()->create([
            'name' => 'Alice Example',
            'email' => 'alice@example.com',
        ]);

        $bob = User::factory()->create([
            'name' => 'Bob Example',
            'email' => 'bob@example.com',
        ]);

        Order::factory()->create([
            'user_id' => $alice->id,
            'reference' => 'ORD-1001',
            'status' => 'shipped',
            'total_cents' => 4999,
        ]);

        Order::factory()->create([
            'user_id' => $bob->id,
            'reference' => 'ORD-2001',
            'status' => 'processing',
            'total_cents' => 1299,
        ]);

        Doc::factory()->create([
            'title' => 'Shipping Policy',
            'content' => 'Standard shipping takes 3 to 5 business days. Expedited shipping takes 1 to 2 business days and is available at checkout for an additional fee.',
        ]);

        Doc::factory()->create([
            'title' => 'Return Policy',
            'content' => 'Items can be returned within 30 days of delivery for a full refund, provided they are unused and in their original packaging.',
        ]);
    }
}
