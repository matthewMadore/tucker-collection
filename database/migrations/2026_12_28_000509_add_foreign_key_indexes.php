<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes on foreign-key columns. PostgreSQL indexes the referenced
     * side (a primary key) but not the column that points to it, so
     * loading a piece's photos or an order's payment scanned the whole
     * child table, and so did deleting a parent (to clear or cascade its
     * links). Small today; it grows with every photo and order.
     *
     * @var array<string, list<list<string>>>
     */
    private const array INDEXES = [
        // Photos are always loaded for a piece, in position order.
        'art_piece_images' => [['art_piece_id', 'position']],
        'art_pieces' => [['series_id']],
        'order_items' => [['order_id'], ['art_piece_id']],
        'payments' => [['order_id']],
        'shipments' => [['order_id']],
        'contact_messages' => [['art_piece_id']],
        'chat_questions' => [['art_piece_id'], ['faq_entry_id']],
        'audit_entries' => [['user_id']],
        'pipeline_runs' => [['requested_by_user_id']],
        'stats_snapshots' => [['pipeline_run_id']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach ($indexes as $columns) {
                    $blueprint->index($columns);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach ($indexes as $columns) {
                    $blueprint->dropIndex($columns);
                }
            });
        }
    }
};
