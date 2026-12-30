<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Someone tried to publish a post its client has not approved.
 */
class ApprovalRequiredException extends Exception
{
    public function report(): bool
    {
        return true;
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->headers->has('X-Inertia')) {
            return back()->with('error', $this->getMessage());
        }

        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'approval_required',
            'errors' => ['post' => [$this->getMessage()]],
        ], 422);
    }
}
