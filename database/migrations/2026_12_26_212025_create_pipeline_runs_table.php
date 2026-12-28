<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Requests to run the analytics pipeline, and how each run went. The
     * store inserts requests (hourly, or an admin's "Update analytics
     * now"); the pipeline's worker claims and finishes them. The newest
     * succeeded run is the Stats page's "Last updated".
     */
    public function up(): void
    {
        Schema::create('pipeline_runs', function (Blueprint $table) {
            $table->id();
            $table->string('trigger', 10);
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10)->default('requested');
            $table->timestampTz('requested_at');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->unsignedBigInteger('watermark_from')->nullable();
            $table->unsignedBigInteger('watermark_to')->nullable();
            $table->unsignedInteger('events_read')->nullable();
            $table->unsignedInteger('events_loaded')->nullable();
            $table->string('failed_check', 80)->nullable();
            $table->text('error')->nullable();
            $table->index(['status', 'finished_at']);
        });

        /*
         * At most one run waiting or running, so a double click, or the
         * hourly request during a manual run, can't queue a second one.
         */
        DB::statement("create unique index pipeline_runs_one_active on pipeline_runs ((true)) where status in ('requested', 'running')");
    }

    public function down(): void
    {
        Schema::dropIfExists('pipeline_runs');
    }
};
