<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->foreignUuid('class_id')->nullable()->after('subject_id')
                ->constrained('classes')->nullOnDelete();
            $table->index(['class_id', 'is_active']);
        });

        // Ujian lama belum punya kelas. Tentukan dari kelas siswa yang sudah
        // mengerjakan, lalu dari penugasan mengajar, lalu dari jadwal.
        DB::table('exams')->orderBy('id')->get()->each(function ($exam): void {
            $classId = DB::table('attempts')
                ->join('students', 'students.id', '=', 'attempts.student_id')
                ->where('attempts.exam_id', $exam->id)
                ->whereNotNull('students.class_id')
                ->select('students.class_id')
                ->selectRaw('count(*) as total')
                ->groupBy('students.class_id')
                ->orderByDesc('total')
                ->first()?->class_id;

            $classId ??= DB::table('teaching_assignments')
                ->where('teacher_id', $exam->teacher_id)
                ->where('subject_id', $exam->subject_id)
                ->orderBy('class_id')
                ->value('class_id');

            $classId ??= DB::table('schedules')
                ->where('teacher_id', $exam->teacher_id)
                ->where('subject_id', $exam->subject_id)
                ->orderBy('class_id')
                ->value('class_id');

            if ($classId) {
                DB::table('exams')->where('id', $exam->id)->update(['class_id' => $classId]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('class_id');
        });
    }
};
