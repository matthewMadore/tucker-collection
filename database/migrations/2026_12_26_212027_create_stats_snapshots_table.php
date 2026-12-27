<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the Stats page shows: one JSON snapshot of the analytics marts
     * per successful pipeline run, published only after its data-quality
     * checks pass. The page reads the newest. The payload's shape is a
     * contract with the pipeline (analytics/docs/data-model.md).
     */
    public function up(): void
    {
        Schema::create('stats_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pipeline_run_id')->constrained()->cascadeOnDelete();
            $table->jsonb('payload');
            $table->timestampTz('published_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stats_snapshots');
    }
};
