<?php

namespace Database\Factories;

use App\Enums\DeliveryStatus;
use App\Models\Certificate;
use Illuminate\Database\Eloquent\Factories\Factory;

class CertificateDeliveryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'certificate_id' => Certificate::factory(),
            'status' => DeliveryStatus::Pending,
            'attempts' => 0,
        ];
    }
}
