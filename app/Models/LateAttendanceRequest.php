<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\ReviewStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Pengajuan absen terlambat peserta (swafoto + lokasi + alasan), menunggu persetujuan pengajar kelas/admin program.
 * Peringatan (wajah/lokasi tidak cocok) tidak menolak pengajuan, hanya ditampilkan ke peninjau.
 */
class LateAttendanceRequest extends Model
{
    use HasFactory, LogsActivity;

    /** Pengajuan boleh untuk hari absen s.d. sekian hari sebelumnya. */
    public const MAX_DAYS_BACK = 2;

    protected $fillable = [
        'user_id', 'date', 'reason', 'selfie_path', 'latitude', 'longitude', 'accuracy_m', 'distance_m', 'face_distance',
        'warnings', 'status', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected function casts(): array
    {
        return [
            'date' => DateOnly::class,
            'status' => ReviewStatus::class,
            'warnings' => 'array',
            'reviewed_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy_m' => 'float',
            'distance_m' => 'float',
            'face_distance' => 'float',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'reviewed_by', 'review_note'])->logOnlyDirty()->dontLogEmptyChanges()->useLogName('kehadiran');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', ReviewStatus::Pending);
    }

    public function isPending(): bool
    {
        return $this->status === ReviewStatus::Pending;
    }

    public function selfieUrl(): ?string
    {
        return $this->selfie_path ? Storage::disk('private')->temporaryUrl($this->selfie_path, now()->addMinutes(10)) : null;
    }
}
