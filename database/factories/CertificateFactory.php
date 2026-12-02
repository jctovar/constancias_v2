<?php

namespace Database\Factories;

use App\Models\Event;
use Illuminate\Database\Eloquent\Factories\Factory;

class CertificateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'recipient_name' => strtoupper(fake()->name()),
            'recipient_email' => fake()->unique()->safeEmail(),
            'custom_text' => null,
        ];
    }
}
