<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ProductSku>
 */
class ProductSkuFactory extends Factory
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
            'sku_code' => fake()->unique()->bothify('SKU-####-????'),
            'barcode' => fake()->optional()->ean13(),
            'price' => fake()->optional()->randomFloat(2, 100, 10000),
            'cost_price' => fake()->optional()->randomFloat(2, 50, 5000),
            'stock_qty' => $stockQty,
            'safety_stock' => $safetyStock,
            'reserved_qty' => 0,
            'is_active' => true,
            'is_default' => false,
            'image_url' => fake()->optional()->imageUrl(),
            'metadata' => null,
        ];
    }

    /**
     * Indicate that the SKU is the default SKU (無規格商品使用).
     */
    public function default(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_default' => true,
            'sku_code' => 'DEFAULT-' . fake()->unique()->numerify('########'),
        ]);
    }

    /**
     * Indicate that the SKU is in stock.
     */
    public function inStock(): static
    {
        return $this->state(fn (array $attributes) => [
            'stock_qty' => fake()->numberBetween(50, 500),
            'safety_stock' => fake()->numberBetween(10, 50),
        ]);
    }

    /**
     * Indicate that the SKU is low stock.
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
     * Indicate that the SKU is out of stock.
     */
    public function outOfStock(): static
    {
        return $this->state(fn (array $attributes) => [
            'stock_qty' => 0,
            'safety_stock' => fake()->numberBetween(5, 20),
        ]);
    }
}

