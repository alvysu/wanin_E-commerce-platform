<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\StockMovement>
 */
class StockMovementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement(['in', 'out', 'adjust', 'release']);
        $delta = fake()->numberBetween(1, 100);
        
        if (in_array($type, ['out', 'adjust'])) {
            $delta = -$delta;
        }

        return [
            'product_id' => Product::factory(),
            'delta' => $delta,
            'type' => $type,
            'ref_type' => fake()->randomElement(['order', 'adjustment', 'return', null]),
            'ref_id' => fake()->randomNumber(),
            'created_at' => fake()->dateTimeBetween('-1 year', 'now'),
        ];
    }

    /**
     * Create a new model instance.
     */
    public function newModel(array $attributes = [])
    {
        $model = new \App\Models\StockMovement($attributes);
        $model->timestamps = false;
        return $model;
    }
}
