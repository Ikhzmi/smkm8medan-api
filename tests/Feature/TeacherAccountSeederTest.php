<?php

use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\TeacherAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('seeder akun guru membuat akun kepsek dan guru tanpa akun', function () {
    $principal = Teacher::query()->create([
        'nama' => 'Sulastri, S.Pd.I',
        'jabatan' => 'Kepala Sekolah',
        'is_principal' => true,
        'is_active' => true,
    ]);
    $teacher = Teacher::query()->create([
        'nama' => 'Luliadi, M.Pd',
        'jabatan' => 'Wakil Kepala Sekolah',
        'is_active' => true,
    ]);
    $existingUser = User::factory()->create(['role' => 'guru']);
    $existingTeacher = Teacher::query()->create([
        'user_id' => $existingUser->getKey(),
        'nama' => 'Guru Sudah Berakun',
        'is_active' => true,
    ]);

    $this->seed(TeacherAccountSeeder::class);
    $this->seed(TeacherAccountSeeder::class);

    $principalUser = User::query()->where('username', 'kepsek')->first();
    expect($principalUser)->not->toBeNull()
        ->and($principalUser->role)->toBe('guru')
        ->and($principalUser->name)->toBe('Sulastri, S.Pd.I')
        ->and(Hash::check('password', $principalUser->password))->toBeTrue()
        ->and($principal->fresh()->user_id)->toBe($principalUser->getKey());

    $teacherUser = User::query()->where('username', 'luliadi')->first();
    expect($teacherUser)->not->toBeNull()
        ->and($teacher->fresh()->user_id)->toBe($teacherUser->getKey());

    expect($existingTeacher->fresh()->user_id)->toBe($existingUser->getKey());
    expect(User::query()->where('role', 'guru')->count())->toBe(3);
});
