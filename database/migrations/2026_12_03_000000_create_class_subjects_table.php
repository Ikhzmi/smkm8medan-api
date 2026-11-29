<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_subjects', function (Blueprint $table) {
            $table->foreignUuid('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignUuid('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->timestampsTz();
            $table->primary(['class_id', 'subject_id']);
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::dropIfExists('class_subjects');
    }

    /**
     * Pertahankan kurikulum yang sudah berjalan: mapel terhubung ke kelas
     * sesuai jurusannya, lalu semua pasangan kelas-mapel yang sudah dipakai
     * di penugasan/jadwal/materi/tugas/ujian ikut dipertahankan.
     */
    private function backfill(): void
    {
        $now = now();
        $classes = DB::table('classes')->get(['id', 'major_id']);

        foreach (DB::table('subjects')->get(['id', 'major_id']) as $subject) {
            foreach ($classes as $class) {
                if ($subject->major_id === null || $subject->major_id === $class->major_id) {
                    $this->attach($class->id, $subject->id, $now);
                }
            }
        }

        $pairs = collect();
        foreach (['teaching_assignments', 'schedules', 'materials', 'assignments', 'exams'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $pairs = $pairs->merge(
                DB::table($table)
                    ->whereNotNull('class_id')
                    ->whereNotNull('subject_id')
                    ->get(['class_id', 'subject_id']),
            );
        }

        $pairs
            ->unique(fn ($row): string => $row->class_id.'|'.$row->subject_id)
            ->each(fn ($row) => $this->attach($row->class_id, $row->subject_id, $now));
    }

    private function attach(string $classId, string $subjectId, mixed $now): void
    {
        DB::table('class_subjects')->insertOrIgnore([
            'class_id' => $classId,
            'subject_id' => $subjectId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
