<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Absen QR tanpa login: No. HP wajib; nama & instansi wajib bila nomor tidak terdaftar (tamu).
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
        return self::phoneRules() + self::guestRules();
    }

    /** @return array<string, mixed> */
    public static function phoneRules(): array
    {
        return ['phone' => ['required', 'string', 'max:20', 'regex:/^[+\d][\d\s.\-()]{8,19}$/']];
    }

    /** @return array<string, mixed> */
    public static function guestRules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'institution' => ['required', 'string', 'min:2', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    public static function attributeNames(): array
    {
        return ['phone' => __('No. HP'), 'name' => __('nama'), 'institution' => __('instansi')];
    }
}
