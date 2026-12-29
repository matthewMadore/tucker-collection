<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The eBay import was removed (pieces are added by hand, with Gina's
     * own photos), so the column it filled goes too. The migration that
     * added it stays, since it has already run.
     */
    public function up(): void
    {
        Schema::table('art_pieces', function (Blueprint $table): void {
            $table->dropUnique(['ebay_item_number']);
            $table->dropColumn('ebay_item_number');
        });
    }

    public function down(): void
    {
        Schema::table('art_pieces', function (Blueprint $table): void {
            $table->string('ebay_item_number', 20)->nullable()->unique()->after('unranked_position');
        });
    }
};
