<?php

namespace Database\Factories;

use App\Enums\ReviewStatus;
use App\Models\LateAttendanceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LateAttendanceRequest>
 */
class LateAttendanceRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->participant(),
            'date' => today(),
            'reason' => 'Ban motor bocor di jalan menuju kampus.',
            'latitude' => 1.4606,
            'longitude' => 124.8229,
            'accuracy_m' => 15,
            'distance_m' => 12,
            'face_distance' => 0.2,
            'warnings' => [],
            'status' => ReviewStatus::Pending,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => ['status' => ReviewStatus::Approved, 'reviewed_at' => now()]);
    }
}
