<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * series: the shows pieces come from (e.g. "The Simpsons"). Created by
     * the admin when adding or editing a piece; the gallery filter lists the
     * ones with public pieces. slug is the URL form (?series=the-simpsons).
     * A piece's series is optional; deleting a series leaves its pieces
     * without one.
     */
    public function up(): void
    {
        Schema::create('series', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestampsTz();
        });

        Schema::table('art_pieces', function (Blueprint $table) {
            $table->foreignId('series_id')->nullable()->after('description')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('art_pieces', function (Blueprint $table) {
            $table->dropConstrainedForeignId('series_id');
        });

        Schema::dropIfExists('series');
    }
};
