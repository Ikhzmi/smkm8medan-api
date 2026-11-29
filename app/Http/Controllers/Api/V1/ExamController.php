<?php

namespace App\Http\Controllers\Api\V1;

use App\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Exam;
use App\Models\ExamUnlock;
use App\Models\Question;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeachingAssignment;
use App\Services\ExamService;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ExamController extends Controller
{
    public function teacherExams(Request $request): JsonResponse
    {
        $teacher = $request->user()->teacher;
        if (! $teacher) {
            return ApiResponse::error('Profil guru belum tersedia.', [], 403, 'GURU_PROFILE_NOT_FOUND');
        }

        return ApiResponse::paginated($teacher->exams()->with(['subject', 'schoolClass', 'code'])->withCount('questions')->latest()->paginate(min(max($request->integer('per_page', 20), 1), 100)));
    }

    public function storeExam(Request $request): JsonResponse
    {
        $teacher = $request->user()->teacher;
        if (! $teacher) {
            return ApiResponse::error('Profil guru belum tersedia.', [], 403, 'GURU_PROFILE_NOT_FOUND');
        }
        $data = $request->validate($this->examRules());

        if ($error = $this->scopeError($teacher, $data['class_id'] ?? null, $data['subject_id'] ?? null)) {
            return $error;
        }

        $data['teacher_id'] = $teacher->getKey();

        return ApiResponse::created(Exam::query()->create($data)->load(['subject', 'schoolClass']), 'Ujian berhasil dibuat.');
    }

    public function updateExam(Request $request, Exam $exam): JsonResponse
    {
        $this->ensureTeacherOwns($request, $exam);
        $teacher = $request->user()->teacher;
        if (! $teacher) {
            return ApiResponse::error('Profil guru belum tersedia.', [], 403, 'GURU_PROFILE_NOT_FOUND');
        }
        $data = $request->validate($this->examRules(false));

        if ($error = $this->scopeError($teacher, $data['class_id'] ?? $exam->class_id, $data['subject_id'] ?? $exam->subject_id)) {
            return $error;
        }

        $exam->update($data);

        return ApiResponse::success($exam->fresh()->load(['subject', 'schoolClass']), 'Ujian berhasil diperbarui.');
    }

    public function destroyExam(Request $request, Exam $exam): Response
    {
        $this->ensureTeacherOwns($request, $exam);
        $exam->delete();

        return response()->noContent();
    }

    public function storeQuestion(Request $request, Exam $exam): JsonResponse
    {
        $this->ensureTeacherOwns($request, $exam);
        $data = $request->validate([
            'tipe' => ['required', 'in:pg,essay'],
            'pertanyaan' => ['required', 'string', 'max:10000'],
            'opsi' => ['nullable', 'array'],
            'kunci_jawaban' => ['nullable', 'string', 'max:1'],
            'bobot' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'gambar_url' => ['nullable', 'url', 'max:2048'],
        ]);

        return ApiResponse::created($exam->questions()->create($data), 'Soal berhasil dibuat.');
    }

    public function updateQuestion(Request $request, Question $question): JsonResponse
    {
        $this->ensureTeacherOwns($request, $question->exam);
        $data = $request->validate([
            'tipe' => ['sometimes', 'in:pg,essay'],
            'pertanyaan' => ['sometimes', 'required', 'string', 'max:10000'],
            'opsi' => ['nullable', 'array'],
            'kunci_jawaban' => ['nullable', 'string', 'max:1'],
            'bobot' => ['sometimes', 'numeric', 'min:0.01', 'max:100'],
            'gambar_url' => ['nullable', 'url', 'max:2048'],
        ]);
        $question->update($data);

        return ApiResponse::success($question->fresh(), 'Soal berhasil diperbarui.');
    }

    public function destroyQuestion(Request $request, Question $question): Response
    {
        $this->ensureTeacherOwns($request, $question->exam);
        $question->delete();

        return response()->noContent();
    }

    public function generateCode(Request $request, Exam $exam, ExamService $service): JsonResponse
    {
        $this->ensureTeacherOwns($request, $exam);
        $data = $request->validate(['length' => ['sometimes', 'integer', 'between:4,10']]);
        $code = $service->generateCode($exam, $data['length'] ?? 6);

        return ApiResponse::success(['code' => $code, 'is_active' => true], 'Kode ujian dibuat.');
    }

    public function teacherAttempts(Request $request, Exam $exam): JsonResponse
    {
        $this->ensureTeacherOwns($request, $exam);

        return ApiResponse::paginated($exam->attempts()->with('student')->latest('dimulai_at')->paginate(min(max($request->integer('per_page', 50), 1), 100)));
    }

    public function recap(Request $request, Exam $exam): JsonResponse
    {
        $this->ensureTeacherOwns($request, $exam);
        $attempts = $exam->attempts();
        $completed = (clone $attempts)->where('status', 'selesai')->whereNotNull('nilai_akhir');

        $statusCounts = (clone $attempts)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->status => (int) $row->aggregate]);
        $completedStats = (clone $completed)
            ->selectRaw('COUNT(*) as aggregate, AVG(nilai_akhir) as average_score')
            ->first();
        $students = (clone $completed)
            ->with('student')
            ->latest('dikumpulkan_at')
            ->get()
            ->map(fn (Attempt $attempt): array => [
                'attempt_id' => $attempt->getKey(),
                'student_id' => $attempt->student_id,
                'student_name' => $attempt->student?->nama,
                'score' => $attempt->nilai_akhir,
                'submitted_at' => $attempt->dikumpulkan_at?->toISOString(),
            ])
            ->values();

        return ApiResponse::success([
            'exam_id' => $exam->getKey(),
            'total_attempts' => (int) $statusCounts->sum(),
            'completed_attempts' => (int) $completedStats->aggregate,
            'average_score' => $completedStats->average_score === null ? null : round((float) $completedStats->average_score, 2),
            'by_status' => $statusCounts,
            'students' => $students,
        ]);
    }

    public function resetAttempt(Request $request, Attempt $attempt): JsonResponse
    {
        $this->ensureTeacherOwns($request, $attempt->exam);
        DB::transaction(fn (): ?bool => $attempt->delete());

        return ApiResponse::success(null, 'Attempt direset.');
    }

    public function terminateManaged(Request $request, Attempt $attempt, ExamService $service): JsonResponse
    {
        $this->ensureTeacherOwns($request, $attempt->exam);
        $data = $request->validate(['alasan' => ['required', 'string', 'max:500']]);

        return $this->result($service->terminate($attempt, $data['alasan']));
    }

    public function events(Request $request): JsonResponse
    {
        $teacher = $request->user()->teacher;
        if (! $teacher) {
            return ApiResponse::error('Profil guru belum tersedia.', [], 403, 'GURU_PROFILE_NOT_FOUND');
        }
        $query = $teacher->examEvents()->latest('created_at');
        if ($request->filled('since')) {
            $query->where('created_at', '>', $request->date('since'));
        }

        return ApiResponse::paginated($query->paginate(min(max($request->integer('per_page', 50), 1), 100)));
    }

    public function studentExams(Request $request): JsonResponse
    {
        $student = $request->user()->student;
        if (! $student) {
            return ApiResponse::error('Profil siswa belum tersedia.', [], 403, 'SISWA_PROFILE_NOT_FOUND');
        }

        $query = Exam::query()
            ->withCount('questions')
            ->where('is_active', true)
            ->whereNotNull('class_id')
            ->with(['subject', 'schoolClass', 'attempts' => fn (Relation $relation): Relation => $relation->where('student_id', $student->getKey())])
            ->latest();

        if ($student->class_id) {
            $query->where('class_id', $student->class_id);
        } else {
            $query->whereRaw('1 = 0');
        }

        return ApiResponse::paginated($query->paginate(min(max($request->integer('per_page', 20), 1), 100)));
    }

    public function hasUnlock(Request $request, Exam $exam): JsonResponse
    {
        $student = $request->user()->student;
        if (! $student) {
            return ApiResponse::error('Profil siswa belum tersedia.', [], 403, 'SISWA_PROFILE_NOT_FOUND');
        }

        if ($error = $this->studentClassError($student, $exam)) {
            return $error;
        }

        return ApiResponse::success(['unlocked' => ExamUnlock::query()->where('exam_id', $exam->getKey())->where('student_id', $student->getKey())->exists()]);
    }

    public function unlock(Request $request, Exam $exam, ExamService $service): JsonResponse
    {
        $student = $request->user()->student;
        if (! $student) {
            return ApiResponse::error('Profil siswa belum tersedia.', [], 403, 'SISWA_PROFILE_NOT_FOUND');
        }
        if ($error = $this->studentClassError($student, $exam)) {
            return $error;
        }

        $data = $request->validate(['code' => ['required', 'string', 'min:4', 'max:10']]);
        if (! $service->unlock($exam, $student, $data['code'])) {
            return ApiResponse::error('Kode ujian salah.', ['code' => ['Kode tidak valid.']], 422, 'INVALID_EXAM_CODE');
        }

        return ApiResponse::success(['unlocked' => true], 'Ujian berhasil dibuka.');
    }

    public function start(Request $request, Exam $exam, ExamService $service): JsonResponse
    {
        $student = $request->user()->student;
        if (! $student) {
            return ApiResponse::error('Profil siswa belum tersedia.', [], 403, 'SISWA_PROFILE_NOT_FOUND');
        }

        if ($error = $this->studentClassError($student, $exam)) {
            return $error;
        }

        return $this->result($service->start($exam, $student));
    }

    public function attempt(Request $request, Attempt $attempt, ExamService $service): JsonResponse
    {
        $this->ensureStudentOwns($request, $attempt);

        return ApiResponse::success($service->payload($attempt));
    }

    public function answer(Request $request, Attempt $attempt, string $question, ExamService $service): JsonResponse
    {
        $this->ensureStudentOwns($request, $attempt);
        $data = $request->validate(['jawaban' => ['nullable', 'string', 'max:1000']]);

        return $this->result($service->answer($attempt, $question, $data['jawaban'] ?? null));
    }

    public function warning(Request $request, Attempt $attempt, ExamService $service): JsonResponse
    {
        $this->ensureStudentOwns($request, $attempt);

        return $this->result($service->warning($attempt));
    }

    public function submit(Request $request, Attempt $attempt, ExamService $service): JsonResponse
    {
        $this->ensureStudentOwns($request, $attempt);

        return $this->result($service->submit($attempt));
    }

    public function terminate(Request $request, Attempt $attempt, ExamService $service): JsonResponse
    {
        $this->ensureStudentOwns($request, $attempt);
        $data = $request->validate(['alasan' => ['required', 'string', 'max:500']]);

        return $this->result($service->terminate($attempt, $data['alasan']));
    }

    /** @param array{status:int,message:string,code?:string,data?:mixed} $result */
    private function result(array $result): JsonResponse
    {
        if ($result['status'] >= 400) {
            return ApiResponse::error($result['message'], [], $result['status'], $result['code'] ?? null);
        }

        return ApiResponse::success($result['data'] ?? null, $result['message'], [], $result['status']);
    }

    private function ensureTeacherOwns(Request $request, Exam $exam): void
    {
        if ($request->user()->role === 'admin') {
            return;
        }

        if (! $request->user()->teacher || $exam->teacher_id !== $request->user()->teacher->getKey()) {
            abort(404);
        }
    }

    private function ensureStudentOwns(Request $request, Attempt $attempt): void
    {
        if (! $request->user()->student || $attempt->student_id !== $request->user()->student->getKey()) {
            abort(404);
        }
    }

    private function scopeError(Teacher $teacher, ?string $classId, ?string $subjectId): ?JsonResponse
    {
        if (! $classId || ! $subjectId) {
            return ApiResponse::error(
                'Pilih kelas dan mata pelajaran yang Anda ampu. Hubungi admin bila penugasan mengajar belum diatur.',
                ['class_id' => ['Kelas wajib dipilih.'], 'subject_id' => ['Mata pelajaran wajib dipilih.']],
                422,
                'TEACHING_SCOPE_REQUIRED',
            );
        }

        $assigned = TeachingAssignment::query()
            ->where('teacher_id', $teacher->getKey())
            ->where('class_id', $classId)
            ->where('subject_id', $subjectId)
            ->exists();

        if (! $assigned) {
            return ApiResponse::error(
                'Anda tidak mengampu kelas dan mata pelajaran ini. Hubungi admin untuk memperbarui penugasan mengajar.',
                [],
                403,
                'TEACHING_SCOPE_DENIED',
            );
        }

        return null;
    }

    private function studentClassError(Student $student, Exam $exam): ?JsonResponse
    {
        if (! $student->class_id || ! $exam->class_id || $exam->class_id !== $student->class_id) {
            return ApiResponse::error(
                'Ujian ini hanya tersedia untuk kelas yang ditentukan guru.',
                [],
                403,
                'EXAM_CLASS_MISMATCH',
            );
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function examRules(bool $required = true): array
    {
        return [
            'subject_id' => ['nullable', 'uuid', 'exists:subjects,id'],
            'class_id' => ['nullable', 'uuid', 'exists:classes,id'],
            'judul' => [$required ? 'required' : 'sometimes', 'string', 'max:200'],
            'deskripsi' => ['nullable', 'string', 'max:10000'],
            'durasi_menit' => [$required ? 'required' : 'sometimes', 'integer', 'between:1,600'],
            'waktu_mulai' => ['nullable', 'date'],
            'waktu_selesai' => ['nullable', 'date', 'after:waktu_mulai'],
            'is_active' => ['sometimes', 'boolean'],
            'is_approved' => ['sometimes', 'boolean'],
            'butuh_kode' => ['sometimes', 'boolean'],
            'admin_override' => ['sometimes', 'boolean'],
            'acak_soal' => ['sometimes', 'boolean'],
        ];
    }
}
