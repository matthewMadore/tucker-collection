<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The rest of a piece's description, shown only on its own page, after
     * the short description the gallery card shows. Empty when there's no
     * more to say, like the description.
     */
    public function up(): void
    {
        Schema::table('art_pieces', function (Blueprint $table): void {
            $table->text('extended_description')->default('')->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('art_pieces', function (Blueprint $table): void {
            $table->dropColumn('extended_description');
        });
    }
};
