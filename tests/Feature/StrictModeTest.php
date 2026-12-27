<?php

declare(strict_types=1);

use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;

test('lazy loading a relation in a loop throws instead of running a query per row', function () {
    ArtPieceImage::factory()->count(2)->create();

    expect(fn () => ArtPiece::all()->each(fn (ArtPiece $piece) => $piece->images->count()))
        ->toThrow(LazyLoadingViolationException::class);
});

test('an attribute the model would silently drop throws instead', function () {
    expect(fn () => ArtPiece::factory()->make()->fill(['nmae' => 'Typo']))
        ->toThrow(MassAssignmentException::class);
});

test('reading a column the query did not select throws instead of returning null', function () {
    ArtPiece::factory()->create();

    expect(fn () => ArtPiece::query()->select('id')->firstOrFail()->name)
        ->toThrow(MissingAttributeException::class);
});

test('a test cannot reach the internet without faking the request', function () {
    expect(fn () => Http::get('https://example.com'))->toThrow(StrayRequestException::class);
});
