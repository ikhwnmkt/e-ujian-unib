<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LegacyScheduleMigrationTest extends TestCase
{
    private string $originalDefaultConnection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDefaultConnection = config('database.default');
        config([
            'database.connections.legacy_migration_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'database.default' => 'legacy_migration_test',
        ]);
        DB::purge('legacy_migration_test');
    }

    protected function tearDown(): void
    {
        DB::disconnect('legacy_migration_test');
        DB::purge('legacy_migration_test');
        config(['database.default' => $this->originalDefaultConnection]);
        DB::setDefaultConnection($this->originalDefaultConnection);

        parent::tearDown();
    }

    public function test_legacy_schedules_are_upgraded_into_classrooms_without_losing_access(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('role');
            $table->string('prodi')->nullable();
            $table->string('kelas')->nullable();
        });
        Schema::create('tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dosen_id')->constrained('users');
            $table->string('judul');
            $table->string('mata_kuliah')->nullable();
        });
        Schema::create('test_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_id')->constrained('tests');
            $table->string('prodi')->nullable();
            $table->string('kelas');
            $table->date('tanggal');
            $table->time('jam_mulai');
            $table->time('jam_selesai');
            $table->timestamps();
            $table->unique(['test_id', 'prodi', 'kelas']);
        });

        DB::table('users')->insert([
            ['id' => 1, 'role' => 'dosen', 'prodi' => 'Informatika', 'kelas' => null],
            ['id' => 2, 'role' => 'mahasiswa', 'prodi' => 'Informatika', 'kelas' => 'A'],
            ['id' => 3, 'role' => 'mahasiswa', 'prodi' => 'Informatika', 'kelas' => 'B'],
        ]);
        DB::table('tests')->insert([
            ['id' => 1, 'dosen_id' => 1, 'judul' => 'Tes Algoritma', 'mata_kuliah' => 'Algoritma'],
        ]);
        DB::table('test_schedules')->insert([
            ['id' => 1, 'test_id' => 1, 'prodi' => 'Informatika', 'kelas' => 'A', 'tanggal' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '09:00:00'],
            ['id' => 2, 'test_id' => 1, 'prodi' => 'Informatika', 'kelas' => 'B', 'tanggal' => '2026-12-01', 'jam_mulai' => '08:00:00', 'jam_selesai' => '09:00:00'],
        ]);

        $classroomMigration = require database_path('migrations/2026_10_30_000005_create_classrooms_table.php');
        $classroomMigration->up();
        $enrollmentMigration = require database_path('migrations/2026_10_30_000006_create_classroom_user_table.php');
        $enrollmentMigration->up();
        $scheduleMigration = require database_path('migrations/2026_10_30_000007_create_test_schedules_table.php');
        $scheduleMigration->up();

        $this->assertFalse(Schema::hasColumn('test_schedules', 'prodi'));
        $this->assertFalse(Schema::hasColumn('test_schedules', 'kelas'));
        $this->assertSame(2, DB::table('classrooms')->count());
        $this->assertSame(2, DB::table('test_schedules')->whereNotNull('classroom_id')->count());
        $this->assertSame(2, DB::table('classroom_user')->count());
        $this->assertSame(2, DB::table('test_schedules')->distinct('classroom_id')->count('classroom_id'));

        $scheduleMigration->down();

        $this->assertTrue(Schema::hasColumn('test_schedules', 'prodi'));
        $this->assertTrue(Schema::hasColumn('test_schedules', 'kelas'));
        $this->assertSame(2, DB::table('test_schedules')->count());
        $this->assertSame('Informatika', DB::table('test_schedules')->where('id', 1)->value('prodi'));
        $this->assertSame('A', DB::table('test_schedules')->where('id', 1)->value('kelas'));
    }
}
