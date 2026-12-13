<?php

namespace App\Http\Controllers;

use App\Enums\ArtPieceStatus;
use App\Http\Requests\StoreArtPieceRequest;
use App\Http\Requests\UpdateArtPieceRequest;
use App\Http\Requests\UpdateArtPieceStatusRequest;
use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Imagick;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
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
                'images' => $artPiece->images->pluck('url')->all(),
            ]);

        return Inertia::render('Dashboard', [
            'artPieces' => $artPieces,
            'imageUploadLimits' => StoreArtPieceRequest::imageUploadLimits(),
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
                'price_cents' => $artPiece->price_cents,
                'status' => $artPiece->status->value,
                'allowed_statuses' => $hasOpenOrder ? [] : array_map(fn (ArtPieceStatus $status) => $status->value, $artPiece->status->allowedTransitions()),
                'has_open_order' => $hasOpenOrder,
                'can_delete' => ! $artPiece->orderItems()->exists(),
                'images' => $artPiece->images->map(fn (ArtPieceImage $image) => [
                    'id' => $image->id,
                    'url' => $image->url,
                ])->all(),
            ],
            'statuses' => ArtPieceStatus::options(),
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
    public function destroy(ArtPiece $artPiece): RedirectResponse
    {
        if ($artPiece->orderItems()->exists()) {
            return redirect()->back()->withErrors([
                'delete' => __("This piece has been ordered, so it's kept as a sales record. Change it to Draft to hide it."),
            ]);
        }

        $imagePaths = $artPiece->images()->pluck('path')->all();

        // Image rows go with it (cascade); the files are removed once the
        // rows are gone, so a failed delete never leaves rows without files.
        $artPiece->delete();
        Storage::disk(ArtPieceImage::DISK)->delete($imagePaths);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Art piece deleted.')]);

        return redirect()->route('dashboard');
    }

    public function store(StoreArtPieceRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        /** @var list<UploadedFile> $uploadedImages */
        $uploadedImages = array_values($validated['images'] ?? []);

        /** @var list<string> $storedPaths */
        $storedPaths = [];

        try {
            foreach ($uploadedImages as $image) {
                $this->stripMetadata($image);
                $path = $image->store('art-pieces', ArtPieceImage::DISK);

                if ($path === false) {
                    throw new RuntimeException('Failed to store an uploaded art piece image.');
                }

                $storedPaths[] = $path;
            }

            DB::transaction(function () use ($validated, $storedPaths) {
                $artPiece = ArtPiece::create([
                    'name' => $validated['name'],
                    'description' => $validated['description'] ?? '',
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
            Storage::disk(ArtPieceImage::DISK)->delete($storedPaths);

            throw $exception;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Art piece added.')]);

        return redirect()->back();
    }

    /**
     * Photos are public, and phone photos carry EXIF metadata: often the GPS
     * location they were taken at (home), plus device details. Rewrites the
     * upload without it. The rotation tag goes too, so the rotation is applied
     * to the pixels first; the color profile is kept, so wide-gamut (Display
     * P3) phone photos of art don't come out washed out.
     */
    private function stripMetadata(UploadedFile $image): void
    {
        $imagick = new Imagick($image->getRealPath());
        $colorProfile = $imagick->getImageProfiles('icc')['icc'] ?? null;

        $imagick->autoOrient();
        $imagick->stripImage();

        if ($colorProfile !== null) {
            $imagick->profileImage('icc', $colorProfile);
        }

        $imagick->writeImage($image->getRealPath());
        $imagick->clear();
    }
}
