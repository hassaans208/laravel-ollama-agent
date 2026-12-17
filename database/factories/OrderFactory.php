<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'reference' => 'ORD-'.$this->faker->unique()->numberBetween(1000, 999999),
            'status' => $this->faker->randomElement(['pending', 'processing', 'shipped', 'delivered']),
            'total_cents' => $this->faker->numberBetween(500, 50000),
        ];
    }
}
