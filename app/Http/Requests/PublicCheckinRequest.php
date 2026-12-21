<?php

namespace App\Http\Requests;

use App\Enums\CheckinMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Absen QR tanpa login: semua hadirin mengisi nama, instansi, jabatan, cara hadir (onsite/online), dan No. HP.
 */
class PublicCheckinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::fieldRules();
    }

    /** @return array<string, mixed> */
    public static function fieldRules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'institution' => ['required', 'string', 'min:2', 'max:150'],
            'position' => ['required', 'string', 'min:2', 'max:150'],
            'attendance_mode' => ['required', Rule::enum(CheckinMode::class)],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[+\d][\d\s.\-()]{8,19}$/'],
        ];
    }

    /** @return array<string, string> */
    public static function attributeNames(): array
    {
        return ['name' => __('nama'), 'institution' => __('instansi'), 'position' => __('jabatan'), 'attendance_mode' => __('cara hadir'), 'phone' => __('No. HP')];
    }
}
