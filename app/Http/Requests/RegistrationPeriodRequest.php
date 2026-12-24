<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Pengaturan periode pendaftaran kelas magang oleh panitia.
 */
class RegistrationPeriodRequest extends FormRequest
{
    public const MAX_DOCUMENTS = 6;

    public function authorize(): bool
    {
        return $this->user()->can('participant.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::rulesFor();
    }

    /** @return array<string, mixed> */
    public static function rulesFor(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            // Tanggal boleh kosong selama belum diputuskan; bila diisi, keduanya harus ada.
            'opens_at' => ['nullable', 'required_with:closes_at', 'date'],
            'closes_at' => ['nullable', 'required_with:opens_at', 'date', 'after:opens_at'],
            'languages' => ['required', 'array', 'min:1'],
            'languages.*' => ['integer', 'exists:languages,id'],
            'min_age' => ['nullable', 'integer', 'between:10,60'],
            'requirements' => ['nullable', 'string', 'max:2000'],
            'documents' => ['array', 'max:'.self::MAX_DOCUMENTS],
            'documents.*.key' => ['required', 'string', 'alpha_num:ascii', 'max:12', 'distinct'],
            'documents.*.label' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'documents.*.required' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public static function attributesFor(): array
    {
        return [
            'name' => __('nama periode'), 'opens_at' => __('waktu dibuka'), 'closes_at' => __('waktu ditutup'), 'languages' => __('kelas bahasa'),
            'min_age' => __('usia minimal'), 'requirements' => __('syarat'), 'documents' => __('dokumen'), 'documents.*.label' => __('nama dokumen'),
        ];
    }
}
