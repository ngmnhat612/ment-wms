<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SubmissionToken
{
    public const FIELD_NAME = '_submission_token';

    private const TTL_MINUTES = 120;

    public static function issue(): string
    {
        $token = (string) Str::uuid();
        $now = now();

        DB::table('submission_tokens')->insert([
            'token' => $token,
            'account_id' => Auth::id(),
            'consumed_at' => null,
            'expires_at' => $now->copy()->addMinutes(self::TTL_MINUTES),
            'created_at' => $now,
        ]);

        if (random_int(1, 50) === 1) {
            DB::table('submission_tokens')
                ->where('expires_at', '<', $now)
                ->delete();
        }

        return $token;
    }

    public static function consume(?string $token): bool
    {
        if ($token === null || trim($token) === '') {
            return false;
        }

        $token = trim($token);
        $now = now();
        $actorId = Auth::id();

        $affected = DB::table('submission_tokens')
            ->where('token', $token)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', $now)
            ->when($actorId !== null, fn ($q) => $q->where(fn ($sub) => $sub
                ->whereNull('account_id')
                ->orWhere('account_id', $actorId)))
            ->update(['consumed_at' => $now]);

        return $affected === 1;
    }
}
