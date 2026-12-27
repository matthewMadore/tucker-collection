<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The questions buyers of animation art usually ask, as unpublished
     * drafts with no answers: the facts (shipping price, returns, where
     * the art came from) are the store's to write, so nothing is matched
     * until an admin writes the answer and publishes it.
     */
    public function up(): void
    {
        $drafts = [
            ['How much is shipping?', 'cost price fee postage mail send deliver delivery'],
            ['Do you ship internationally?', 'send canada mexico uk europe overseas abroad worldwide country countries international'],
            ['How long does shipping take?', 'long days weeks arrive when fast quick time'],
            ['How is the art packed?', 'pack packed packaging protect protected safe damage box'],
            ['Are these originals or prints?', 'real authentic genuine copy reproduction fake print'],
            ['Is there a certificate of authenticity?', 'coa proof paperwork'],
            ['Where does the art come from?', 'provenance source history studio obtain came'],
            ['Can I return a piece?', 'refund exchange money back'],
            ['Do pieces come framed?', 'frame framing matted mat glass'],
            ['Do you take offers?', 'discount negotiate lower less deal haggle'],
            ['How do I pay?', 'payment card credit paypal venmo accept checkout buy purchase order'],
            ['Can you hold a piece for me?', 'hold reserve save layaway'],
            ['Do you sell on eBay too?', 'ebay listing listed other site'],
            ['What size are the drawings?', 'size dimensions big large small measure inches'],
            ['How should I care for animation art?', 'care light sun fade store display preserve'],
            ['Can I see more photos of a piece?', 'photos pictures closeup close up video'],
        ];

        DB::table('faq_entries')->insert(array_map(fn (array $draft): array => [
            'question' => $draft[0],
            'answer' => '',
            'keywords' => $draft[1],
            'is_published' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ], $drafts));
    }

    /**
     * Removes the drafts nobody has touched (no answer, never published).
     */
    public function down(): void
    {
        DB::table('faq_entries')->where('answer', '')->where('is_published', false)->delete();
    }
};
