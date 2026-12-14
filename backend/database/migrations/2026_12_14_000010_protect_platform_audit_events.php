<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::connection('pgsql')->unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION siasmk_prevent_audit_mutation()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'platform_audit_events is append-only';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER platform_audit_events_no_update
            BEFORE UPDATE OR DELETE ON platform_audit_events
            FOR EACH ROW EXECUTE FUNCTION siasmk_prevent_audit_mutation();
        SQL);
    }

    public function down(): void
    {
        DB::connection('pgsql')->unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS platform_audit_events_no_update ON platform_audit_events;
            DROP FUNCTION IF EXISTS siasmk_prevent_audit_mutation();
        SQL);
    }
};
