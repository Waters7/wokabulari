<?php

namespace Database\Factories;

use App\Enums\CheckinAttendeeType;
use App\Enums\CheckinMode;
use App\Models\LearningSession;
use App\Models\SessionCheckin;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SessionCheckin>
 */
class SessionCheckinFactory extends Factory
{
    public function definition(): array
    {
        return [
            'learning_session_id' => LearningSession::factory(),
            'attendee_type' => CheckinAttendeeType::Guest,
            'name' => fake()->name(),
            'institution' => fake()->company(),
            'position' => fake()->jobTitle(),
            'attendance_mode' => CheckinMode::Onsite,
            'phone' => '628'.fake()->unique()->numerify('##########'),
        ];
    }
}
