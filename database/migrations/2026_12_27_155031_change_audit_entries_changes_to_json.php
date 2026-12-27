<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * audit_entries.changes was jsonb, which reorders an object's keys
     * (shortest first), so the Activity page listed changes out of order
     * ("text, caption, heading"). json keeps them in the order written.
     * Entries written before this keep jsonb's order.
     */
    public function up(): void
    {
        DB::statement('alter table audit_entries alter column changes type json using changes::json');
    }

    public function down(): void
    {
        DB::statement('alter table audit_entries alter column changes type jsonb using changes::jsonb');
    }
};
