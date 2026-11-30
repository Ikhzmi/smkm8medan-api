<?php

namespace Database\Seeders;

use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Membuat akun login untuk tenaga pendidik yang sudah ada di tabel teachers.
 *
 * Username dibuat dari nama guru; kepala sekolah memakai username "kepsek".
 * Kata sandi awal seragam agar mudah didistribusikan, lalu wajib diganti.
 */
class TeacherAccountSeeder extends Seeder
{
    public function run(): void
    {
        $created = 0;

        Teacher::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('nama')
            ->get()
            ->each(function (Teacher $teacher) use (&$created): void {
                if ($teacher->user_id && User::query()->whereKey($teacher->user_id)->exists()) {
                    return;
                }

                $base = $teacher->is_principal || $teacher->jabatan === 'Kepala Sekolah'
                    ? 'kepsek'
                    : Str::slug(Str::before($teacher->nama, ','), '-');
                $username = $this->uniqueUsername($base !== '' ? $base : 'guru');

                $email = $teacher->email ?: null;
                if ($email && User::query()->where('email', $email)->exists()) {
                    $email = null;
                }

                $user = User::query()->create([
                    'name' => $teacher->nama,
                    'username' => $username,
                    'email' => $email,
                    'password' => 'password',
                    'role' => 'guru',
                    'is_active' => true,
                ]);

                $teacher->forceFill(['user_id' => $user->getKey()])->save();
                $created++;

                $this->command?->line("  {$username} - {$teacher->nama}");
            });

        $this->command?->info("  {$created} akun guru dibuat (kata sandi awal: password).");
    }

    private function uniqueUsername(string $base): string
    {
        $base = Str::limit($base, 90, '');
        $username = $base;
        $counter = 1;

        while (User::query()->where('username', $username)->exists()) {
            $username = $base.'-'.$counter++;
        }

        return $username;
    }
}
