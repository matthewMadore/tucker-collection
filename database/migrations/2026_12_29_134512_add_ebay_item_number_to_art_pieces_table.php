<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The eBay listing a piece was imported from (app:import-ebay-listings):
     * tells pieces with identical eBay titles apart, links the admin to the
     * listing, and lets the import skip what it already brought over. Null
     * for pieces added on the site.
     */
    public function up(): void
    {
        Schema::table('art_pieces', function (Blueprint $table): void {
            $table->string('ebay_item_number', 20)->nullable()->unique()->after('unranked_position');
        });
    }

    public function down(): void
    {
        Schema::table('art_pieces', function (Blueprint $table): void {
            $table->dropColumn('ebay_item_number');
        });
    }
};
