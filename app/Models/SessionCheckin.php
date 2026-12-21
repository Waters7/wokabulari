<?php

namespace App\Models;

use App\Enums\CheckinAttendeeType;
use App\Enums\CheckinMode;
use Database\Factories\SessionCheckinFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kehadiran lewat absen QR tanpa login (satu No. HP satu kali per sesi).
 *
 * @property CheckinAttendeeType $attendee_type
 * @property CheckinMode $attendance_mode
 * @property-read LearningSession $session
 * @property-read User|null $user
 */
class SessionCheckin extends Model
{
    /** @use HasFactory<SessionCheckinFactory> */
    use HasFactory;

    protected $fillable = ['learning_session_id', 'user_id', 'attendee_type', 'name', 'institution', 'position', 'attendance_mode', 'phone', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return [
            'attendee_type' => CheckinAttendeeType::class,
            'attendance_mode' => CheckinMode::class,
        ];
    }

    /** @return BelongsTo<LearningSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(LearningSession::class, 'learning_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
