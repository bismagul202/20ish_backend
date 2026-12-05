<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class BuilderPreviewState
{
    public static function store(Request $request, string $subject, array $snapshot): JsonResponse
    {
        $token = Str::random(40);
        Cache::put(self::key($request, $subject, $token), $snapshot, now()->addMinutes(5));

        return response()->json(['token' => $token])->header('Cache-Control', 'private, no-store');
    }

    public static function read(Request $request, string $subject): ?array
    {
        if (! $request->has('state')) {
            return null;
        }
        $token = $request->query('state');
        abort_unless(is_string($token) && preg_match('/^[A-Za-z0-9]{40}$/D', $token), 404);
        $snapshot = Cache::get(self::key($request, $subject, $token));
        abort_unless(is_array($snapshot), 404);

        return $snapshot;
    }

    private static function key(Request $request, string $subject, string $token): string
    {
        return 'builder-preview:'.$request->user()->getAuthIdentifier().':'.$subject.':'.$token;
    }
}
