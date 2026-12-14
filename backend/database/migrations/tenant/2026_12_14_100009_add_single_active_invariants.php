<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::connection('tenant')->unprepared(<<<'SQL'
            CREATE UNIQUE INDEX academic_years_single_current
                ON academic_years (is_current) WHERE is_current = TRUE;
            CREATE UNIQUE INDEX curriculum_versions_single_active
                ON curriculum_versions (status) WHERE status = 'active';
            CREATE UNIQUE INDEX staff_class_assignments_single_homeroom
                ON staff_class_assignments (academic_year_id, academic_class_id)
                WHERE assignment_type = 'homeroom' AND status = 'active';
        SQL);
    }

    public function down(): void
    {
        DB::connection('tenant')->unprepared(<<<'SQL'
            DROP INDEX IF EXISTS academic_years_single_current;
            DROP INDEX IF EXISTS curriculum_versions_single_active;
            DROP INDEX IF EXISTS staff_class_assignments_single_homeroom;
        SQL);
    }
};
