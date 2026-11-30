<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\TeacherRequest;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class TeacherController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Teacher::query()->orderBy('sort_order')->orderBy('nama');
        $search = trim($request->string('q')->toString());

        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $needle = '%'.mb_strtolower($search).'%';
                $builder->whereRaw('LOWER(nama) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(department) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$needle]);
            });
        }

        $teachers = $query->paginate(min(max($request->integer('per_page', 20), 1), 100));

        return ApiResponse::paginated($teachers);
    }

    public function store(TeacherRequest $request): JsonResponse
    {
        $data = $request->validated();
        $createAccount = (bool) ($data['create_account'] ?? false);
        $initialPassword = null;

        $teacher = DB::transaction(function () use (&$initialPassword, $data, $createAccount): Teacher {
            $userId = null;
            $profile = $this->profileData($data);

            if (! empty($profile['is_principal'])) {
                $this->demoteOtherPrincipals();
            }

            if ($createAccount) {
                $username = $this->resolveUsername($data['username'] ?? null, $data['nama']);
                $initialPassword = $data['password'] ?? Str::password(12);
                $user = User::query()->create([
                    'name' => $data['nama'],
                    'username' => $username,
                    'email' => $data['email'] ?? null,
                    'password' => $initialPassword,
                    'role' => 'guru',
                ]);
                $userId = $user->getKey();
            }

            return Teacher::query()->create([
                'user_id' => $userId,
                ...$profile,
            ]);
        });

        return ApiResponse::created([
            'teacher' => $teacher,
            'initial_password' => $initialPassword,
        ], 'Data guru berhasil dibuat.');
    }

    public function update(TeacherRequest $request, Teacher $teacher): JsonResponse
    {
        $data = $request->validated();
        $createAccount = (bool) ($data['create_account'] ?? false);
        $initialPassword = null;

        if ($createAccount && $teacher->user_id) {
            return ApiResponse::error(
                'Guru ini sudah memiliki akun login.',
                [],
                409,
                'ACCOUNT_ALREADY_EXISTS',
            );
        }

        DB::transaction(function () use (&$initialPassword, $data, $createAccount, $teacher): void {
            $profile = $this->profileData($data);

            if (! empty($profile['is_principal'])) {
                $this->demoteOtherPrincipals($teacher);
            }

            if ($createAccount) {
                $username = $this->resolveUsername($data['username'] ?? null, $data['nama']);
                $initialPassword = $data['password'] ?? Str::password(12);

                $user = User::query()->create([
                    'name' => $data['nama'],
                    'username' => $username,
                    'email' => $data['email'] ?? null,
                    'password' => $initialPassword,
                    'role' => 'guru',
                ]);

                $teacher->user_id = $user->getKey();
            }

            $teacher->fill($profile);
            $teacher->save();
        });

        return ApiResponse::success([
            'teacher' => $teacher->fresh(),
            'initial_password' => $initialPassword,
        ], $createAccount
            ? 'Data guru diperbarui dan akun login berhasil dibuat.'
            : 'Data guru berhasil diperbarui.');
    }

    public function assignments(Teacher $teacher): JsonResponse
    {
        return ApiResponse::success($this->assignmentRows($teacher));
    }

    public function syncAssignments(Request $request, Teacher $teacher): JsonResponse
    {
        $data = $request->validate([
            'assignments' => ['present', 'array', 'max:300'],
            'assignments.*.class_id' => ['required', 'uuid', 'exists:classes,id'],
            'assignments.*.subject_id' => ['required', 'uuid', 'exists:subjects,id'],
        ]);

        $pairs = collect($data['assignments'])
            ->map(fn (array $row): array => [
                'class_id' => $row['class_id'],
                'subject_id' => $row['subject_id'],
            ])
            ->unique(fn (array $row): string => $row['class_id'].'|'.$row['subject_id'])
            ->values();

        $mapped = DB::table('class_subjects')
            ->whereIn('class_id', $pairs->pluck('class_id')->unique()->all())
            ->get(['class_id', 'subject_id'])
            ->mapWithKeys(fn ($row): array => [$row->class_id.'|'.$row->subject_id => true]);

        $invalid = $pairs->first(fn (array $row): bool => ! $mapped->has($row['class_id'].'|'.$row['subject_id']));
        if ($invalid) {
            $subject = Subject::query()->find($invalid['subject_id']);
            $class = SchoolClass::query()->find($invalid['class_id']);

            throw ValidationException::withMessages([
                'assignments' => [sprintf(
                    'Mata pelajaran %s tidak terdaftar untuk kelas %s.',
                    $subject?->nama ?? 'tersebut',
                    $class?->nama ?? 'tersebut',
                )],
            ]);
        }

        DB::transaction(function () use ($pairs, $teacher): void {
            $keep = $pairs->map(fn (array $row): string => $row['class_id'].'|'.$row['subject_id'])->all();

            $teacher->teachingAssignments()->get()->each(function (TeachingAssignment $row) use ($keep): void {
                if (! in_array($row->class_id.'|'.$row->subject_id, $keep, true)) {
                    $row->delete();
                }
            });

            $pairs->each(function (array $row) use ($teacher): void {
                $teacher->teachingAssignments()->firstOrCreate([
                    'class_id' => $row['class_id'],
                    'subject_id' => $row['subject_id'],
                ]);
            });
        });

        return ApiResponse::success($this->assignmentRows($teacher), 'Penugasan mengajar berhasil disimpan.');
    }

    public function destroy(Teacher $teacher): Response
    {
        DB::transaction(function () use ($teacher): void {
            if ($teacher->user_id) {
                $teacher->user?->tokens()->delete();
                $teacher->user?->delete();
            }
            $teacher->delete();
        });

        return response()->noContent();
    }

    /** @return array<int, TeachingAssignment> */
    private function assignmentRows(Teacher $teacher): array
    {
        return $teacher->teachingAssignments()
            ->with(['schoolClass', 'subject'])
            ->get()
            ->sortBy(fn (TeachingAssignment $row): string => ($row->schoolClass?->nama ?? '').'|'.($row->subject?->nama ?? ''))
            ->values()
            ->all();
    }

    private function demoteOtherPrincipals(?Teacher $except = null): void
    {
        Teacher::query()
            ->where('is_principal', true)
            ->when($except, fn (Builder $query) => $query->where('id', '!=', $except->getKey()))
            ->update(['is_principal' => false]);
    }

    /** @param array<string,mixed> $data @return array<string,mixed> */
    private function profileData(array $data): array
    {
        $profile = array_intersect_key($data, array_flip(['nama', 'gelar', 'jabatan', 'department', 'email', 'jam_kerja', 'bio', 'sertifikasi', 'foto_url']));

        if (array_key_exists('is_principal', $data)) {
            $profile['is_principal'] = (bool) $data['is_principal'];
        }

        return $profile;
    }

    /**
     * Username yang dikirim admin dipakai apa adanya (huruf kecil, titik
     * dibiarkan); bila kosong, dibuat dari nama guru dan dijamin unik.
     */
    private function resolveUsername(?string $provided, string $nama): string
    {
        $username = Str::lower(trim((string) $provided));

        return $username !== '' ? $username : $this->uniqueUsername($nama);
    }

    private function uniqueUsername(string $base): string
    {
        $base = Str::lower(Str::slug($base, '-')) ?: 'guru';
        $username = $base;
        $counter = 1;

        while (User::query()->where('username', $username)->exists()) {
            $username = $base.'-'.$counter++;
        }

        return $username;
    }
}
