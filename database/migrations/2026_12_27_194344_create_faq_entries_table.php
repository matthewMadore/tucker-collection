<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * faq_entries: the chat's answer bank. A visitor's question is matched
     * to these first (Postgres full-text search, no AI, no cost); only
     * questions none of them answer go further.
     *
     * search: the question and keywords as stemmed words ("shipping" and
     * "shipped" both become "ship"), kept up to date by Postgres itself.
     */
    public function up(): void
    {
        Schema::create('faq_entries', function (Blueprint $table) {
            $table->id();
            $table->string('question', 200);
            $table->text('answer');
            /*
             * Other words people use for the same question ("canada,
             * overseas, abroad"), so they match too.
             */
            $table->string('keywords', 300)->default('');
            /*
             * Drafts are never shown or matched, so an answer goes out only
             * once an admin has approved it.
             */
            $table->boolean('is_published')->default(false);
            $table->timestampsTz();
        });

        DB::statement("alter table faq_entries add column search tsvector generated always as (to_tsvector('english', question || ' ' || keywords)) stored");
    }

    public function down(): void
    {
        Schema::dropIfExists('faq_entries');
    }
};
