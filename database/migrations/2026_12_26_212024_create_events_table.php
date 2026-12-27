<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Visitors' views and clicks, for the analytics pipeline (analytics/).
     * Append-only and anonymous; the columns are a contract with the
     * pipeline, described in analytics/docs/events.md. No foreign keys:
     * events stay as recorded even when a piece or photo is deleted.
     */
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_uuid')->unique();
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->string('event_type', 20);
            $table->timestampTz('occurred_at')->index();
            $table->uuid('visitor_id');
            $table->string('path', 255);
            $table->unsignedBigInteger('art_piece_id')->nullable();
            $table->unsignedBigInteger('image_id')->nullable();
            $table->unsignedSmallInteger('image_position')->nullable();
            $table->string('filter', 80)->nullable();
            $table->string('referrer_host', 255)->nullable();
            $table->string('device_class', 10);
            $table->boolean('is_bot')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
