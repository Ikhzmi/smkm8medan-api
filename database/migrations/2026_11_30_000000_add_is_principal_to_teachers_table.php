<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table): void {
            $table->boolean('is_principal')->default(false)->after('jabatan');
        });

        // Satu sekolah hanya boleh punya satu kepala sekolah aktif.
        // PostgreSQL dan SQLite mendukung partial unique index.
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('CREATE UNIQUE INDEX teachers_one_principal_idx ON teachers (is_principal) WHERE is_principal = true');
        }

        // Backfill kepala sekolah lama agar relasi langsung aktif setelah migrate.
        $principalId = DB::table('teachers')
            ->where('jabatan', 'Kepala Sekolah')
            ->orderBy('sort_order')
            ->orderBy('nama')
            ->value('id');

        if ($principalId) {
            DB::table('teachers')
                ->where('id', $principalId)
                ->update(['is_principal' => true]);
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS teachers_one_principal_idx');
        }

        Schema::table('teachers', function (Blueprint $table): void {
            $table->dropColumn('is_principal');
        });
    }
};
