<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * chat_ai_calls: one row per question the chat sent to the AI, with
     * the tokens it used and what that cost, so the month's spending can
     * be capped. No question or answer text (that's personal; it isn't
     * kept here).
     */
    public function up(): void
    {
        Schema::create('chat_ai_calls', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('input_tokens');
            $table->unsignedInteger('output_tokens');
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            // Millionths of a dollar: a call costs a fraction of a cent.
            $table->unsignedInteger('cost_microdollars');
            // Whether the AI answered, or said the store should.
            $table->boolean('answered');
            $table->timestampTz('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_ai_calls');
    }
};
