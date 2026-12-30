<?php

declare(strict_types=1);

namespace App\Http\Controllers\Posts;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\User;
use App\Services\Posts\PostApprovalService;
use App\Services\Posts\PublishPrecheck;
use App\Support\ApprovalView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The team's side of client approval: send a post, follow it, remove the need.
 */
class PostApprovalController extends Controller
{
    public function __construct(private readonly PostApprovalService $approvals) {}

    public function show(Request $request, Post $post): JsonResponse
    {
        abort_unless($request->user()->can('update', $post), 403);

        return response()->json($this->view($request->user(), $post));
    }

    public function store(Request $request, Post $post, PublishPrecheck $precheck): JsonResponse
    {
        abort_unless($request->user()->can('update', $post), 403);

        $validated = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        if (($problem = $this->approvals->problem($post, $precheck)) !== null) {
            return response()->json(['message' => $problem, 'errors' => ['post' => [$problem]]], 422);
        }

        $this->approvals->request($post, $request->user(), $validated['note'] ?? null);

        return response()->json($this->view($request->user(), $post));
    }

    public function destroy(Request $request, Post $post): JsonResponse
    {
        abort_unless($request->user()->can('waiveApproval', $post), 403);

        if ($post->approval !== null) {
            $this->approvals->cancel($post->approval);
        }

        return response()->json($this->view($request->user(), $post));
    }

    /**
     * @return array<string, mixed>
     */
    private function view(User $user, Post $post): array
    {
        return [
            ...ApprovalView::forTeam($post->fresh()),
            'can_waive' => $user->can('waiveApproval', $post),
        ];
    }
}
