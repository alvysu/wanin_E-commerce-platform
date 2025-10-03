<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\OrderStatusTransition>
 */
class OrderStatusTransitionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $statuses = ['PENDING', 'PAID', 'SHIPPED', 'COMPLETED', 'CANCELLED', 'REFUNDED'];
        $fromStatus = fake()->randomElement($statuses);
        $toStatus = fake()->randomElement(array_diff($statuses, [$fromStatus]));

        return [
            'order_id' => Order::factory(),
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'reason' => fake()->sentence(),
            'by_user_id' => fake()->boolean(70) ? User::factory() : null,
            'created_at' => fake()->dateTimeBetween('-1 year', 'now'),
        ];
    }
}
