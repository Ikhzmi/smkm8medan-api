<?php

use App\Models\Major;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('kurikulum mapel dibedakan per kelas dan divalidasi di penugasan serta jadwal', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $major = Major::query()->create(['kode' => 'TKJ', 'nama' => 'Teknik Komputer dan Jaringan']);

    $classX = SchoolClass::query()->create([
        'nama' => 'X TKJ 1',
        'tingkat' => 10,
        'tahun_ajaran' => '2026/2027',
        'major_id' => $major->getKey(),
    ]);
    $classXI = SchoolClass::query()->create([
        'nama' => 'XI TKJ 1',
        'tingkat' => 11,
        'tahun_ajaran' => '2026/2027',
        'major_id' => $major->getKey(),
    ]);

    $subjectX = Subject::query()->create([
        'kode' => 'TKJ-X',
        'nama' => 'Mapel Khusus Kelas X',
        'major_id' => $major->getKey(),
    ]);
    $subjectXI = Subject::query()->create([
        'kode' => 'TKJ-XI',
        'nama' => 'Mapel Khusus Kelas XI',
        'major_id' => $major->getKey(),
    ]);
    $subjectX->classes()->attach($classX);
    $subjectXI->classes()->attach($classXI);

    Sanctum::actingAs($admin);

    $created = $this->postJson('/api/v1/admin/subjects', [
        'kode' => 'TKJ-X-BARU',
        'nama' => 'Mapel Baru Kelas X',
        'major_id' => $major->getKey(),
        'class_ids' => [$classX->getKey()],
    ])->assertCreated()->assertJsonCount(1, 'data.classes');

    $createdId = $created->json('data.id');
    expect($created->json('data.classes.0.id'))->toBe($classX->getKey());

    $this->patchJson('/api/v1/admin/subjects/'.$createdId, [
        'class_ids' => [$classX->getKey(), $classXI->getKey()],
    ])->assertOk()->assertJsonCount(2, 'data.classes');

    $classXSubjects = collect($this->getJson('/api/v1/admin/subjects?class_id='.$classX->getKey())
        ->assertOk()
        ->json('data'))
        ->pluck('id');
    expect($classXSubjects)->toContain($subjectX->getKey(), $createdId)
        ->not->toContain($subjectXI->getKey());

    $teacherUser = User::factory()->create(['role' => 'guru']);
    $teacher = Teacher::query()->create([
        'user_id' => $teacherUser->getKey(),
        'nama' => 'Guru Kurikulum',
    ]);

    $this->putJson('/api/v1/admin/teachers/'.$teacher->getKey().'/assignments', [
        'assignments' => [[
            'class_id' => $classX->getKey(),
            'subject_id' => $subjectXI->getKey(),
        ]],
    ])->assertStatus(422)->assertJsonValidationErrors('assignments');

    $this->putJson('/api/v1/admin/teachers/'.$teacher->getKey().'/assignments', [
        'assignments' => [[
            'class_id' => $classX->getKey(),
            'subject_id' => $subjectX->getKey(),
        ]],
    ])->assertOk();

    $this->postJson('/api/v1/admin/schedules', [
        'class_id' => $classX->getKey(),
        'subject_id' => $subjectXI->getKey(),
        'teacher_id' => $teacher->getKey(),
        'hari' => 'senin',
        'jam_mulai' => '07:00',
        'jam_selesai' => '08:30',
    ])->assertStatus(422)->assertJsonValidationErrors('subject_id');

    $this->postJson('/api/v1/admin/schedules', [
        'class_id' => $classX->getKey(),
        'subject_id' => $subjectX->getKey(),
        'teacher_id' => $teacher->getKey(),
        'hari' => 'senin',
        'jam_mulai' => '07:00',
        'jam_selesai' => '08:30',
    ])->assertCreated();

    expect(Schedule::query()->count())->toBe(1);

    $classes = collect($this->getJson('/api/v1/admin/classes')->assertOk()->json('data'));
    expect($classes->firstWhere('id', $classX->getKey())['subjects_count'])->toBe(2);
});

test('mapel baru tanpa class_ids otomatis mengikuti jurusannya', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $major = Major::query()->create(['kode' => 'DKV', 'nama' => 'Desain Komunikasi Visual']);
    $class = SchoolClass::query()->create([
        'nama' => 'X DKV 1',
        'tingkat' => 10,
        'tahun_ajaran' => '2026/2027',
        'major_id' => $major->getKey(),
    ]);

    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/admin/subjects', [
        'kode' => 'DKV-OTOMATIS',
        'nama' => 'Mapel Otomatis',
        'major_id' => $major->getKey(),
    ])->assertCreated()->assertJsonCount(1, 'data.classes')->assertJsonPath('data.classes.0.id', $class->getKey());
});
