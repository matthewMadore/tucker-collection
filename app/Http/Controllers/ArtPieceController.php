<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\AdminArtPiece;
use App\Data\ArtPieceDetails;
use App\Data\DashboardCard;
use App\Data\ReorderRow;
use App\Enums\ArtPieceStatus;
use App\Enums\AuditAction;
use App\Http\Requests\StoreArtPieceRequest;
use App\Http\Requests\UpdateArtPieceRequest;
use App\Http\Requests\UpdateArtPieceStatusRequest;
use App\Http\Requests\UpdateGalleryPositionRequest;
use App\Http\Requests\UpdateUnrankedPositionRequest;
use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\Character;
use App\Models\Series;
use App\Services\ArtPieceFilters;
use App\Services\ArtPieceImageFiles;
use App\Services\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class ArtPieceController extends Controller
{
    /**
     * The dashboard. With ?reorder=1 it's the reorder list instead: every
     * piece, small, in gallery order, to drag into place (the cards don't
     * drag, so tapping and scrolling them never clash with dragging).
     */
    public function index(Request $request): Response
    {
        /*
         * The gallery's Filter and Sort menus, over every piece, plus
         * ?show=drafts. Unfiltered, it's the gallery's order, so a piece's
         * rank matches its place here.
         */
        $filters = ArtPieceFilters::fromRequest($request, ['scenes', 'sold', 'drafts']);
        $statuses = match ($filters->show) {
            'drafts' => [ArtPieceStatus::Draft],
            'sold' => [ArtPieceStatus::Sold],
            default => ArtPieceStatus::cases(),
        };
        $artPieces = $filters->apply(ArtPiece::whereIn('status', $statuses))
            ->with(['images' => fn (Relation $query) => $query->orderBy('position'), 'series', 'characters'])
            ->paginate(24)
            ->through(fn (ArtPiece $artPiece): DashboardCard => DashboardCard::fromArtPiece($artPiece));

        return Inertia::render('Dashboard', [
            // Endless scroll, like the gallery: more cards load near the bottom.
            'artPieces' => Inertia::scroll($artPieces),
            // Ranked pieces come first (1 to this); dragging snaps to them.
            ...$filters->props(fn () => ArtPiece::query()),
            'draftsOnly' => $filters->show === 'drafts',
            'hasDrafts' => fn (): bool => ArtPiece::where('status', ArtPieceStatus::Draft)->exists(),
            'rankedCount' => ArtPiece::whereNotNull('gallery_position')->count(),
            'reorderPieces' => $request->boolean('reorder')
                ? ArtPiece::with(['images' => fn (Relation $query) => $query->orderBy('position')])
                    ->inGalleryOrder()
                    ->get()
                    ->map(fn (ArtPiece $artPiece): array => ReorderRow::fromArtPiece($artPiece)->toArray())
                    ->values()
                    ->all()
                : null,
            ...$this->formChoices(),
        ]);
    }

    public function show(ArtPiece $artPiece): Response
    {
        $artPiece->load(['images' => fn (Relation $query) => $query->orderBy('position')]);

        return Inertia::render('art-pieces/Show', [
            'artPiece' => AdminArtPiece::fromArtPiece($artPiece),
            'statuses' => ArtPieceStatus::options(),
            ...$this->formChoices(),
        ]);
    }

    public function updateStatus(UpdateArtPieceStatusRequest $request, ArtPiece $artPiece, AuditLog $audit): RedirectResponse
    {
        $before = $artPiece->status->label();
        $artPiece->transitionTo(ArtPieceStatus::from($request->string('status')->value()));
        $audit->record(AuditAction::StatusChanged, $artPiece, $artPiece->name, [
            'status' => [$before, $artPiece->status->label()],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Status changed to :status.', [
            'status' => $artPiece->status->label(),
        ])]);

        return redirect()->back();
    }

    public function updateGalleryPosition(UpdateGalleryPositionRequest $request, ArtPiece $artPiece, AuditLog $audit): RedirectResponse
    {
        $before = self::rank($artPiece);

        // An empty box or 0 unranks it (0 is what people try first).
        if ($request->integer('gallery_position') > 0) {
            $artPiece->moveToGalleryPosition($request->integer('gallery_position'));
            $audit->record(AuditAction::Ranked, $artPiece, $artPiece->name, ['rank' => [$before, self::rank($artPiece)]]);
        } else {
            $artPiece->removeFromGalleryRanking();
            $audit->record(AuditAction::Unranked, $artPiece, $artPiece->name, ['rank' => [$before, null]]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $artPiece->gallery_position === null
            ? __(':name is no longer ranked.', ['name' => $artPiece->name])
            : __(':name moved to #:position.', ['name' => $artPiece->name, 'position' => $artPiece->gallery_position])]);

        return redirect()->back();
    }

    /**
     * Move an unranked piece within the unranked ones (dragged on the
     * dashboard). Ranked pieces move with updateGalleryPosition.
     */
    public function updateUnrankedPosition(UpdateUnrankedPositionRequest $request, ArtPiece $artPiece, AuditLog $audit): RedirectResponse
    {
        $before = self::unrankedPlace($artPiece);
        $artPiece->moveToUnrankedPosition($request->integer('unranked_position'));
        $after = self::unrankedPlace($artPiece);

        if ($before !== $after) {
            $audit->record(AuditAction::Reordered, $artPiece, $artPiece->name, ['unranked order' => [$before, $after]]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name moved to :place among the unranked.', ['name' => $artPiece->name, 'place' => $after])]);

        return redirect()->back();
    }

    public function update(UpdateArtPieceRequest $request, ArtPiece $artPiece, AuditLog $audit): RedirectResponse
    {
        $details = $request->artPieceDetails();
        $before = self::auditedDetails($artPiece);

        DB::transaction(function () use ($artPiece, $details): void {
            $artPiece->update($this->columns($details));
            $artPiece->syncCharacterNames($details->characterNames);
        });

        // Saving without changing anything isn't worth an entry.
        $changes = AuditLog::differences($before, self::auditedDetails($artPiece->refresh()));
        if ($changes !== []) {
            $audit->record(AuditAction::PieceEdited, $artPiece, $artPiece->name, $changes);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Art piece updated.')]);

        return redirect()->back();
    }

    /**
     * Only pieces that were never on an order can be deleted: orders keep a
     * reference to their piece as a sales record. Move those to Draft to hide
     * them instead.
     */
    public function destroy(ArtPiece $artPiece, ArtPieceImageFiles $files, AuditLog $audit): RedirectResponse
    {
        if ($artPiece->orderItems()->exists()) {
            return redirect()->back()->withErrors([
                'delete' => __("This piece has been ordered, so it's kept as a sales record. Change it to Draft to hide it."),
            ]);
        }

        $imagePaths = $artPiece->images->map(fn (ArtPieceImage $image): string => $image->path)->values()->all();

        /*
         * Image rows go with it (cascade); the files are removed once the
         * rows are gone, so a failed delete never leaves rows without files.
         */
        $artPiece->delete();
        $files->delete($imagePaths);
        $audit->record(AuditAction::PieceDeleted, $artPiece, $artPiece->name);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Art piece deleted.')]);

        return redirect()->route('dashboard');
    }

    public function store(StoreArtPieceRequest $request, ArtPieceImageFiles $files, AuditLog $audit): RedirectResponse
    {
        $details = $request->artPieceDetails();
        $rotations = $request->imageRotations();

        /** @var list<string> $storedPaths */
        $storedPaths = [];

        try {
            foreach ($request->uploadedImages() as $index => $image) {
                $storedPaths[] = $files->store($image, $rotations[$index] ?? 0);
            }

            $artPiece = DB::transaction(function () use ($details, $storedPaths): ArtPiece {
                $artPiece = ArtPiece::create($this->columns($details));
                $artPiece->syncCharacterNames($details->characterNames);

                foreach ($storedPaths as $position => $path) {
                    $artPiece->images()->create([
                        'path' => $path,
                        'position' => $position,
                    ]);
                }

                return $artPiece;
            });
        } catch (Throwable $exception) {
            $files->delete($storedPaths);

            throw $exception;
        }

        $audit->record(AuditAction::PieceAdded, $artPiece, $artPiece->name, AuditLog::differences([], self::auditedDetails($artPiece)));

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

    /**
     * The details the audit trail compares, as they read on the page.
     *
     * @return array<string, string|null>
     */
    private static function auditedDetails(ArtPiece $artPiece): array
    {
        $artPiece->load(['series', 'characters']);

        return [
            'price' => '$'.number_format($artPiece->price_cents / 100, 2),
            'series' => $artPiece->series?->name,
            'scene' => $artPiece->is_scene ? 'Yes' : null,
            'characters' => $artPiece->characters->isEmpty()
                ? null
                : $artPiece->characters->map(fn (Character $character): string => $character->name)->join(', '),
            'description' => $artPiece->description === '' ? null : $artPiece->description,
            'extended description' => $artPiece->extended_description === '' ? null : $artPiece->extended_description,
        ];
    }

    /**
     * The piece's gallery rank as it reads on the page ("#2"), if ranked.
     */
    private static function rank(ArtPiece $artPiece): ?string
    {
        return $artPiece->gallery_position === null ? null : '#'.$artPiece->gallery_position;
    }

    /**
     * An unranked piece's place among the unranked, as it reads on the
     * page ("3rd" is "3"): how many come before it, plus one.
     */
    private static function unrankedPlace(ArtPiece $artPiece): string
    {
        $ahead = ArtPiece::whereNull('gallery_position')
            ->whereKeyNot($artPiece->id)
            ->where(fn (Builder $query) => $query
                ->where('unranked_position', '<', $artPiece->unranked_position)
                ->orWhere(fn (Builder $tie) => $tie->where('unranked_position', $artPiece->unranked_position)->where('id', '>', $artPiece->id)))
            ->count();

        return (string) ($ahead + 1);
    }

    /**
     * The piece's columns from the add or edit form (characters and photos
     * are saved separately).
     *
     * @return array{name: string, description: string, extended_description: string, series_id: ?int, is_scene: bool, price_cents: int}
     */
    private function columns(ArtPieceDetails $details): array
    {
        return [
            // Built from the show and description (the form has no name).
            'name' => ArtPiece::nameFrom($details->seriesName, $details->description),
            'description' => $details->description,
            'extended_description' => $details->extendedDescription,
            'series_id' => $this->seriesId($details),
            'is_scene' => $details->isScene,
            'price_cents' => $details->priceCents,
        ];
    }

    /**
     * What the add and edit forms offer: the series and characters some
     * piece uses, to suggest (one left over from a deleted piece or a typo
     * drops out once nothing uses it), the photo upload limits, and how
     * long a description can be (the form counts down to it).
     *
     * @return array{seriesNames: list<string>, characterNames: list<string>, descriptionMax: int, imageUploadLimits: array{max_images: int, max_image_bytes: int, max_total_bytes: int, accepted_extensions: list<string>}}
     */
    private function formChoices(): array
    {
        return [
            'seriesNames' => array_values(Series::has('artPieces')->orderBy('name')->get()->map(fn (Series $series): string => $series->name)->all()),
            'characterNames' => array_values(Character::has('artPieces')->orderBy('name')->get()->map(fn (Character $character): string => $character->name)->all()),
            'descriptionMax' => ArtPiece::DESCRIPTION_MAX,
            'imageUploadLimits' => StoreArtPieceRequest::imageUploadLimits(),
        ];
    }
}
