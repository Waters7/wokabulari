<?php

namespace Database\Factories;

use App\Models\Language;
use App\Models\RegistrationPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RegistrationPeriod>
 */
class RegistrationPeriodFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Kelas magang '.fake()->unique()->numberBetween(1, 999),
            'opens_at' => now()->subDay(),
            'closes_at' => now()->addWeek(),
            'min_age' => null,
            'requirements' => null,
            'documents' => [],
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['opens_at' => null, 'closes_at' => null]);
    }

    public function upcoming(): static
    {
        return $this->state(fn () => ['opens_at' => now()->addWeek(), 'closes_at' => now()->addWeeks(3)]);
    }

    public function closed(): static
    {
        return $this->state(fn () => ['opens_at' => now()->subWeeks(3), 'closes_at' => now()->subWeek()]);
    }

    public function forLanguages(Language ...$languages): static
    {
        return $this->afterCreating(fn (RegistrationPeriod $period) => $period->languages()->sync(collect($languages)->pluck('id')));
    }
}
