<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('test_schedules')) {
            $this->createTable();

            return;
        }

        $hasLegacyColumns = Schema::hasColumn('test_schedules', 'prodi')
            && Schema::hasColumn('test_schedules', 'kelas');

        if (! Schema::hasColumn('test_schedules', 'classroom_id')) {
            if (! $hasLegacyColumns) {
                throw new RuntimeException('Cannot upgrade test_schedules: expected legacy prodi and kelas columns.');
            }

            Schema::table('test_schedules', function (Blueprint $table) {
                $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->cascadeOnDelete();
            });
        }

        if ($hasLegacyColumns) {
            $this->migrateLegacySchedules();

            Schema::table('test_schedules', function (Blueprint $table) {
                $table->dropUnique('test_schedules_test_id_prodi_kelas_unique');
                $table->dropColumn(['prodi', 'kelas']);
            });
        }

        if (DB::table('test_schedules')->whereNull('classroom_id')->exists()) {
            throw new RuntimeException('Cannot upgrade test_schedules: some rows could not be assigned to a classroom.');
        }

        Schema::table('test_schedules', function (Blueprint $table) {
            $table->unsignedBigInteger('classroom_id')->nullable(false)->change();
            $table->unique(['test_id', 'classroom_id']);
            $table->index('classroom_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('test_schedules') || ! Schema::hasColumn('test_schedules', 'classroom_id')) {
            Schema::dropIfExists('test_schedules');

            return;
        }

        Schema::table('test_schedules', function (Blueprint $table) {
            $table->string('prodi')->nullable();
            $table->string('kelas')->nullable();
        });

        $schedules = DB::table('test_schedules')
            ->join('classrooms', 'classrooms.id', '=', 'test_schedules.classroom_id')
            ->select('test_schedules.id', 'classrooms.prodi', 'classrooms.nama_kelas')
            ->get();

        foreach ($schedules as $schedule) {
            DB::table('test_schedules')
                ->where('id', $schedule->id)
                ->update(['prodi' => $schedule->prodi, 'kelas' => $schedule->nama_kelas]);
        }

        Schema::table('test_schedules', function (Blueprint $table) {
            $table->dropUnique('test_schedules_test_id_classroom_id_unique');
            $table->dropIndex('test_schedules_classroom_id_index');
            $table->dropForeign(['classroom_id']);
            $table->dropColumn('classroom_id');
            $table->string('kelas')->nullable(false)->change();
            $table->unique(['test_id', 'prodi', 'kelas']);
        });
    }

    private function createTable(): void
    {
        Schema::create('test_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_id')->constrained('tests')->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $table->date('tanggal');
            $table->time('jam_mulai');
            $table->time('jam_selesai');
            $table->timestamps();

            $table->unique(['test_id', 'classroom_id']);
            $table->index('classroom_id');
        });
    }

    private function migrateLegacySchedules(): void
    {
        $schedules = DB::table('test_schedules as schedules')
            ->join('tests', 'tests.id', '=', 'schedules.test_id')
            ->select(
                'schedules.id',
                'schedules.prodi',
                'schedules.kelas',
                'tests.dosen_id',
                'tests.mata_kuliah',
                'tests.judul'
            )
            ->orderBy('schedules.id')
            ->get();
        $classroomIds = [];

        foreach ($schedules as $schedule) {
            $courseName = $schedule->mata_kuliah ?: $schedule->judul;
            $key = serialize([$schedule->dosen_id, $courseName, $schedule->prodi, $schedule->kelas]);

            if (! isset($classroomIds[$key])) {
                $now = now();
                $classroomId = DB::table('classrooms')->insertGetId([
                    'dosen_id' => $schedule->dosen_id,
                    'nama_matkul' => $courseName,
                    'nama_kelas' => $schedule->kelas,
                    'prodi' => $schedule->prodi,
                    'semester' => null,
                    'kode_kelas' => $this->generateClassCode(),
                    'is_open' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $classroomIds[$key] = $classroomId;

                $students = DB::table('users')
                    ->where('role', 'mahasiswa')
                    ->where('kelas', $schedule->kelas)
                    ->when($schedule->prodi !== null, fn ($query) => $query->where('prodi', $schedule->prodi))
                    ->pluck('id')
                    ->map(fn ($userId) => [
                        'classroom_id' => $classroomId,
                        'user_id' => $userId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])
                    ->all();

                foreach (array_chunk($students, 100) as $studentChunk) {
                    DB::table('classroom_user')->insertOrIgnore($studentChunk);
                }
            }

            DB::table('test_schedules')
                ->where('id', $schedule->id)
                ->update(['classroom_id' => $classroomIds[$key]]);
        }
    }

    private function generateClassCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $maxIndex = strlen($alphabet) - 1;

        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, $maxIndex)];
            }
        } while (DB::table('classrooms')->where('kode_kelas', $code)->exists());

        return $code;
    }
};
