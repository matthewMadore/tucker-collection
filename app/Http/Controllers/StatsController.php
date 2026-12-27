<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PipelineRunStatus;
use App\Models\PipelineRun;
use App\Models\StatsSnapshot;
use App\Models\User;
use App\Services\PipelineRunRequester;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public Stats page: the newest snapshot the analytics pipeline
 * published, and when. Admins also get "Update analytics now".
 */
final class StatsController extends Controller
{
    public function show(Request $request): Response
    {
        $snapshot = StatsSnapshot::latest('published_at')->orderByDesc('id')->first();
        $activeRun = PipelineRun::active()->latest('requested_at')->first();
        $isAdmin = $request->user() !== null;
        $lastFinished = $isAdmin
            ? PipelineRun::whereIn('status', [PipelineRunStatus::Succeeded, PipelineRunStatus::Failed])->latest('finished_at')->first()
            : null;

        return Inertia::render('gallery/Stats', [
            'stats' => $snapshot?->payload,
            'lastUpdatedAt' => $snapshot?->published_at->toIso8601String(),
            // The schedule requests a run at the top of every hour.
            'nextUpdateAt' => now()->addHour()->startOfHour()->toIso8601String(),
            'activeRun' => $activeRun === null ? null : [
                'status' => $activeRun->status->value,
                'requested_at' => $activeRun->requested_at->toIso8601String(),
            ],
            'canRefresh' => $isAdmin,
            // Admins only: why the numbers might be older than an hour.
            'lastFailure' => $lastFinished?->status === PipelineRunStatus::Failed ? [
                'finished_at' => $lastFinished->finished_at?->toIso8601String(),
                'failed_check' => $lastFinished->failed_check,
            ] : null,
        ]);
    }

    /**
     * "Update analytics now". If a run is already requested or running,
     * that one covers it, so nothing is added.
     */
    public function refresh(#[CurrentUser] User $admin, PipelineRunRequester $requester): RedirectResponse
    {
        $requester->requestByAdmin($admin);

        return redirect()->route('stats');
    }
}
