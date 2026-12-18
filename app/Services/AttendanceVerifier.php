<?php

namespace App\Services;

use App\Models\Classroom;
use App\Models\User;
use InvalidArgumentException;
use Throwable;

/**
 * Pemeriksaan lokasi (geofence) dan wajah untuk absen harian, di server.
 * Mengembalikan semua masalah yang ditemukan, urut lokasi lalu wajah: absen biasa memakai masalah pertama
 * sebagai alasan penolakan, pengajuan absen terlambat menyimpannya sebagai peringatan bagi peninjau.
 */
class AttendanceVerifier
{
    public function __construct(protected FaceMatcher $faces) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{problems: list<string>, latitude: ?float, longitude: ?float, accuracy: ?float, distance: ?float, face_distance: ?float}
     */
    public function check(User $user, Classroom $classroom, array $payload): array
    {
        $profile = $user->profile;
        $latitude = isset($payload['latitude']) ? (float) $payload['latitude'] : null;
        $longitude = isset($payload['longitude']) ? (float) $payload['longitude'] : null;
        $accuracy = isset($payload['accuracy']) ? (float) $payload['accuracy'] : null;

        $problems = [];
        $distance = null;
        $faceDistance = null;

        // 1. Lokasi
        if (config('wokabulari.geofence_enabled')) {
            $location = $classroom->location;

            if (! $location) {
                throw new InvalidArgumentException(__('Lokasi kelas belum diatur. Hubungi admin program.'));
            }

            if ($latitude === null || $longitude === null) {
                $problems[] = 'Lokasi GPS tidak terkirim.';
            } elseif ($accuracy === null || $accuracy > (float) setting('attendance.max_gps_accuracy_m')) {
                $problems[] = 'Akurasi GPS terlalu rendah ('.angka($accuracy).' m). Coba di tempat terbuka.';
            } else {
                $distance = round($location->distanceTo($latitude, $longitude), 2);
                if ($distance > $location->radius_m) {
                    $problems[] = 'Di luar radius lokasi kelas ('.angka($distance).' m dari '.$location->name.').';
                }
            }
        } elseif ($latitude !== null && $longitude !== null && $classroom->location) {
            $distance = round($classroom->location->distanceTo($latitude, $longitude), 2);
        }

        // 2. Wajah
        if ($this->faces->enabled()) {
            try {
                $match = $this->faces->match($profile, $payload['descriptor'] ?? []);
                $faceDistance = $match['distance'];
                if (! $match['matched']) {
                    $problems[] = 'Wajah tidak cocok dengan referensi. Coba lagi dengan pencahayaan yang baik.';
                }
            } catch (Throwable) {
                $problems[] = 'Data wajah tidak terbaca. Ulangi pengambilan wajah.';
            }
        } elseif (! empty($payload['descriptor']) && $profile?->hasFaceReference()) {
            try {
                $faceDistance = $this->faces->match($profile, $payload['descriptor'])['distance'];
            } catch (Throwable) {
                $faceDistance = null;
            }
        }

        return [
            'problems' => $problems,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => $accuracy,
            'distance' => $distance,
            'face_distance' => $faceDistance,
        ];
    }
}
