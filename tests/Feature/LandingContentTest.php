<?php

use App\Models\Major;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\MajorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['filesystems.media_disk' => 'public']);
    Storage::fake('public');
});

test('seeder jurusan landing page berisi empat jurusan dan memakai kode TSM', function () {
    $this->seed(MajorSeeder::class);
    $this->seed(MajorSeeder::class);

    $majors = Major::query()->orderBy('kode')->get();

    expect($majors)->toHaveCount(4)
        ->and($majors->pluck('kode')->all())->toBe(['AKL', 'DKV', 'TKJ', 'TSM'])
        ->and($majors->firstWhere('kode', 'TSM')->nama)->toBe('Teknik Sepeda Motor')
        ->and(Major::query()->where('kode', 'TBSM')->exists())->toBeFalse();
});

test('seeder mengganti kode TBSM lama menjadi TSM tanpa membuat duplikat', function () {
    $legacy = Major::query()->create([
        'kode' => 'TBSM',
        'nama' => 'Teknik Sepeda Motor',
        'is_active' => true,
    ]);

    $this->seed(MajorSeeder::class);

    expect($legacy->fresh()->kode)->toBe('TSM')
        ->and(Major::query()->where('kode', 'TBSM')->exists())->toBeFalse()
        ->and(Major::query()->count())->toBe(4);
});

test('public majors membaca tabel majors yang dipakai landing page', function () {
    $this->seed(MajorSeeder::class);

    $this->getJson('/api/v1/public/majors?per_page=20')
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('data.0.kode', 'TKJ')
        ->assertJsonPath('data.1.kode', 'DKV')
        ->assertJsonPath('data.2.kode', 'AKL')
        ->assertJsonPath('data.3.kode', 'TSM');
});

test('public site mengambil kepala sekolah dari relasi teachers', function () {
    $principal = Teacher::factory()->create([
        'nama' => 'Sulastri, S.Pd.I',
        'jabatan' => 'Kepala Sekolah',
        'is_principal' => true,
        'foto_url' => 'https://example.test/kepsek.jpg',
    ]);

    Teacher::factory()->create(['nama' => 'Guru Lain', 'is_principal' => false]);

    $this->getJson('/api/v1/public/site')
        ->assertOk()
        ->assertJsonPath('data.principal.id', $principal->getKey())
        ->assertJsonPath('data.principal.nama', 'Sulastri, S.Pd.I')
        ->assertJsonPath('data.principal.is_principal', true)
        ->assertJsonPath('data.principal.foto_url', 'https://example.test/kepsek.jpg');

    $this->getJson('/api/v1/public/teachers?principal=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $principal->getKey())
        ->assertJsonPath('data.0.is_principal', true);
});

test('menetapkan kepala sekolah baru menonaktifkan penanda kepala sekolah lama', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $old = Teacher::factory()->create([
        'nama' => 'Kepala Sekolah Lama',
        'is_principal' => true,
    ]);
    $new = Teacher::factory()->create([
        'nama' => 'Kepala Sekolah Baru',
        'is_principal' => false,
    ]);

    Sanctum::actingAs($admin);

    $this->patchJson('/api/v1/admin/teachers/'.$new->getKey(), [
        'nama' => 'Kepala Sekolah Baru',
        'jabatan' => 'Kepala Sekolah',
        'is_principal' => true,
    ])->assertOk()->assertJsonPath('data.teacher.is_principal', true);

    expect($old->fresh()->is_principal)->toBeFalse()
        ->and($new->fresh()->is_principal)->toBeTrue();
});
