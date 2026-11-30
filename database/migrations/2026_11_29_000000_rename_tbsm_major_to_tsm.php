<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $legacy = DB::table('majors')->where('kode', 'TBSM')->first();

        if (! $legacy) {
            return;
        }

        // Bila TSM sudah dibuat manual, cukup nonaktifkan baris lama agar
        // landing page tetap menampilkan empat jurusan tanpa duplikat.
        if (DB::table('majors')->where('kode', 'TSM')->exists()) {
            DB::table('majors')->where('id', $legacy->id)->update([
                'is_active' => false,
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('majors')->where('id', $legacy->id)->update([
            'kode' => 'TSM',
            'nama' => 'Teknik Sepeda Motor',
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $tsm = DB::table('majors')->where('kode', 'TSM')->first();

        if (! $tsm || DB::table('majors')->where('kode', 'TBSM')->exists()) {
            return;
        }

        DB::table('majors')->where('id', $tsm->id)->update([
            'kode' => 'TBSM',
            'updated_at' => now(),
        ]);
    }
};
