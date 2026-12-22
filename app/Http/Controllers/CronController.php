<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class CronController extends Controller
{
    private const JOBS = [
        'tuition-due' => 'notify:tuition-due',
        'upcoming-classes' => 'notify:upcoming-classes',
    ];

    public function __invoke(Request $request, string $job): JsonResponse
    {
        $secret = (string) config('services.cron.secret', '');

        if ($secret === '') {
            abort(404);
        }

        $token = (string) $request->bearerToken();

        if ($token === '' || ! hash_equals($secret, $token)) {
            abort(403);
        }

        $command = self::JOBS[$job] ?? null;

        if ($command === null) {
            abort(404);
        }

        $exitCode = Artisan::call($command);

        return response()->json([
            'job' => $job,
            'command' => $command,
            'exit_code' => $exitCode,
            'output' => trim(Artisan::output()),
        ], $exitCode === 0 ? 200 : 500);
    }
}
