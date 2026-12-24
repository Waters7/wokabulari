<?php

namespace Database\Factories;

use App\Models\Registration;
use App\Models\RegistrationDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RegistrationDocument>
 */
class RegistrationDocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'registration_id' => Registration::factory(),
            'label' => 'Ijazah',
            'path' => 'registrations/1/'.fake()->uuid().'.pdf',
            'mime' => 'application/pdf',
            'size' => 1200,
        ];
    }
}
