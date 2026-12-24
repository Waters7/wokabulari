<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\SessionStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Tipe ditulis eksplisit: Larastan tidak membaca casts() model ini sehingga kolom terbaca sebagai string dari migrasi,
 * dan relasi tanpa generik terbaca sebagai Model.
 *
 * @property SessionStatus $status
 * @property CarbonImmutable $date
 * @property Carbon|null $started_at
 * @property Carbon|null $ended_at
 * @property string|null $public_checkin_token
 * @property Carbon|null $public_checkin_opens_at
 * @property Carbon|null $public_checkin_closes_at
 * @property-read Classroom|null $classroom
 * @property-read User|null $teacher
 * @property-read Collection<int, User> $coTeachers
 */
class LearningSession extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = ['classroom_id', 'teacher_id', 'date', 'start_time', 'end_time', 'topic', 'objectives', 'status', 'started_at', 'ended_at'];

    protected function casts(): array
    {
        return [
            'date' => DateOnly::class,
            'status' => SessionStatus::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'public_checkin_opens_at' => 'datetime',
            'public_checkin_closes_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['teacher_id', 'date', 'start_time', 'end_time', 'topic', 'status'])->logOnlyDirty()->dontLogEmptyChanges()->useLogName('sesi');
    }

    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    /**
     * Pengajar pendamping: ikut melihat dan mengelola sesi selain pengajar sesi.
     *
     * @return BelongsToMany<User, $this>
     */
    public function coTeachers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'learning_session_teacher')->withTimestamps();
    }

    /** Pengajar sesi atau salah satu pengajar pendampingnya. */
    public function isTaughtBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($this->teacher_id === $user->id) {
            return true;
        }

        return $this->relationLoaded('coTeachers')
            ? $this->coTeachers->contains('id', $user->id)
            : $this->coTeachers()->whereKey($user->id)->exists();
    }

    public function codes(): HasMany
    {
        return $this->hasMany(SessionAttendanceCode::class);
    }

    /** Kode yang sedang berlaku (aktif & belum kedaluwarsa). */
    public function activeCode(): HasOne
    {
        return $this->hasOne(SessionAttendanceCode::class)
            ->where('is_active', true)
            ->where('expires_at', '>', now())
            ->latestOfMany();
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(SessionAttendance::class);
    }

    /** @return HasMany<SessionCheckin, $this> */
    public function checkins(): HasMany
    {
        return $this->hasMany(SessionCheckin::class);
    }

    /** Absen QR tanpa login sedang dibuka (diperiksa di server dengan jam server). */
    public function publicCheckinIsOpen(): bool
    {
        return filled($this->public_checkin_token)
            && $this->public_checkin_opens_at?->lte(now())
            && $this->public_checkin_closes_at?->gt(now());
    }

    public function components(): HasMany
    {
        return $this->hasMany(SessionAssessmentComponent::class)->orderBy('id');
    }

    /** Foto/file dokumentasi kelas saat mulai & akhir sesi. */
    public function documentations(): HasMany
    {
        return $this->hasMany(SessionDocumentation::class)->orderBy('id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(SessionNote::class)->latest();
    }

    public function materials(): HasMany
    {
        return $this->hasMany(SessionMaterial::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Sesi yang boleh dilihat pengajar: semua sesi kelas yang ia pegang sebagai pengajar utama, selain itu hanya sesi atas namanya atau yang ia dampingi. */
    public function scopeForTeacher(Builder $query, User $user): void
    {
        if ($user->can('session.view-all')) {
            return;
        }

        $query->where(fn (Builder $q) => $q
            ->where('learning_sessions.teacher_id', $user->id)
            ->orWhereHas('coTeachers', fn (Builder $t) => $t->whereKey($user->id))
            ->orWhereHas('classroom', fn (Builder $c) => $c->where('classrooms.teacher_id', $user->id)));
    }

    /** Sesi yang dijadwalkan untuk pengajar: atas namanya, sebagai pendamping, atau sesi tanpa pengajar di kelas yang ia pegang sebagai pengajar utama. */
    public function scopeAssignedTo(Builder $query, User|int $user): void
    {
        $id = $user instanceof User ? $user->id : $user;

        $query->where(fn (Builder $q) => $q
            ->where('learning_sessions.teacher_id', $id)
            ->orWhereHas('coTeachers', fn (Builder $t) => $t->whereKey($id))
            ->orWhere(fn (Builder $n) => $n
                ->whereNull('learning_sessions.teacher_id')
                ->whereHas('classroom', fn (Builder $c) => $c->where('classrooms.teacher_id', $id))));
    }

    public function scopeOnDate(Builder $query, CarbonInterface|string $date): void
    {
        $query->whereDate('date', $date);
    }

    public function startsAt(): CarbonInterface
    {
        return $this->date->copy()->setTimeFromTimeString($this->start_time);
    }

    public function endsAt(): CarbonInterface
    {
        return $this->date->copy()->setTimeFromTimeString($this->end_time);
    }

    public function isOngoing(): bool
    {
        return $this->status === SessionStatus::Ongoing;
    }

    public function isCompleted(): bool
    {
        return $this->status === SessionStatus::Completed;
    }

    public function timeRange(): string
    {
        return jam($this->start_time).'–'.jam($this->end_time);
    }
}
