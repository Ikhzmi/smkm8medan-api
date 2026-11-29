<?php

use App\Models\Assignment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Submission;
use App\Models\Teacher;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('teacher publishes LMS content and student submits one assignment', function () {
    Storage::fake('local');
    Storage::fake('public');
    $teacherUser = User::factory()->create(['role' => 'guru']);
    $teacher = Teacher::query()->create(['user_id' => $teacherUser->getKey(), 'nama' => 'Guru Test']);
    $class = SchoolClass::query()->create(['nama' => 'X Test', 'tingkat' => 10, 'tahun_ajaran' => '2026/2027']);
    $subject = Subject::query()->create(['kode' => 'TST', 'nama' => 'Testing']);
    $studentUser = User::factory()->create(['role' => 'siswa']);
    $student = Student::query()->create(['user_id' => $studentUser->getKey(), 'nisn' => '9000000001', 'nama' => 'Siswa Test', 'class_id' => $class->getKey()]);
    TeachingAssignment::query()->create([
        'teacher_id' => $teacher->getKey(),
        'class_id' => $class->getKey(),
        'subject_id' => $subject->getKey(),
    ]);

    Sanctum::actingAs($teacherUser);
    $materialId = $this->postJson('/api/v1/guru/materials', [
        'judul' => 'Materi Test',
        'tipe' => 'teks',
        'deskripsi' => 'Isi materi',
        'class_id' => $class->getKey(),
        'subject_id' => $subject->getKey(),
        'is_published' => true,
    ])->assertCreated()->json('data.id');

    $assignment = Assignment::query()->create([
        'teacher_id' => $teacher->getKey(),
        'subject_id' => $subject->getKey(),
        'class_id' => $class->getKey(),
        'judul' => 'Tugas Test',
        'is_published' => true,
    ]);

    Sanctum::actingAs($studentUser);
    $this->getJson('/api/v1/siswa/materials')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/siswa/assignments/'.$assignment->getKey())->assertOk()->assertJsonPath('data.judul', 'Tugas Test');
    $this->post('/api/v1/siswa/assignments/'.$assignment->getKey().'/submissions', [
        'file' => UploadedFile::fake()->create('jawaban.pdf', 10, 'application/pdf'),
        'catatan' => 'Keterangan',
    ])->assertCreated();
    $this->postJson('/api/v1/siswa/assignments/'.$assignment->getKey().'/submissions', [
        'file_url' => 'https://example.test/second.pdf',
    ])->assertStatus(409)->assertJsonPath('code', 'ALREADY_SUBMITTED');
    $this->getJson('/api/v1/siswa/grades')->assertOk();

    Sanctum::actingAs($teacherUser);
    $this->post('/api/v1/guru/materials/'.$materialId.'/file', [
        'file' => UploadedFile::fake()->create('materi.pdf', 10, 'application/pdf'),
    ])->assertOk();
});

