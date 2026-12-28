<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The admin's ranking of pieces in the gallery: 1 shows first. Unranked
 * pieces (null) come after every ranked one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('art_pieces', function (Blueprint $table) {
            $table->integer('gallery_position')->nullable()->after('series_id');
        });

        DB::statement('alter table art_pieces add constraint art_pieces_gallery_position_check check (gallery_position > 0)');
        /*
         * Deferred to the end of the transaction: moving a piece shifts the
         * others one at a time, and two can briefly share a number.
         */
        DB::statement('alter table art_pieces add constraint art_pieces_gallery_position_unique unique (gallery_position) deferrable initially deferred');
    }

    public function down(): void
    {
        Schema::table('art_pieces', function (Blueprint $table) {
            $table->dropColumn('gallery_position');
        });
    }
};
