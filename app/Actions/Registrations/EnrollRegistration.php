<?php

namespace App\Actions\Registrations;

use App\Actions\Classrooms\AssignParticipants;
use App\Actions\Participants\SaveParticipant;
use App\Enums\RegistrationStatus;
use App\Models\Classroom;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Buat akun peserta dari pendaftar yang diterima dan tempatkan di kelas.
 * Peserta lama dengan No. HP yang sama memakai akunnya; profil lamanya tidak ditimpa.
 */
class EnrollRegistration
{
    public function __construct(protected SaveParticipant $participants, protected AssignParticipants $assign) {}

    /** @return array{user: User, created: bool, email_taken: bool} */
    public function handle(Registration $registration, Classroom $classroom, bool $livesInDorm, User $actor): array
    {
        return DB::transaction(function () use ($registration, $classroom, $livesInDorm, $actor) {
            $registration = Registration::query()->lockForUpdate()->findOrFail($registration->id);

            if ($registration->status !== RegistrationStatus::Accepted) {
                throw new InvalidArgumentException(__('Terima dulu pendaftar ini sebelum membuat akunnya.'));
            }

            if ($registration->isEnrolled()) {
                throw new InvalidArgumentException(__('Akun peserta untuk pendaftar ini sudah ada.'));
            }

            if ($classroom->language_id !== $registration->language_id) {
                throw new InvalidArgumentException(__('Kelas ini bukan untuk bahasa yang dipilih pendaftar.'));
            }

            $user = User::query()->where('phone', $registration->phone)->first();
            $created = $user === null;

            if ($user && ! $user->isParticipant()) {
                throw new InvalidArgumentException(__('No. HP ini dipakai akun :name yang bukan peserta. Perbaiki dulu di menu Pengguna & Tim.', ['name' => $user->name]));
            }

            if ($user && ! $user->is_active) {
                throw new InvalidArgumentException(__('No. HP ini dipakai akun peserta :name yang nonaktif. Aktifkan dulu di menu Peserta.', ['name' => $user->name]));
            }

            // Email bersifat opsional: bila sudah dipakai akun lain, akun tetap dibuat tanpa email.
            $emailTaken = $created && $registration->email && User::query()->where('email', $registration->email)->exists();

            $user ??= $this->participants->handle([
                'name' => $registration->name,
                'username' => null,
                'email' => $emailTaken ? null : $registration->email,
                'phone' => $registration->phone,
                'gender' => $registration->gender,
                'birth_date' => $registration->birth_date,
                'school_name' => $registration->school_name,
                'major' => $registration->major,
                'guardian_name' => $registration->guardian_name,
                'guardian_relationship' => $registration->guardian_relationship,
                'guardian_phone' => $registration->guardian_phone,
                'lives_in_dorm' => $livesInDorm,
            ]);

            $this->assign->handle($classroom, [$user->id], $actor);
            $registration->update(['user_id' => $user->id]);

            return ['user' => $user, 'created' => $created, 'email_taken' => $emailTaken];
        });
    }
}
