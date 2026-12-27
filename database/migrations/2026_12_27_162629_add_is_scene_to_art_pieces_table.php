<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * is_scene: the piece is a set of drawings from one scene (one listing,
     * several drawings as its photos). It shows a "Scene" label, puts
     * "scene" in the piece's URL, and has its own gallery filter. Pieces
     * are not grouped together.
     */
    public function up(): void
    {
        Schema::table('art_pieces', function (Blueprint $table) {
            $table->boolean('is_scene')->default(false)->after('series_id');
        });
    }

    public function down(): void
    {
        Schema::table('art_pieces', function (Blueprint $table) {
            $table->dropColumn('is_scene');
        });
    }
};
