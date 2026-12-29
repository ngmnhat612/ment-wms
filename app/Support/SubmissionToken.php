<?php

namespace App\Support;

use Illuminate\Support\Str;

final class SubmissionToken
{
    public const FIELD_NAME = '_submission_token';

    private const SESSION_KEY = 'document_submission_tokens';

    private const MAX_TOKENS = 50;

    public static function issue(): string
    {
        $token = (string) Str::uuid();
        $tokens = session()->get(self::SESSION_KEY, []);

        if (! is_array($tokens)) {
            $tokens = [];
        }

        $tokens[$token] = now()->timestamp;

        if (count($tokens) > self::MAX_TOKENS) {
            $tokens = array_slice($tokens, -self::MAX_TOKENS, null, true);
        }

        session()->put(self::SESSION_KEY, $tokens);

        return $token;
    }

    public static function consume(?string $token): bool
    {
        if ($token === null || trim($token) === '') {
            return false;
        }

        $tokens = session()->get(self::SESSION_KEY, []);

        if (! is_array($tokens) || ! array_key_exists($token, $tokens)) {
            return false;
        }

        unset($tokens[$token]);
        session()->put(self::SESSION_KEY, $tokens);

        return true;
    }
}
