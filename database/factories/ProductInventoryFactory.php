<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ProductInventory>
 */
class ProductInventoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $stockQty = fake()->numberBetween(0, 1000);
        $safetyStock = fake()->numberBetween(5, 50);

        return [
            'product_id' => Product::factory(),
            'stock_qty' => $stockQty,
            'safety_stock' => $safetyStock,
            'updated_at' => now(),
        ];
    }

    /**
     * Indicate that the inventory is in stock.
     */
    public function inStock(): static
    {
        return $this->state(fn (array $attributes) => [
            'stock_qty' => fake()->numberBetween(50, 500),
            'safety_stock' => fake()->numberBetween(10, 50),
        ]);
    }

    /**
     * Indicate that the inventory is low stock.
     */
    public function lowStock(): static
    {
        $safetyStock = fake()->numberBetween(5, 20);
        return $this->state(fn (array $attributes) => [
            'stock_qty' => fake()->numberBetween(1, $safetyStock),
            'safety_stock' => $safetyStock,
        ]);
    }

    /**
     * Indicate that the inventory is out of stock.
     */
    public function outOfStock(): static
    {
        return $this->state(fn (array $attributes) => [
            'stock_qty' => 0,
            'safety_stock' => fake()->numberBetween(5, 20),
        ]);
    }
}
