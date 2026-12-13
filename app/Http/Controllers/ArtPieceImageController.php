<?php

namespace App\Http\Controllers;

use App\Http\Requests\CropArtPieceImageRequest;
use App\Http\Requests\ReplaceArtPieceImageRequest;
use App\Http\Requests\StoreArtPieceImagesRequest;
use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Services\ArtPieceImageFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Throwable;

/**
 * Editing a piece's photos after it's created: add, replace, crop, remove.
 *
 * Replacing and cropping write a new file, point the row at it, then delete
 * the old file. If saving the row fails, the new file is deleted instead,
 * so the disk never keeps files no row points at.
 */
class ArtPieceImageController extends Controller
{
    public function __construct(private readonly ArtPieceImageFiles $files) {}

    public function store(StoreArtPieceImagesRequest $request, ArtPiece $artPiece): RedirectResponse
    {
        /** @var list<UploadedFile> $uploadedImages */
        $uploadedImages = array_values($request->file('images'));

        /** @var list<string> $storedPaths */
        $storedPaths = [];

        try {
            foreach ($uploadedImages as $image) {
                $storedPaths[] = $this->files->store($image);
            }

            DB::transaction(function () use ($artPiece, $storedPaths): void {
                $nextPosition = ($artPiece->images()->max('position') ?? -1) + 1;

                foreach ($storedPaths as $offset => $path) {
                    $artPiece->images()->create(['path' => $path, 'position' => $nextPosition + $offset]);
                }
            });
        } catch (Throwable $exception) {
            $this->files->delete($storedPaths);

            throw $exception;
        }

        $this->toast(trans_choice('{1} Photo added.|[2,*] :count photos added.', count($storedPaths)));

        return redirect()->back();
    }

    public function replace(ReplaceArtPieceImageRequest $request, ArtPiece $artPiece, ArtPieceImage $image): RedirectResponse
    {
        /** @var UploadedFile $upload */
        $upload = $request->file('image');

        $this->swapFile($image, $this->files->store($upload));
        $this->toast(__('Photo replaced.'));

        return redirect()->back();
    }

    public function crop(CropArtPieceImageRequest $request, ArtPiece $artPiece, ArtPieceImage $image): RedirectResponse
    {
        $this->swapFile($image, $this->files->crop(
            $image->path,
            $request->integer('x'),
            $request->integer('y'),
            $request->integer('width'),
            $request->integer('height'),
        ));
        $this->toast(__('Photo cropped.'));

        return redirect()->back();
    }

    public function destroy(ArtPiece $artPiece, ArtPieceImage $image): RedirectResponse
    {
        $image->delete();
        $this->files->delete($image->path);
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

    private function toast(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
