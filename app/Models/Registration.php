<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\Gender;
use App\Enums\GuardianRelationship;
use App\Enums\LanguageExperience;
use App\Enums\RegistrationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\RegistrationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Pendaftar kelas magang (satu No. HP satu kali per periode).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $phone
 * @property string|null $email
 * @property Gender $gender
 * @property CarbonImmutable $birth_date
 * @property LanguageExperience $language_level
 * @property GuardianRelationship|null $guardian_relationship
 * @property RegistrationStatus $status
 * @property int|null $user_id
 * @property-read RegistrationPeriod $period
 * @property-read Language $language
 * @property-read User|null $user
 * @property-read User|null $reviewer
 */
class Registration extends Model
{
    /** @use HasFactory<RegistrationFactory> */
    use HasFactory, LogsActivity;

    /** Di bawah usia ini data dan persetujuan orang tua/wali wajib. */
    public const ADULT_AGE = 18;

    /** Tanpa huruf dan angka yang mirip (0/O, 1/I/L). */
    private const CODE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    protected $fillable = [
        'registration_period_id', 'language_id', 'code', 'name', 'phone', 'email', 'gender', 'birth_date', 'school_name', 'major',
        'language_level', 'motivation', 'guardian_name', 'guardian_relationship', 'guardian_phone', 'guardian_consented_at',
        'consented_at', 'consent_version', 'locale', 'status', 'review_note', 'reviewed_by', 'reviewed_at', 'user_id',
    ];

    protected $attributes = ['status' => RegistrationStatus::Submitted->value];

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'birth_date' => DateOnly::class,
            'language_level' => LanguageExperience::class,
            'guardian_relationship' => GuardianRelationship::class,
            'guardian_consented_at' => 'datetime',
            'consented_at' => 'datetime',
            'status' => RegistrationStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Data pribadi pendaftar tidak ikut tercatat di log.
        return LogOptions::defaults()->logOnly(['code', 'status', 'user_id'])->logOnlyDirty()->dontLogEmptyChanges()->useLogName('pendaftaran');
    }

    /** @return BelongsTo<RegistrationPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(RegistrationPeriod::class, 'registration_period_id');
    }

    /** @return BelongsTo<Language, $this> */
    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return HasMany<RegistrationDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(RegistrationDocument::class);
    }

    public function isEnrolled(): bool
    {
        return $this->user_id !== null;
    }

    public function age(): int
    {
        return (int) $this->birth_date->diffInYears(today());
    }

    public static function isMinor(?string $birthDate): bool
    {
        return filled($birthDate) && strtotime($birthDate) !== false
            && Carbon::parse($birthDate)->gt(today()->subYears(self::ADULT_AGE));
    }

    /** Kode acak untuk cek status, mis. MG-7K3QX9. */
    public static function newCode(): string
    {
        do {
            $code = 'MG-'.collect(range(1, 6))->map(fn () => self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)])->implode('');
        } while (self::query()->where('code', $code)->exists());

        return $code;
    }

    /** Terima kode yang diketik dengan spasi, huruf kecil, atau tanpa awalan. */
    public static function normalizeCode(string $code): string
    {
        $plain = Str::upper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));

        return 'MG-'.(strlen($plain) === 8 && str_starts_with($plain, 'MG') ? substr($plain, 2) : $plain);
    }
}
