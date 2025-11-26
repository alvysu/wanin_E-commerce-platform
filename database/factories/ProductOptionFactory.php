<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ProductOption>
 */
class ProductOptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'name' => fake()->randomElement(['color', 'size', 'material', 'style']),
            'display_name' => fake()->randomElement(['顏色', '尺寸', '材質', '款式']),
            'sort_order' => fake()->numberBetween(1, 10),
            'is_active' => true,
        ];
    }

    /**
     * 顏色選項
     */
    public function color(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'color',
            'display_name' => '顏色',
        ]);
    }

    /**
     * 尺寸選項
     */
    public function size(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'size',
            'display_name' => '尺寸',
        ]);
    }

    /**
     * 材質選項
     */
    public function material(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'material',
            'display_name' => '材質',
        ]);
    }

    /**
     * 款式選項
     */
    public function style(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'style',
            'display_name' => '款式',
        ]);
    }
}

