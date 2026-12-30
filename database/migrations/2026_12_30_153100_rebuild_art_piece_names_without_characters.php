<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Names were the show and characters ("The Simpsons: Homer, Marge");
     * they're now the show and the short description, since characters are
     * the admin's hidden filter tags (ArtPiece::nameFrom). Rebuilds every
     * piece's name; old addresses redirect to the new ones. The rule is
     * written out here so this migration keeps working if nameFrom changes.
     */
    public function up(): void
    {
        $pieces = DB::table('art_pieces')
            ->leftJoin('series', 'series.id', '=', 'art_pieces.series_id')
            ->select('art_pieces.id', 'art_pieces.description', 'series.name as series_name')
            ->orderBy('art_pieces.id')
            ->get();

        foreach ($pieces as $piece) {
            $series = is_string($piece->series_name) ? trim($piece->series_name) : '';
            $about = rtrim(Str::squish(is_string($piece->description) ? $piece->description : ''), '.');

            $name = match (true) {
                $series !== '' && $about !== '' => $series.': '.$about,
                $series !== '' => $series,
                $about !== '' => $about,
                default => 'Untitled piece',
            };

            DB::table('art_pieces')->where('id', $piece->id)->update(['name' => Str::limit($name, 254, '…')]);
        }
    }

    /**
     * Back to the show and characters.
     */
    public function down(): void
    {
        $pieces = DB::table('art_pieces')
            ->leftJoin('series', 'series.id', '=', 'art_pieces.series_id')
            ->select('art_pieces.id', 'series.name as series_name')
            ->orderBy('art_pieces.id')
            ->get();

        foreach ($pieces as $piece) {
            $series = is_string($piece->series_name) ? trim($piece->series_name) : '';
            $characters = DB::table('characters')
                ->join('art_piece_character', 'art_piece_character.character_id', '=', 'characters.id')
                ->where('art_piece_character.art_piece_id', $piece->id)
                ->orderBy('characters.name')
                ->pluck('characters.name')
                ->implode(', ');

            $name = match (true) {
                $series !== '' && $characters !== '' => $series.': '.$characters,
                $series !== '' => $series,
                $characters !== '' => $characters,
                default => 'Untitled piece',
            };

            DB::table('art_pieces')->where('id', $piece->id)->update(['name' => Str::limit($name, 254, '…')]);
        }
    }
};
