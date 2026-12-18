<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ParticipantPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('participant.manage');
    }

    public function rules(): array
    {
        return self::rulesFor();
    }

    /**
     * Atur kata sandi peserta: kembali ke sandi awal, atau kata sandi baru dari pengelola.
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(): array
    {
        return [
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'exists:users,id'],
            'mode' => ['required', Rule::in(['default', 'custom'])],
            'password' => ['exclude_unless:mode,custom', 'required', 'string', 'max:72', Password::default()],
            'must_change' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messagesFor(): array
    {
        return [
            'user_ids.required' => __('Pilih peserta dulu.'),
            'password.required' => __('Isi kata sandi baru.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributesFor(): array
    {
        return ['password' => __('kata sandi baru')];
    }
}
