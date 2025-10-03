<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 建立 8 個根分類
        $rootCategories = Category::factory(8)->create();

        // 為每個根分類建立 2-3 個子分類
        foreach ($rootCategories as $rootCategory) {
            Category::factory(fake()->numberBetween(2, 3))
                ->state(['parent_id' => $rootCategory->id])
                ->create();
        }
    }
}
