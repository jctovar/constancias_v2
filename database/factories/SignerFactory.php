<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class SignerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => strtoupper(fake()->name()),
            'job_title' => fake()->jobTitle(),
            'email' => fake()->safeEmail(),
        ];
    }
}
