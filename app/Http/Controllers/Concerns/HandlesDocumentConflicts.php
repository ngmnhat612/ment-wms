<?php

namespace App\Http\Controllers\Concerns;

use App\Exceptions\DocumentConflictException;
use App\Support\SubmissionToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait HandlesDocumentConflicts
{
    protected function extractLockVersion(Request $request): ?int
    {
        $raw = $request->input('lock_version');

        if ($raw === null || $raw === '' || ! is_numeric($raw)) {
            return null;
        }

        return (int) $raw;
    }

    protected function rejectDuplicateSubmission(Request $request, string $redirectUrl): JsonResponse|RedirectResponse|null
    {
        if (! $request->has(SubmissionToken::FIELD_NAME)) {
            return null;
        }

        if (SubmissionToken::consume($request->input(SubmissionToken::FIELD_NAME))) {
            return null;
        }

        $message = 'Yêu cầu tạo phiếu đã được gửi trước đó. Vui lòng kiểm tra lại danh sách phiếu.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 409);
        }

        return redirect($redirectUrl)->with('error', $message);
    }

    protected function conflictResponse(
        Request $request,
        DocumentConflictException $e,
        string $redirectUrl,
        string $reloadUrl,
        bool $withInput = false
    ): JsonResponse|RedirectResponse {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $e->getMessage(),
                'reload_url' => $reloadUrl,
            ], 409);
        }

        $redirect = redirect($redirectUrl)
            ->with('error', $e->getMessage())
            ->with('conflict_reload_url', $reloadUrl);

        if ($withInput) {
            $redirect = $redirect->withInput();
        }

        return $redirect;
    }
}
