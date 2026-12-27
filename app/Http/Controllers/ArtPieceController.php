<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ArtPieceDetails;
use App\Enums\ArtPieceStatus;
use App\Http\Requests\StoreArtPieceRequest;
use App\Http\Requests\UpdateArtPieceRequest;
use App\Http\Requests\UpdateArtPieceStatusRequest;
use App\Http\Requests\UpdateGalleryPositionRequest;
use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\Character;
use App\Models\Series;
use App\Services\ArtPieceImageFiles;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class ArtPieceController extends Controller
{
    public function index(): Response
    {
        // The gallery's order, so a piece's rank matches its place here.
        $artPieces = ArtPiece::with(['images' => fn (Relation $query) => $query->orderBy('position')])
            ->inGalleryOrder()
            ->paginate(24)
            ->through(fn (ArtPiece $artPiece) => [
                'id' => $artPiece->id,
                'name' => $artPiece->name,
                'price_cents' => $artPiece->price_cents,
                'status' => $artPiece->status->value,
                'gallery_position' => $artPiece->gallery_position,
                'images' => $artPiece->images->pluck('thumbnail_url')->all(),
            ]);

        return Inertia::render('Dashboard', [
            'artPieces' => $artPieces,
            'imageUploadLimits' => StoreArtPieceRequest::imageUploadLimits(),
            'seriesNames' => Series::orderBy('name')->pluck('name'),
            'characterNames' => Character::orderBy('name')->pluck('name'),
        ]);
    }

    public function show(ArtPiece $artPiece): Response
    {
        $artPiece->load(['images' => fn (Relation $query) => $query->orderBy('position')]);
        $hasOpenOrder = $artPiece->hasOpenOrder();

        return Inertia::render('art-pieces/Show', [
            'artPiece' => [
                'id' => $artPiece->id,
                'name' => $artPiece->name,
                'description' => $artPiece->description,
                'series' => $artPiece->series?->name,
                'characters' => $artPiece->characters->pluck('name')->all(),
                'price_cents' => $artPiece->price_cents,
                'status' => $artPiece->status->value,
                'allowed_statuses' => $hasOpenOrder ? [] : array_map(fn (ArtPieceStatus $status) => $status->value, $artPiece->status->allowedTransitions()),
                'has_open_order' => $hasOpenOrder,
                'can_delete' => ! $artPiece->orderItems()->exists(),
                'images' => $artPiece->images->map(fn (ArtPieceImage $image) => $image->toDisplayArray())->all(),
            ],
            'statuses' => ArtPieceStatus::options(),
            'seriesNames' => Series::orderBy('name')->pluck('name'),
            'characterNames' => Character::orderBy('name')->pluck('name'),
            'imageUploadLimits' => StoreArtPieceRequest::imageUploadLimits(),
        ]);
    }

    public function updateStatus(UpdateArtPieceStatusRequest $request, ArtPiece $artPiece): RedirectResponse
    {
        $artPiece->transitionTo(ArtPieceStatus::from($request->string('status')->value()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Status changed to :status.', [
            'status' => $artPiece->status->label(),
        ])]);

        return redirect()->back();
    }

    public function updateGalleryPosition(UpdateGalleryPositionRequest $request, ArtPiece $artPiece): RedirectResponse
    {
        // An empty box unranks it.
        if ($request->filled('gallery_position')) {
            $artPiece->moveToGalleryPosition($request->integer('gallery_position'));
        } else {
            $artPiece->removeFromGalleryRanking();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $artPiece->gallery_position === null
            ? __(':name is no longer ranked.', ['name' => $artPiece->name])
            : __(':name moved to #:position.', ['name' => $artPiece->name, 'position' => $artPiece->gallery_position])]);

        return redirect()->back();
    }

    public function update(UpdateArtPieceRequest $request, ArtPiece $artPiece): RedirectResponse
    {
        $details = $request->artPieceDetails();

        DB::transaction(function () use ($artPiece, $details): void {
            $artPiece->update([
                'name' => $details->name,
                'description' => $details->description,
                'series_id' => $this->seriesId($details),
                'price_cents' => $details->priceCents,
            ]);
            $artPiece->syncCharacterNames($details->characterNames);
        });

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
        $details = $request->artPieceDetails();
        $rotations = $request->imageRotations();

        /** @var list<string> $storedPaths */
        $storedPaths = [];

        try {
            foreach ($request->uploadedImages() as $index => $image) {
                $storedPaths[] = $files->store($image, $rotations[$index] ?? 0);
            }

            DB::transaction(function () use ($details, $storedPaths): void {
                $artPiece = ArtPiece::create([
                    'name' => $details->name,
                    'description' => $details->description,
                    'series_id' => $this->seriesId($details),
                    'price_cents' => $details->priceCents,
                ]);
                $artPiece->syncCharacterNames($details->characterNames);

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
     * The series typed in the form (created if new), or none.
     */
    private function seriesId(ArtPieceDetails $details): ?int
    {
        return $details->seriesName === null ? null : Series::findOrCreateByName($details->seriesName)?->id;
    }
}
