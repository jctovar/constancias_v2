<?php

namespace Database\Factories;

use App\Enums\EventKind;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class EventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->sentence(4),
            'event_date' => fake()->date(),
            'contact_email' => fake()->safeEmail(),
            'body_text' => '<p>Por su participación en el evento.</p>',
            'template_id' => null,
            'footer_dark' => true,
            'kind' => EventKind::Certificate,
            'auto_send' => false,
        ];
    }
}
