<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['pgsql', 'sqlite'], true)) {
            return;
        }

        DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS users_nomor_induk_unique ON users (nomor_induk) WHERE nomor_induk IS NOT NULL AND nomor_induk <> ''");
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS attempts_active_test_user_unique ON attempts (test_id, user_id) WHERE finished_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS answers_attempt_question_unique ON answers (attempt_id, question_id)');
    }

    public function down(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['pgsql', 'sqlite'], true)) {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS users_nomor_induk_unique');
        DB::statement('DROP INDEX IF EXISTS attempts_active_test_user_unique');
        DB::statement('DROP INDEX IF EXISTS answers_attempt_question_unique');
    }
};
