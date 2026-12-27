<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ArtPieceImage;
use App\Services\ArtPieceImageFiles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * New photos get their smaller copies on upload. Run this once after
 * deploying the change that added them, for the photos already there (and
 * any time with --all, e.g. after changing ArtPieceImageFiles::SIZES).
 * Until a photo has its copies, pages show the original.
 */
#[Signature('app:make-photo-sizes {--all : Remake the copies for every photo, not just those missing them}')]
#[Description('Make the smaller copies of art piece photos that the pages show')]
final class MakePhotoSizesCommand extends Command
{
    public function handle(ArtPieceImageFiles $files): int
    {
        $made = 0;
        $failed = 0;

        ArtPieceImage::query()->orderBy('id')->each(function (ArtPieceImage $image) use ($files, &$made, &$failed): void {
            if (! $this->option('all') && $files->hasSizes($image->path)) {
                return;
            }

            if (! Storage::disk(ArtPieceImage::DISK)->exists($image->path)) {
                $this->warn("Photo {$image->id}: its file {$image->path} is missing.");
                $failed++;

                return;
            }

            try {
                $files->makeSizes($image->path);
                $made++;
            } catch (Throwable $exception) {
                report($exception);
                $this->warn("Photo {$image->id}: {$exception->getMessage()}");
                $failed++;
            }
        });

        $this->info("Made copies for {$made} photo(s).");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
