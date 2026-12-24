<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\StaffUnit;
use App\Support\Locale;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;

#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsActivity, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'email', 'username', 'phone', 'password', 'photo_path',
        'is_active', 'receives_meals', 'must_change_password', 'leaderboard_anonymous', 'locale', 'consented_at', 'consent_version', 'last_login_at',
    ];

    protected $attributes = [
        'is_active' => true,
        'receives_meals' => false,
        'must_change_password' => false,
        'leaderboard_anonymous' => false,
    ];

    /** Urutan prioritas untuk menentukan role utama pengguna. */
    protected const ROLE_PRIORITY = [
        Role::SuperAdmin, Role::Leader, Role::ProgramAdmin, Role::Teacher,
        Role::Staff, Role::Guardian, Role::Participant,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'receives_meals' => 'boolean',
            'must_change_password' => 'boolean',
            'leaderboard_anonymous' => 'boolean',
            'consented_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deleted_identity' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Akun terhapus melepas NIS/email/HP agar bisa dipakai akun lain; disimpan untuk dikembalikan saat dipulihkan.
        static::softDeleted(function (User $user) {
            $identity = array_filter(['username' => $user->username, 'email' => $user->email, 'phone' => $user->phone], fn ($value) => filled($value));

            if ($identity !== []) {
                $user->forceFill(['deleted_identity' => $identity, 'username' => null, 'email' => null, 'phone' => null])->saveQuietly();
            }
        });

        static::restoring(function (User $user) {
            $identity = $user->deleted_identity ?? [];

            foreach ($identity as $field => $value) {
                if (static::query()->where($field, $value)->whereKeyNot($user->id)->exists()) {
                    $label = ['username' => 'NIS/NIP', 'email' => __('Email'), 'phone' => 'No. HP'][$field] ?? $field;

                    throw new InvalidArgumentException(__(':user tidak bisa dipulihkan: :label :value sudah dipakai akun lain.', ['user' => $user->name, 'label' => $label, 'value' => $value]));
                }
            }

            $user->forceFill($identity + ['deleted_identity' => null]);
        });
    }

    /** NIS/email/HP akun, termasuk yang disimpan saat akun dihapus. */
    public function identity(string $field): ?string
    {
        return $this->{$field} ?? ($this->deleted_identity[$field] ?? null);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'username', 'phone', 'is_active'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('pengguna');
    }

    // ---- Relasi

    public function profile(): HasOne
    {
        return $this->hasOne(ParticipantProfile::class);
    }

    public function staffUnits(): HasMany
    {
        return $this->hasMany(StaffUnitAssignment::class);
    }

    /**
     * Kelas yang diikuti peserta.
     *
     * @return BelongsToMany<Classroom, $this>
     */
    public function classrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class)->withPivot('joined_at')->withTimestamps();
    }

    /** Kelas yang diajar (pengajar utama maupun anggota tim pengajar). */
    public function teachingClassrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class, 'classroom_teacher')->withTimestamps();
    }

    public function roomAssignments(): HasMany
    {
        return $this->hasMany(DormRoomAssignment::class);
    }

    public function currentRoomAssignment(): HasOne
    {
        return $this->hasOne(DormRoomAssignment::class)->whereNull('check_out_date')->latestOfMany('check_in_date');
    }

    public function dailyAttendances(): HasMany
    {
        return $this->hasMany(DailyAttendance::class);
    }

    public function sessionAttendances(): HasMany
    {
        return $this->hasMany(SessionAttendance::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function sessionScores(): HasMany
    {
        return $this->hasMany(SessionScore::class);
    }

    public function sessionNotes(): HasMany
    {
        return $this->hasMany(SessionNote::class);
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class);
    }

    public function assignmentSubmissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class);
    }

    public function dormAttendances(): HasMany
    {
        return $this->hasMany(DormAttendance::class);
    }

    public function exitPermits(): HasMany
    {
        return $this->hasMany(DormExitPermit::class);
    }

    public function dormRequests(): HasMany
    {
        return $this->hasMany(DormRequest::class);
    }

    public function healthReports(): HasMany
    {
        return $this->hasMany(HealthReport::class);
    }

    public function pointTransactions(): HasMany
    {
        return $this->hasMany(PointTransaction::class);
    }

    public function badges(): BelongsToMany
    {
        return $this->belongsToMany(Badge::class)->withPivot('earned_at')->withTimestamps();
    }

    public function streak(): HasOne
    {
        return $this->hasOne(Streak::class);
    }

    /** Wali peserta (semua hubungan, termasuk yang belum diverifikasi). */
    public function allGuardians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'guardian_participant', 'participant_id', 'guardian_id')
            ->withPivot(['relationship', 'is_primary', 'verified_at', 'verified_by'])->withTimestamps();
    }

    /** Wali peserta yang sudah diverifikasi admin. */
    public function guardians(): BelongsToMany
    {
        return $this->allGuardians()->wherePivotNotNull('verified_at');
    }

    /** Peserta yang diwalikan (hubungan terverifikasi). */
    public function wards(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'guardian_participant', 'guardian_id', 'participant_id')
            ->withPivot(['relationship', 'is_primary', 'verified_at', 'verified_by'])->withTimestamps()
            ->wherePivotNotNull('verified_at');
    }

    public function isGuardianOf(User $participant): bool
    {
        return $this->wards()->whereKey($participant->id)->exists();
    }

    // ---- Role & unit

    public function primaryRole(): ?Role
    {
        $names = $this->getRoleNames();

        foreach (self::ROLE_PRIORITY as $role) {
            if ($names->contains($role->value)) {
                return $role;
            }
        }

        return null;
    }

    public function isRole(Role $role): bool
    {
        return $this->hasRole($role->value);
    }

    /** Bahasa notifikasi & antarmuka pengguna ini (dipakai otomatis oleh notifikasi Laravel). */
    public function preferredLocale(): string
    {
        return Locale::isSupported($this->locale) ? $this->locale : config('app.locale');
    }

    public function isParticipant(): bool
    {
        return $this->hasRole(Role::Participant->value);
    }

    /** Penerima konsumsi: peserta, atau tim pengajar/tim kerja yang ditandai menerima konsumsi. */
    public function receivesMeals(): bool
    {
        return $this->is_active && ($this->receives_meals || $this->isParticipant());
    }

    /** Peserta yang tinggal di asrama (bawaan ya bila profil belum ada). */
    public function livesInDorm(): bool
    {
        return $this->isParticipant() && ($this->profile?->lives_in_dorm ?? true);
    }

    public function isGuardian(): bool
    {
        return $this->hasRole(Role::Guardian->value);
    }

    public function isTeacher(): bool
    {
        return $this->hasRole(Role::Teacher->value);
    }

    public function isLeader(): bool
    {
        return $this->hasRole(Role::Leader->value);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SuperAdmin->value);
    }

    public function hasUnit(StaffUnit $unit): bool
    {
        if (! $this->relationLoaded('staffUnits')) {
            $this->load('staffUnits');
        }

        return $this->staffUnits->contains(fn (StaffUnitAssignment $assignment) => $assignment->unit === $unit);
    }

    /** Kelas aktif peserta (angkatan aktif), dipakai untuk absen & sesi. */
    public function activeClassroom(): ?Classroom
    {
        return $this->classrooms()
            ->whereHas('batch', fn (Builder $query) => $query->where('is_active', true))
            ->with(['batch', 'language', 'location'])
            ->first();
    }

    /** Kelas yang ditampilkan ke peserta: kelas aktif, atau kelas terakhirnya bila angkatannya sudah diarsipkan. */
    public function recentClassroom(): ?Classroom
    {
        return $this->activeClassroom() ?? $this->classrooms()->with(['batch', 'language', 'location'])
            ->orderByDesc(Batch::query()->select('start_date')->whereColumn('batches.id', 'classrooms.batch_id'))->first();
    }

    /** Peserta angkatan lama: pernah punya kelas, tetapi semuanya sudah diarsipkan. */
    public function isAlumnus(): bool
    {
        return $this->isParticipant() && $this->classrooms()->exists() && $this->classrooms()->whereRelation('batch', 'is_active', true)->doesntExist();
    }

    /** Asrama tempat peserta tinggal saat ini. */
    public function currentDormitory(): ?Dormitory
    {
        return $this->currentRoomAssignment?->room?->dormitory;
    }

    // ---- Scope

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Tim kerja aktif pada unit tertentu (mis. pengelola asrama, kesehatan). */
    public function scopeInUnits(Builder $query, StaffUnit ...$units): void
    {
        $query->where('is_active', true)
            ->whereHas('staffUnits', fn (Builder $q) => $q->whereIn('unit', array_map(fn (StaffUnit $u) => $u->value, $units)));
    }

    /**
     * Tanpa peserta angkatan lama (semua kelasnya sudah diarsipkan); yang belum punya kelas tetap ikut.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithoutAlumni(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereDoesntHave('classrooms')
            ->orWhereHas('classrooms.batch', fn (Builder $batch) => $batch->where('is_active', true)));
    }

    public function scopeParticipants(Builder $query): void
    {
        $query->role(Role::Participant->value);
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $query->where(function (Builder $query) use ($term) {
            $query->where('name', 'like', "%{$term}%")
                ->orWhere('username', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")
                // NIS/email akun terhapus (filter Terhapus)
                ->orWhere('deleted_identity', 'like', "%{$term}%");
        });
    }

    // ---- Accessor tampilan

    public function initials(): string
    {
        // Hanya huruf, mis. "Ibu Ully (Katering)" → "IK", bukan "I(".
        $initials = Str::initials(trim((string) preg_replace('/[^\pL\s]+/u', ' ', $this->name)) ?: $this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /** Nama untuk leaderboard: inisial bila peserta memilih menyembunyikan nama. */
    public function displayName(): string
    {
        return $this->leaderboard_anonymous ? $this->initials().'.' : $this->name;
    }

    protected function photoUrl(): Attribute
    {
        return Attribute::get(fn () => $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null);
    }

    /** Semua role pengguna sesuai prioritas, mis. "Pengajar · Tim Kerja". */
    protected function roleLabel(): Attribute
    {
        return Attribute::get(function () {
            $names = $this->getRoleNames();
            $labels = collect(self::ROLE_PRIORITY)->filter(fn (Role $role) => $names->contains($role->value))->map->label();

            return $labels->isEmpty() ? __('Pengguna') : $labels->join(' · ');
        });
    }

    public function needsConsent(): bool
    {
        if (! $this->hasAnyRole([Role::Participant->value, Role::Guardian->value])) {
            return false;
        }

        return $this->consented_at === null || $this->consent_version !== config('wokabulari.consent_version');
    }
}
