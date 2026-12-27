<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * characters: who appears in a piece (e.g. "Sideshow Bob"). A piece can
     * show several and a character appears in many pieces, so they're linked
     * through art_piece_character. Created by the admin from the add and
     * edit forms, like a series; slug is the URL form (?character=...).
     * Deleting a piece or a character removes only their links.
     */
    public function up(): void
    {
        Schema::create('characters', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestampsTz();
        });

        Schema::create('art_piece_character', function (Blueprint $table) {
            $table->foreignId('art_piece_id')->constrained()->cascadeOnDelete();
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->primary(['art_piece_id', 'character_id']);
            // The filter looks pieces up by character.
            $table->index('character_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('art_piece_character');
        Schema::dropIfExists('characters');
    }
};
