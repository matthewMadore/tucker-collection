<?php

namespace App\Http\Controllers;

use App\Enums\ArtPieceStatus;
use App\Http\Requests\StoreArtPieceRequest;
use App\Http\Requests\UpdateArtPieceRequest;
use App\Http\Requests\UpdateArtPieceStatusRequest;
use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\Scene;
use App\Models\Series;
use App\Services\ArtPieceImageFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ArtPieceController extends Controller
{
    public function index(): Response
    {
        $artPieces = ArtPiece::with(['images' => fn ($query) => $query->orderBy('position')])
            ->latest('id')
            ->paginate(24)
            ->through(fn (ArtPiece $artPiece) => [
                'id' => $artPiece->id,
                'name' => $artPiece->name,
                'price_cents' => $artPiece->price_cents,
                'status' => $artPiece->status->value,
                'images' => $artPiece->images->pluck('thumbnail_url')->all(),
            ]);

        return Inertia::render('Dashboard', [
            'artPieces' => $artPieces,
            'imageUploadLimits' => StoreArtPieceRequest::imageUploadLimits(),
            'seriesNames' => Series::orderBy('name')->pluck('name'),
            'sceneNames' => Scene::orderBy('name')->pluck('name'),
        ]);
    }

    public function show(ArtPiece $artPiece): Response
    {
        $artPiece->load(['images' => fn ($query) => $query->orderBy('position')]);
        $hasOpenOrder = $artPiece->hasOpenOrder();

        return Inertia::render('art-pieces/Show', [
            'artPiece' => [
                'id' => $artPiece->id,
                'name' => $artPiece->name,
                'description' => $artPiece->description,
                'series' => $artPiece->series?->name,
                'scene' => $artPiece->scene?->name,
                'scene_position' => $artPiece->scene_position,
                'price_cents' => $artPiece->price_cents,
                'status' => $artPiece->status->value,
                'allowed_statuses' => $hasOpenOrder ? [] : array_map(fn (ArtPieceStatus $status) => $status->value, $artPiece->status->allowedTransitions()),
                'has_open_order' => $hasOpenOrder,
                'can_delete' => ! $artPiece->orderItems()->exists(),
                'images' => $artPiece->images->map(fn (ArtPieceImage $image) => $image->toDisplayArray())->all(),
            ],
            'statuses' => ArtPieceStatus::options(),
            'seriesNames' => Series::orderBy('name')->pluck('name'),
            'sceneNames' => Scene::orderBy('name')->pluck('name'),
            'imageUploadLimits' => StoreArtPieceRequest::imageUploadLimits(),
        ]);
    }

    public function updateStatus(UpdateArtPieceStatusRequest $request, ArtPiece $artPiece): RedirectResponse
    {
        $artPiece->transitionTo($request->enum('status', ArtPieceStatus::class));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Status changed to :status.', [
            'status' => $artPiece->status->label(),
        ])]);

        return redirect()->back();
    }

    public function update(UpdateArtPieceRequest $request, ArtPiece $artPiece): RedirectResponse
    {
        $validated = $request->validated();

        $artPiece->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? '',
            'series_id' => Series::findOrCreateByName($validated['series'] ?? null)?->id,
            ...$this->sceneColumns($validated, $artPiece),
            'price_cents' => (int) round($validated['price'] * 100),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Art piece updated.')]);

        return redirect()->back();
    }

    /**
     * Only pieces that were never on an order can be deleted: orders keep a
     * reference to their piece as a sales record. Move those to Draft to hide
     * them instead.
     */
    public function destroy(ArtPiece $artPiece, ArtPieceImageFiles $files): RedirectResponse
    {
        if ($artPiece->orderItems()->exists()) {
            return redirect()->back()->withErrors([
                'delete' => __("This piece has been ordered, so it's kept as a sales record. Change it to Draft to hide it."),
            ]);
        }

        $imagePaths = $artPiece->images->map(fn (ArtPieceImage $image): string => $image->path)->values()->all();

        // Image rows go with it (cascade); the files are removed once the
        // rows are gone, so a failed delete never leaves rows without files.
        $artPiece->delete();
        $files->delete($imagePaths);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Art piece deleted.')]);

        return redirect()->route('dashboard');
    }

    public function store(StoreArtPieceRequest $request, ArtPieceImageFiles $files): RedirectResponse
    {
        $validated = $request->validated();

        /** @var list<UploadedFile> $uploadedImages */
        $uploadedImages = array_values($validated['images'] ?? []);

        /** @var list<string> $storedPaths */
        $storedPaths = [];

        /** @var array<int, int> $rotations */
        $rotations = array_values($validated['rotations'] ?? []);

        try {
            foreach ($uploadedImages as $index => $image) {
                $storedPaths[] = $files->store($image, (int) ($rotations[$index] ?? 0));
            }

            DB::transaction(function () use ($validated, $storedPaths) {
                $artPiece = ArtPiece::create([
                    'name' => $validated['name'],
                    'description' => $validated['description'] ?? '',
                    'series_id' => Series::findOrCreateByName($validated['series'] ?? null)?->id,
                    ...$this->sceneColumns($validated),
                    'price_cents' => (int) round($validated['price'] * 100),
                ]);

                foreach ($storedPaths as $position => $path) {
                    $artPiece->images()->create([
                        'path' => $path,
                        'position' => $position,
                    ]);
                }
            });
        } catch (Throwable $exception) {
            $files->delete($storedPaths);

            throw $exception;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Art piece added.')]);

        return redirect()->back();
    }

    /**
     * The scene columns from the form: the scene (created if new) and the
     * piece's place in it. Without a position, a piece joining a scene goes
     * last; one staying in its scene keeps its place.
     *
     * @param  array<string, mixed>  $validated
     * @return array{scene_id: ?int, scene_position: ?int}
     */
    private function sceneColumns(array $validated, ?ArtPiece $artPiece = null): array
    {
        $scene = Scene::findOrCreateByName($validated['scene'] ?? null);

        if ($scene === null) {
            return ['scene_id' => null, 'scene_position' => null];
        }

        $position = $validated['scene_position'] ?? null;

        if ($position === null) {
            $position = $artPiece?->scene_id === $scene->id && $artPiece->scene_position !== null
                ? $artPiece->scene_position
                : $scene->nextPosition();
        }

        return ['scene_id' => $scene->id, 'scene_position' => (int) $position];
    }
}
