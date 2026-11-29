<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teaching_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignUuid('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignUuid('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->timestampsTz();
            $table->unique(['teacher_id', 'class_id', 'subject_id']);
            $table->index(['class_id', 'subject_id']);
        });

        // Penugasan awal diturunkan dari jadwal yang sudah ada agar guru lama
        // tidak kehilangan akses kelas/mapel yang selama ini diampu.
        $now = now();
        DB::table('schedules')
            ->whereNotNull('teacher_id')
            ->select('teacher_id', 'class_id', 'subject_id')
            ->distinct()
            ->orderBy('teacher_id')
            ->get()
            ->each(function ($row) use ($now): void {
                DB::table('teaching_assignments')->insertOrIgnore([
                    'id' => (string) Str::uuid(),
                    'teacher_id' => $row->teacher_id,
                    'class_id' => $row->class_id,
                    'subject_id' => $row->subject_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('teaching_assignments');
    }
};
