<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Pieces no longer have a typed title: the name is built from the show
     * and characters (ArtPiece::nameFrom). So each piece's old title moves
     * to the top of its description (unless the description already
     * contains it), so nothing written is lost, and the name is rebuilt.
     * The same rule as nameFrom, written out here so this migration keeps
     * doing what it did if the model changes later.
     */
    public function up(): void
    {
        $pieces = DB::table('art_pieces')
            ->leftJoin('series', 'series.id', '=', 'art_pieces.series_id')
            ->select('art_pieces.id', 'art_pieces.name', 'art_pieces.description', 'series.name as series_name')
            ->orderBy('art_pieces.id')
            ->get();

        foreach ($pieces as $piece) {
            $title = is_string($piece->name) ? trim($piece->name) : '';
            $description = is_string($piece->description) ? $piece->description : '';

            if ($title !== '' && ! Str::contains($description, $title, ignoreCase: true)) {
                $description = $description === '' ? $title : $title."\n".$description;
            }

            $characters = DB::table('characters')
                ->join('art_piece_character', 'art_piece_character.character_id', '=', 'characters.id')
                ->where('art_piece_character.art_piece_id', $piece->id)
                ->orderBy('characters.name')
                ->pluck('characters.name')
                ->implode(', ');
            $series = is_string($piece->series_name) ? trim($piece->series_name) : '';

            $name = match (true) {
                $series !== '' && $characters !== '' => $series.': '.$characters,
                $series !== '' => $series,
                $characters !== '' => $characters,
                default => 'Untitled piece',
            };

            DB::table('art_pieces')->where('id', $piece->id)->update([
                'name' => Str::limit($name, 254, '…'),
                'description' => $description,
            ]);
        }
    }

    /**
     * The old titles are kept at the top of the descriptions, but which
     * line was the title isn't recorded, so this can't be undone.
     */
    public function down(): void
    {
        //
    }
};
