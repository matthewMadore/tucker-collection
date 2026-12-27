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
     * scenes: groups of pieces that belong together, like the 5 to 10
     * storyboard drawings of one cartoon scene. The gallery shows a scene's
     * pieces side by side, in scene_position order, wherever the scene lands
     * in the shuffled gallery. Created by the admin from the piece forms.
     */
    public function up(): void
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

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('art_pieces', function (Blueprint $table) {
            $table->dropConstrainedForeignId('scene_id');
            $table->dropColumn('scene_position');
        });

        Schema::dropIfExists('scenes');
    }
};
