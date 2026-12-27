<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * chat_questions: what visitors asked the chat and what they got, so
     * the store can see what people want to know and turn common questions
     * into FAQ answers. Emails and long numbers are masked before saving,
     * no IP address or visitor id is kept, and rows are deleted after 90
     * days (ChatQuestion::prunable).
     */
    public function up(): void
    {
        Schema::create('chat_questions', function (Blueprint $table) {
            $table->id();
            $table->text('question');
            $table->text('answer')->nullable();
            // faq, ai, or store (no answer: offered to send it to the store)
            $table->string('source', 10);
            $table->foreignId('faq_entry_id')->nullable()->constrained()->nullOnDelete();
            // The piece whose page they asked from.
            $table->foreignId('art_piece_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_questions');
    }
};
