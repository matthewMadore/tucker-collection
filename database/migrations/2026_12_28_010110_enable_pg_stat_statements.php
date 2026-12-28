<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * PostgreSQL's per-query statistics: how often each query runs and how
     * long it takes, in the pg_stat_statements view. The server loads the
     * module at startup (shared_preload_libraries in compose.yaml and
     * compose.prod.yaml); this makes the view. See docs/project/schema.md.
     */
    public function up(): void
    {
        DB::statement('create extension if not exists pg_stat_statements');
    }

    public function down(): void
    {
        DB::statement('drop extension if exists pg_stat_statements');
    }
};
