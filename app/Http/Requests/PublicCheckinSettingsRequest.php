<?php

namespace App\Http\Requests;

use App\Models\SessionCheckin;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Jam buka/tutup absen QR tanpa login pada sebuah sesi.
 */
class PublicCheckinSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', [SessionCheckin::class, $this->route('session')]) ?? false;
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
            'opens_at' => ['required', 'date'],
            'closes_at' => ['required', 'date', 'after:opens_at'],
        ];
    }
}
