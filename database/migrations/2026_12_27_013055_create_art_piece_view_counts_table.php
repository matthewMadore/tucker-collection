<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each piece's views over the Stats period, for the gallery's "Most
     * viewed" sort. Written by the analytics pipeline when it publishes
     * (bots and double-fires removed), and replaced whole each time, so
     * pieces without views have no row. A contract with the pipeline,
     * like stats_snapshots.
     */
    public function up(): void
    {
        Schema::create('art_piece_view_counts', function (Blueprint $table) {
            $table->foreignId('art_piece_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('views');
            $table->unsignedInteger('visitors');
            $table->timestampTz('published_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('art_piece_view_counts');
    }
};
