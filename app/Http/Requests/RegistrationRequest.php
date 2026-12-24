<?php

namespace App\Http\Requests;

use App\Enums\Gender;
use App\Enums\GuardianRelationship;
use App\Enums\LanguageExperience;
use App\Models\Registration;
use App\Models\RegistrationPeriod;
use App\Rules\IndonesianMobile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Formulir pendaftaran kelas magang (tanpa login). Syarat usia, bahasa, dan dokumen mengikuti periode.
 */
class RegistrationRequest extends FormRequest
{
    public const DOCUMENT_MIMES = 'pdf,jpg,jpeg,png';

    public const DOCUMENT_MAX_KB = 5120;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $period = RegistrationPeriod::forPublic();
        abort_unless($period !== null && $period->isOpen(), 404);

        return self::rulesFor($period, (string) $this->input('birth_date'));
    }

    /** @return array<string, mixed> */
    public static function rulesFor(RegistrationPeriod $period, ?string $birthDate): array
    {
        $guardian = Registration::isMinor($birthDate) ? 'required' : 'exclude';

        return [
            'language_id' => ['required', Rule::in($period->languages->modelKeys())],
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'phone' => ['required', 'string', 'max:20', new IndonesianMobile],
            'email' => ['nullable', 'email', 'max:150'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'birth_date' => ['required', 'date_format:Y-m-d', 'after:1940-01-01', 'before_or_equal:'.today()->subYears(max(5, (int) $period->min_age))->toDateString()],
            'school_name' => ['required', 'string', 'min:3', 'max:150'],
            'major' => ['nullable', 'string', 'max:100'],
            'language_level' => ['required', Rule::enum(LanguageExperience::class)],
            'motivation' => ['nullable', 'string', 'max:500'],
            'guardian_name' => [$guardian, 'string', 'min:3', 'max:150'],
            'guardian_relationship' => [$guardian, Rule::enum(GuardianRelationship::class)],
            'guardian_phone' => [$guardian, 'string', 'max:20', 'different:phone', new IndonesianMobile],
            'guardian_consent' => [$guardian, 'accepted'],
            'consent' => ['accepted'],
            ...collect($period->requestedDocuments())->mapWithKeys(fn (array $document) => [
                'files.'.$document['key'] => [$document['required'] ? 'required' : 'nullable', 'file', 'mimes:'.self::DOCUMENT_MIMES, 'max:'.self::DOCUMENT_MAX_KB],
            ])->all(),
        ];
    }

    /** @return array<string, string> */
    public static function messagesFor(RegistrationPeriod $period): array
    {
        return [
            'birth_date.before_or_equal' => $period->min_age ? __('Usia minimal :age tahun.', ['age' => $period->min_age]) : __('Tanggal lahir tidak valid.'),
            'birth_date.after' => __('Tanggal lahir tidak valid.'),
            'birth_date.date_format' => __('Tanggal lahir tidak valid.'),
            'guardian_phone.different' => __('Isi No. HP orang tua atau wali, bukan No. HP pendaftar.'),
            'guardian_consent.required' => __('Centang persetujuan orang tua atau wali.'),
            'guardian_consent.accepted' => __('Centang persetujuan orang tua atau wali.'),
            'consent.accepted' => __('Centang persetujuan untuk mengirim formulir.'),
            'files.*.mimes' => __('Berkas harus PDF, JPG, atau PNG.'),
            'files.*.max' => __('Ukuran berkas maksimal :size MB.', ['size' => intdiv(self::DOCUMENT_MAX_KB, 1024)]),
            'files.*.uploaded' => __('Berkas gagal diunggah. Ukuran maksimal :size MB.', ['size' => intdiv(self::DOCUMENT_MAX_KB, 1024)]),
        ];
    }

    /** @return array<string, string> */
    public static function attributesFor(RegistrationPeriod $period): array
    {
        $names = [
            'language_id' => __('kelas bahasa'), 'name' => __('nama lengkap'), 'phone' => __('No. HP'), 'email' => __('email'),
            'gender' => __('jenis kelamin'), 'birth_date' => __('tanggal lahir'), 'school_name' => __('asal sekolah, kampus, atau tempat kerja'),
            'major' => __('jurusan atau bidang'), 'language_level' => __('pengalaman belajar bahasa'), 'motivation' => __('alasan mendaftar'),
            'guardian_name' => __('nama orang tua atau wali'), 'guardian_relationship' => __('hubungan'), 'guardian_phone' => __('No. HP orang tua atau wali'),
            ...collect($period->requestedDocuments())->mapWithKeys(fn (array $document) => ['files.'.$document['key'] => $document['label']])->all(),
        ];

        // Pesan bahasa Indonesia diawali nama isian, jadi hurufnya besar di depan.
        return app()->getLocale() === 'id' ? array_map(Str::ucfirst(...), $names) : $names;
    }
}
