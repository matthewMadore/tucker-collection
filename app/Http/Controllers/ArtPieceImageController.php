<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Http\Requests\ReplaceArtPieceImageRequest;
use App\Http\Requests\RotateArtPieceImageRequest;
use App\Http\Requests\StoreArtPieceImagesRequest;
use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Services\ArtPieceImageFiles;
use App\Services\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Throwable;

/**
 * Editing a piece's photos after it's created: add, replace, rotate, remove.
 *
 * Replacing and rotating write a new file, point the row at it, then delete
 * the old file. If saving the row fails, the new file is deleted instead,
 * so the disk never keeps files no row points at.
 */
final class ArtPieceImageController extends Controller
{
    public function __construct(
        private readonly ArtPieceImageFiles $files,
        private readonly AuditLog $audit,
    ) {}

    public function store(StoreArtPieceImagesRequest $request, ArtPiece $artPiece): RedirectResponse
    {
        $uploadedImages = $request->uploadedImages();

        /** @var list<string> $storedPaths */
        $storedPaths = [];

        try {
            foreach ($uploadedImages as $image) {
                $storedPaths[] = $this->files->store($image);
            }

            DB::transaction(function () use ($artPiece, $storedPaths): void {
                $lastPosition = $artPiece->images()->max('position');
                // max() is null for a piece with no photos yet.
                $nextPosition = is_numeric($lastPosition) ? (int) $lastPosition + 1 : 0;

                foreach ($storedPaths as $offset => $path) {
                    $artPiece->images()->create(['path' => $path, 'position' => $nextPosition + $offset]);
                }
            });
        } catch (Throwable $exception) {
            $this->files->delete($storedPaths);

            throw $exception;
        }

        $this->audit->record(AuditAction::PhotosAdded, $artPiece, $artPiece->name, ['photos' => [null, (string) count($storedPaths)]]);
        $this->toast(trans_choice('{1} Photo added.|[2,*] :count photos added.', count($storedPaths)));

        return redirect()->back();
    }

    public function replace(ReplaceArtPieceImageRequest $request, ArtPiece $artPiece, ArtPieceImage $image): RedirectResponse
    {
        /** @var UploadedFile $upload */
        $upload = $request->file('image');

        $this->swapFile($image, $this->files->store($upload));
        $this->audit->record(AuditAction::PhotoReplaced, $artPiece, $artPiece->name, self::photo($image));
        $this->toast(__('Photo replaced.'));

        return redirect()->back();
    }

    public function rotate(RotateArtPieceImageRequest $request, ArtPiece $artPiece, ArtPieceImage $image): RedirectResponse
    {
        $degrees = $request->integer('degrees');
        $this->swapFile($image, $this->files->rotate($image->path, $degrees));
        $this->audit->record(AuditAction::PhotoRotated, $artPiece, $artPiece->name, [
            ...self::photo($image),
            'turned' => [null, $degrees > 0 ? 'right' : 'left'],
        ]);
        $this->toast(__('Photo rotated.'));

        return redirect()->back();
    }

    public function destroy(ArtPiece $artPiece, ArtPieceImage $image): RedirectResponse
    {
        $image->delete();
        $this->files->delete($image->path);
        $this->audit->record(AuditAction::PhotoRemoved, $artPiece, $artPiece->name, self::photo($image));
        $this->toast(__('Photo removed.'));

        return redirect()->back();
    }

    /**
     * Point the row at the new file, then delete the old one.
     */
    private function swapFile(ArtPieceImage $image, string $newPath): void
    {
        $oldPath = $image->path;

        try {
            $image->update(['path' => $newPath]);
        } catch (Throwable $exception) {
            $this->files->delete($newPath);

            throw $exception;
        }

        $this->files->delete($oldPath);
    }

    /**
     * Which photo, as the page counts them (photo 1 is the cover).
     *
     * @return array{photo: array{0: null, 1: string}}
     */
    private static function photo(ArtPieceImage $image): array
    {
        return ['photo' => [null, (string) ($image->position + 1)]];
    }

    private function toast(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
