<?php

namespace App\Http\Controllers;

use App\Domain\Content\ContentHistory;
use App\Domain\Generation\DashboardStats;
use App\Domain\Generation\GenerationOptions;
use App\Domain\Generation\GenerationPageData;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * User Dashboard (HLD A6 U1): `/dashboard`. Props are closures, so the reload after a
 * finished generation computes only `stats` and `recentContent`.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardStats $stats, ContentHistory $history, GenerationOptions $options, GenerationPageData $generations): Response
    {
        /** @var User $user */
        $user = $request->user();
        $output = null;
        $owner = function () use (&$output, $generations, $user): array {
            return $output ??= $generations->output($user);
        };

        return Inertia::render('user/Dashboard', [
            'stats' => fn (): array => $stats->for($user),
            'recentContent' => fn (): array => $history->recent($user),
            'quickGenerate' => fn (): array => $options->for($user),
            'outputOwner' => fn (): ?array => $owner()['outputOwner'],
            'ownerContent' => fn (): ?array => $owner()['ownerContent'],
        ]);
    }
}
