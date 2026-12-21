<?php

namespace Database\Factories;

use App\Enums\CheckinAttendeeType;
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
            'phone' => '628'.fake()->unique()->numerify('##########'),
        ];
    }
}
