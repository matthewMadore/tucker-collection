<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * site_pages: page text the admins edit from their phones (today just
     * the About page), so changing it needs no deploy. The About page's
     * current text is the starting point.
     */
    public function up(): void
    {
        Schema::create('site_pages', function (Blueprint $table) {
            $table->string('key', 40)->primary();
            $table->string('heading');
            // Paragraphs separated by a blank line.
            $table->text('body');
            $table->string('caption')->default('');
            $table->timestampsTz();
        });

        DB::table('site_pages')->insert([
            'key' => 'about',
            'heading' => 'About The Tucker Collection',
            'body' => implode("\n\n", [
                'The Tucker Collection is a small, personal collection of original animation production art: storyboards and drawings from shows like SpongeBob SquarePants and The Simpsons.',
                "These aren't prints. Each piece is a one-of-a-kind drawing made while the show was being produced, so once a piece is sold, it's gone.",
                'Every piece is photographed here as it really is, often with a ruler for scale, and with several photos when there\'s more to see.',
            ]),
            'caption' => 'A corner of the collection.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('site_pages');
    }
};
