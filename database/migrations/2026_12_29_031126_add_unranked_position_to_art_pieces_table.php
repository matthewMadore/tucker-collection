<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The order of the unranked pieces (after the ranked ones), lowest
     * first, which the admin sets by dragging on the dashboard. Filled with
     * today's order, newest first, so nothing moves on deploy. A ranked
     * piece keeps its number but it isn't used until it's unranked again.
     */
    public function up(): void
    {
        Schema::table('art_pieces', function (Blueprint $table): void {
            $table->integer('unranked_position')->nullable()->after('gallery_position');
        });

        DB::statement('
            update art_pieces set unranked_position = ordered.place
            from (select id, row_number() over (order by id desc) as place from art_pieces) as ordered
            where art_pieces.id = ordered.id
        ');
    }

    public function down(): void
    {
        Schema::table('art_pieces', function (Blueprint $table): void {
            $table->dropColumn('unranked_position');
        });
    }
};
