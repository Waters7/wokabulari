<?php

namespace App\Actions\Registrations;

use App\Models\Registration;
use App\Models\RegistrationPeriod;
use App\Services\ImageService;
use App\Support\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Terima formulir pendaftaran kelas magang dari umum (tanpa login).
 */
class SubmitRegistration
{
    /** Satu lab komputer atau Wi-Fi kampus berbagi satu IP, jadi batasnya tidak terlalu ketat. */
    public const MAX_PER_MINUTE = 40;

    public function __construct(protected ImageService $images) {}

    /**
     * @param  array<string, mixed>  $data  data tervalidasi RegistrationRequest
     * @param  array<string, UploadedFile|null>  $files  berkas per kunci dokumen
     */
    public function handle(RegistrationPeriod $period, array $data, array $files = [], ?string $ip = null): Registration
    {
        if (! $period->isOpen()) {
            throw new InvalidArgumentException(__('Pendaftaran sudah ditutup.'));
        }

        $this->throttle($ip);

        $phone = (string) Phone::normalize($data['phone']);
        if ($period->registrations()->where('phone', $phone)->exists()) {
            throw new InvalidArgumentException($this->duplicateMessage());
        }

        $stored = [];

        try {
            return DB::transaction(function () use ($period, $data, $files, $phone, &$stored) {
                $minor = Registration::isMinor($data['birth_date']);
                $registration = $period->registrations()->create([
                    'language_id' => $data['language_id'],
                    'code' => Registration::newCode(),
                    'name' => Str::squish($data['name']),
                    'phone' => $phone,
                    'email' => filled($data['email'] ?? null) ? Str::lower(trim($data['email'])) : null,
                    'gender' => $data['gender'],
                    'birth_date' => $data['birth_date'],
                    'school_name' => Str::squish($data['school_name']),
                    'major' => filled($data['major'] ?? null) ? Str::squish($data['major']) : null,
                    'language_level' => $data['language_level'],
                    'motivation' => filled($data['motivation'] ?? null) ? trim($data['motivation']) : null,
                    'guardian_name' => $minor ? Str::squish($data['guardian_name']) : null,
                    'guardian_relationship' => $minor ? $data['guardian_relationship'] : null,
                    'guardian_phone' => $minor ? Phone::normalize($data['guardian_phone']) : null,
                    'guardian_consented_at' => $minor ? now() : null,
                    'consented_at' => now(),
                    'consent_version' => config('wokabulari.consent_version'),
                    'locale' => app()->getLocale(),
                ]);

                foreach ($period->requestedDocuments() as $document) {
                    if (($file = $files[$document['key']] ?? null) instanceof UploadedFile) {
                        $stored[] = $path = $this->store($file, "registrations/{$period->id}");
                        $registration->documents()->create([
                            'label' => $document['label'],
                            'path' => $path,
                            'mime' => str_ends_with($path, '.pdf') ? 'application/pdf' : 'image/jpeg',
                            'size' => Storage::disk('private')->size($path),
                        ]);
                    }
                }

                return $registration;
            });
        } catch (Throwable $e) {
            Storage::disk('private')->delete($stored);

            // Dua kali tekan bersamaan: pendaftaran pertama yang tersimpan.
            throw $e instanceof UniqueConstraintViolationException ? new InvalidArgumentException($this->duplicateMessage()) : $e;
        }
    }

    /** Foto disimpan ulang sebagai JPEG supaya lokasi dan data kamera di dalamnya terhapus. */
    protected function store(UploadedFile $file, string $directory): string
    {
        if ($file->getMimeType() !== 'application/pdf') {
            return $this->images->storeUpload($file, $directory, 2000, 82);
        }

        return (string) $file->storeAs($directory, Str::uuid().'.pdf', 'private');
    }

    protected function duplicateMessage(): string
    {
        return __('No. HP ini sudah terdaftar di periode ini. Lihat hasilnya di halaman cek status, atau hubungi panitia.');
    }

    protected function throttle(?string $ip): void
    {
        $key = 'registration:'.($ip ?? 'unknown');

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_MINUTE)) {
            throw new InvalidArgumentException(__('Terlalu banyak percobaan. Coba lagi dalam :value detik.', ['value' => RateLimiter::availableIn($key)]));
        }

        RateLimiter::hit($key, 60);
    }
}
