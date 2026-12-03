<?php

namespace Database\Factories;

use App\Models\Template;
use Illuminate\Database\Eloquent\Factories\Factory;

class TemplateFactory extends Factory
{
    protected $model = Template::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'file' => 'templates/'.fake()->lexify('?????.jpg'),
            'is_active' => true,
        ];
    }
}
