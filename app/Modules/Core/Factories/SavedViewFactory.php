<?php

namespace App\Modules\Core\Factories;

use App\Models\User;
use App\Modules\Core\Models\SavedView;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedView>
 */
class SavedViewFactory extends Factory
{
    protected $model = SavedView::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'page' => 'students',
            'name' => fake()->unique()->words(2, true),
            'filters' => ['status' => 'active'],
        ];
    }
}
