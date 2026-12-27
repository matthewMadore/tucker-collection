<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remove scenes (the storyboard feature). Grouping pieces into scenes
     * meant entering every drawing of a scene as its own piece, which was
     * too much work for the owner; pieces stand alone again. Pieces keep
     * everything else; only their scene and place in it are dropped.
     */
    public function up(): void
    {
        Schema::table('art_pieces', function (Blueprint $table) {
            $table->dropConstrainedForeignId('scene_id');
            $table->dropColumn('scene_position');
        });

        Schema::dropIfExists('scenes');
    }

    /**
     * Brings back the empty structure (the scene assignments are gone).
     */
    public function down(): void
    {
        Schema::create('scenes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestampsTz();
        });

        Schema::table('art_pieces', function (Blueprint $table) {
            $table->foreignId('scene_id')->nullable()->after('series_id')->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('scene_position')->nullable()->after('scene_id');
        });
    }
};
