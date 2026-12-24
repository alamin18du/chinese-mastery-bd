<?php

namespace App\Http\Controllers;

use App\Services\Upkeep;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Called by Vercel Cron, which sends CRON_SECRET when the project has one. The work is harmless, so without it once an hour is allowed. */
class UpkeepController extends Controller
{
    public function __invoke(Request $r, Upkeep $upkeep): JsonResponse
    {
        abort_unless(config('cmbd.web_setup'), 404);
        $secret = config('cmbd.cron_secret');
        abort_if($secret && ! hash_equals($secret, (string) $r->bearerToken()), 403);
        if (! $secret && ! Cache::add('upkeep', 1, 3600)) {
            return response()->json(['ok' => true, 'ran' => false]);
        }
        $upkeep->expireSubscriptions();
        $upkeep->closeOverdueTests();
        $upkeep->remindExpiring();

        return response()->json(['ok' => true, 'ran' => true]);
    }
}
