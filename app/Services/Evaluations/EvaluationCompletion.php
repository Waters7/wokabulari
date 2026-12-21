<?php

namespace App\Services\Evaluations;

use App\Models\Classroom;
use App\Models\ProgramEvaluation;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Siapa yang sudah/belum mengisi survei, tanpa membuka anonimitas jawaban.
 *
 * Status dihitung dengan mencocokkan HMAC responden (pengguna + survei) dengan HMAC yang tersimpan.
 * Isi jawaban dan waktu kirim tidak pernah dibaca di sini, sehingga daftar ini tidak bisa dihubungkan ke jawaban tertentu.
 */
class EvaluationCompletion
{
    /**
     * @return Collection<int, array{user: User, role: string, group: string, responded: bool}>
     */
    public function rows(ProgramEvaluation $evaluation): Collection
    {
        $hashes = $evaluation->responses()->pluck('respondent_hash')->flip();
        $groups = $this->groups($evaluation);

        return collect([ProgramEvaluation::ROLE_PARTICIPANT, ProgramEvaluation::ROLE_TEACHER])
            ->flatMap(fn (string $role) => ($evaluation->respondentsQuery($role)?->get() ?? collect())->map(fn (User $user) => [
                'user' => $user,
                'role' => $role,
                'group' => implode(', ', array_unique($groups[$role][$user->id] ?? [])),
                'responded' => $hashes->has($evaluation->respondentHash($user)),
            ]))
            // Pengguna dengan dua peran hanya dihitung sekali (sebagai peserta), sama seperti respondents().
            ->unique(fn (array $row) => $row['user']->id)
            ->sortBy(fn (array $row) => mb_strtolower($row['user']->name))
            ->values();
    }

    /**
     * Nama kelas per pengguna di angkatan survei: [peran => [user_id => [label kelas]]].
     *
     * @return array<string, array<int, list<string>>>
     */
    protected function groups(ProgramEvaluation $evaluation): array
    {
        $groups = [ProgramEvaluation::ROLE_PARTICIPANT => [], ProgramEvaluation::ROLE_TEACHER => []];
        $classrooms = Classroom::query()
            ->whereIn('batch_id', $evaluation->batches()->pluck('batches.id'))
            ->with(['participants:users.id', 'teachers:users.id'])
            ->get();

        foreach ($classrooms as $classroom) {
            foreach ($classroom->participants->modelKeys() as $id) {
                $groups[ProgramEvaluation::ROLE_PARTICIPANT][(int) $id][] = $classroom->label();
            }
            foreach (array_merge($classroom->teachers->modelKeys(), [$classroom->teacher_id]) as $id) {
                if ($id) {
                    $groups[ProgramEvaluation::ROLE_TEACHER][(int) $id][] = $classroom->label();
                }
            }
        }

        return $groups;
    }
}