test('teacher cannot create content outside the assigned class and subject pair', function () {
    $teacherUser = User::factory()->create(['role' => 'guru']);
    $teacher = Teacher::query()->create(['user_id' => $teacherUser->getKey(), 'nama' => 'Guru Scope']);
    $classA = SchoolClass::query()->create(['nama' => 'X A', 'tingkat' => 10, 'tahun_ajaran' => '2026/2027']);
    $classB = SchoolClass::query()->create(['nama' => 'X B', 'tingkat' => 10, 'tahun_ajaran' => '2026/2027']);
    $subjectA = Subject::query()->create(['kode' => 'SCA', 'nama' => 'Scope A']);
    $subjectB = Subject::query()->create(['kode' => 'SCB', 'nama' => 'Scope B']);
    TeachingAssignment::query()->create([
        'teacher_id' => $teacher->getKey(),
        'class_id' => $classA->getKey(),
        'subject_id' => $subjectA->getKey(),
    ]);

    Sanctum::actingAs($teacherUser);

    $this->postJson('/api/v1/guru/materials', [
        'judul' => 'Materi Luar Scope',
        'tipe' => 'teks',
        'class_id' => $classB->getKey(),
        'subject_id' => $subjectA->getKey(),
    ])->assertStatus(403)->assertJsonPath('code', 'TEACHING_SCOPE_DENIED');

    $this->postJson('/api/v1/guru/assignments', [
        'judul' => 'Tugas Luar Scope',
        'class_id' => $classA->getKey(),
        'subject_id' => $subjectB->getKey(),
    ])->assertStatus(403)->assertJsonPath('code', 'TEACHING_SCOPE_DENIED');

    $this->postJson('/api/v1/guru/exams', [
        'judul' => 'Ujian Luar Scope',
        'durasi_menit' => 30,
        'class_id' => $classB->getKey(),
        'subject_id' => $subjectB->getKey(),
    ])->assertStatus(403)->assertJsonPath('code', 'TEACHING_SCOPE_DENIED');

    $this->postJson('/api/v1/guru/exams', [
        'judul' => 'Ujian Kombinasi Salah',
        'durasi_menit' => 30,
        'class_id' => $classA->getKey(),
        'subject_id' => $subjectB->getKey(),
    ])->assertStatus(403)->assertJsonPath('code', 'TEACHING_SCOPE_DENIED');

    $this->postJson('/api/v1/guru/exams', [
        'judul' => 'Ujian Tanpa Kelas',
        'durasi_menit' => 30,
        'subject_id' => $subjectA->getKey(),
    ])->assertStatus(422)->assertJsonPath('code', 'TEACHING_SCOPE_REQUIRED');

    $this->postJson('/api/v1/guru/materials', [
        'judul' => 'Materi Dalam Scope',
        'tipe' => 'teks',
        'class_id' => $classA->getKey(),
        'subject_id' => $subjectA->getKey(),
    ])->assertCreated();

    $this->postJson('/api/v1/guru/exams', [
        'judul' => 'Ujian Dalam Scope',
        'durasi_menit' => 30,
        'class_id' => $classA->getKey(),
        'subject_id' => $subjectA->getKey(),
    ])->assertCreated()
        ->assertJsonPath('data.class_id', $classA->getKey())
        ->assertJsonPath('data.school_class.id', $classA->getKey());
});

test('teacher submission download returns a temporary signed URL', function () {
    Storage::fake('local');
    $teacherUser = User::factory()->create(['role' => 'guru']);
    $teacher = Teacher::query()->create(['user_id' => $teacherUser->getKey(), 'nama' => 'Guru File']);
    $class = SchoolClass::query()->create(['nama' => 'X File', 'tingkat' => 10, 'tahun_ajaran' => '2026/2027']);
    $subject = Subject::query()->create(['kode' => 'FIL', 'nama' => 'File']);
    $studentUser = User::factory()->create(['role' => 'siswa']);
    $student = Student::query()->create(['user_id' => $studentUser->getKey(), 'nisn' => '9000000002', 'nama' => 'Siswa File', 'class_id' => $class->getKey()]);
    $assignment = Assignment::query()->create([
        'teacher_id' => $teacher->getKey(), 'subject_id' => $subject->getKey(), 'class_id' => $class->getKey(),
        'judul' => 'Tugas File', 'is_published' => true,
    ]);
    $path = 'tugas/'.$student->getKey().'/'.$assignment->getKey().'/jawaban.pdf';
    Storage::disk('local')->put($path, 'content');
    $submission = Submission::query()->create([
        'assignment_id' => $assignment->getKey(), 'student_id' => $student->getKey(),
        'file_path' => $path, 'file_name' => 'jawaban.pdf', 'status' => 'dikumpulkan', 'dikumpulkan_at' => now(),
    ]);

    Sanctum::actingAs($teacherUser);
    $download = $this->getJson('/api/v1/guru/submissions/'.$submission->getKey().'/download')
        ->assertOk()
        ->assertJsonPath('data.expires_at', fn ($value): bool => is_string($value))
        ->assertJsonPath('data.url', fn ($value): bool => str_contains($value, 'signature='));
    $this->get($download->json('data.url'))->assertOk();
});
