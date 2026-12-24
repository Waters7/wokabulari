<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\LanguageExperience;
use App\Enums\RegistrationStatus;
use App\Models\Language;
use App\Models\Registration;
use App\Models\RegistrationPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Registration>
 */
class RegistrationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'registration_period_id' => RegistrationPeriod::factory(),
            'language_id' => Language::factory(),
            'code' => Registration::newCode(),
            'name' => fake()->name(),
            'phone' => '628'.fake()->unique()->numerify('##########'),
            'email' => fake()->unique()->safeEmail(),
            'gender' => fake()->randomElement(Gender::cases()),
            'birth_date' => today()->subYears(21)->toDateString(),
            'school_name' => 'Poltekkes Kemenkes Manado',
            'major' => 'Keperawatan',
            'language_level' => LanguageExperience::None,
            'consented_at' => now(),
            'consent_version' => config('wokabulari.consent_version'),
            'locale' => 'id',
            'status' => RegistrationStatus::Submitted,
        ];
    }

    public function accepted(): static
    {
        return $this->state(fn () => ['status' => RegistrationStatus::Accepted, 'reviewed_at' => now()]);
    }
}
