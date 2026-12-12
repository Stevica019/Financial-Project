<?php

namespace App\Http\Controllers;

use App\Services\RecurringProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Runs recurring processing when called over HTTP, for hosts without a cron or a
 * long-running scheduler (such as Render's free tier). An external cron service
 * calls it with `Authorization: Bearer <CRON_SECRET>`. Duplicate protection still
 * comes from the occurrence receipts; the lock only avoids overlapping runs.
 */
class RecurringCronController extends Controller
{
    public function __invoke(Request $request, RecurringProcessor $processor): JsonResponse
    {
        $secret = (string) config('finance.cron_secret');
        // Hide the endpoint entirely when it isn't configured or the secret is wrong.
        abort_if($secret === '' || ! hash_equals($secret, (string) $request->bearerToken()), 404);

        $lock = Cache::lock('finance:process-recurring:http', 600);
        if (! $lock->get()) {
            return response()->json(['processed' => 0, 'busy' => true], 202);
        }
        try {
            return response()->json(['processed' => $processor->run(100)]);
        } finally {
            $lock->release();
        }
    }
}
