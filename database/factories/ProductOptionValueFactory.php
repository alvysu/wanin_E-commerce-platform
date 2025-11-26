<?php

namespace Database\Factories;

use App\Models\ProductOption;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ProductOptionValue>
 */
class ProductOptionValueFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_option_id' => ProductOption::factory(),
            'value' => fake()->word(),
            'display_value' => fake()->word(),
            'color_code' => null,
            'image_url' => null,
            'sort_order' => fake()->numberBetween(1, 10),
            'is_active' => true,
        ];
    }

    /**
     * 顏色選項值
     */
    public function colorValue(string $color, string $displayColor, string $colorCode): static
    {
        return $this->state(fn (array $attributes) => [
            'value' => $color,
            'display_value' => $displayColor,
            'color_code' => $colorCode,
        ]);
    }

    /**
     * 尺寸選項值
     */
    public function sizeValue(string $size): static
    {
        return $this->state(fn (array $attributes) => [
            'value' => $size,
            'display_value' => $size,
        ]);
    }
}

