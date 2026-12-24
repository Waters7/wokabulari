<?php

namespace App\Models;

use App\Enums\RegistrationPhase;
use Database\Factories\RegistrationPeriodFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Periode pendaftaran kelas magang. Tanggal kosong berarti belum diumumkan.
 *
 * @property int $id
 * @property string $name
 * @property Carbon|null $opens_at
 * @property Carbon|null $closes_at
 * @property int|null $min_age
 * @property string|null $requirements
 * @property list<array{key: string, label: string, required: bool}>|null $documents
 */
class RegistrationPeriod extends Model
{
    /** @use HasFactory<RegistrationPeriodFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = ['name', 'opens_at', 'closes_at', 'min_age', 'requirements', 'documents'];

    protected function casts(): array
    {
        return [
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'min_age' => 'integer',
            'documents' => 'array',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges()->useLogName('pendaftaran');
    }

    /** @return BelongsToMany<Language, $this> */
    public function languages(): BelongsToMany
    {
        return $this->belongsToMany(Language::class)->orderBy('name');
    }

    /** @return HasMany<Registration, $this> */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function phase(): RegistrationPhase
    {
        return match (true) {
            $this->opens_at === null || $this->closes_at === null => RegistrationPhase::Draft,
            $this->closes_at->isPast() => RegistrationPhase::Closed,
            $this->opens_at->isFuture() => RegistrationPhase::Upcoming,
            default => RegistrationPhase::Open,
        };
    }

    public function isOpen(): bool
    {
        return $this->phase() === RegistrationPhase::Open;
    }

    /** Periode yang tampil untuk umum: yang sedang dibuka, lalu yang akan dibuka, lalu yang terakhir ditutup. */
    public static function forPublic(): ?self
    {
        $dated = fn () => self::query()->whereNotNull('opens_at')->whereNotNull('closes_at')->with('languages');

        return $dated()->where('opens_at', '<=', now())->where('closes_at', '>', now())->orderBy('opens_at')->first()
            ?? $dated()->where('opens_at', '>', now())->orderBy('opens_at')->first()
            ?? $dated()->orderByDesc('closes_at')->first();
    }

    /** @return list<string> syarat, satu baris satu butir */
    public function requirementList(): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/\R/', (string) $this->requirements) ?: [])));
    }

    /** @return list<array{key: string, label: string, required: bool}> */
    public function requestedDocuments(): array
    {
        return $this->documents ?? [];
    }
}
