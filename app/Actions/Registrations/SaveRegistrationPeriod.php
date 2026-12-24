<?php

namespace App\Actions\Registrations;

use App\Models\RegistrationPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Simpan periode pendaftaran beserta bahasa dan daftar dokumennya.
 */
class SaveRegistrationPeriod
{
    /** @param  array<string, mixed>  $data */
    public function handle(array $data, ?RegistrationPeriod $period = null): RegistrationPeriod
    {
        $opens = filled($data['opens_at'] ?? null) ? Carbon::parse($data['opens_at']) : null;
        $closes = filled($data['closes_at'] ?? null) ? Carbon::parse($data['closes_at']) : null;

        // Halaman depan hanya menampilkan satu periode, jadi tanggalnya tidak boleh bertumpuk.
        if ($opens && $closes) {
            $clash = RegistrationPeriod::query()->when($period, fn ($query) => $query->whereKeyNot($period->id))
                ->where('opens_at', '<', $closes)->where('closes_at', '>', $opens)->first();

            if ($clash) {
                throw new InvalidArgumentException(__('Tanggalnya bertumpuk dengan periode :name.', ['name' => $clash->name]));
            }
        }

        return DB::transaction(function () use ($data, $period, $opens, $closes) {
            $period ??= new RegistrationPeriod;
            $period->fill([
                'name' => trim($data['name']),
                'opens_at' => $opens,
                'closes_at' => $closes,
                'min_age' => filled($data['min_age'] ?? null) ? (int) $data['min_age'] : null,
                'requirements' => filled($data['requirements'] ?? null) ? trim($data['requirements']) : null,
                'documents' => array_values(array_map(fn (array $document) => [
                    'key' => $document['key'], 'label' => trim($document['label']), 'required' => (bool) ($document['required'] ?? false),
                ], $data['documents'] ?? [])),
            ])->save();
            $period->languages()->sync($data['languages']);

            return $period;
        });
    }
}
