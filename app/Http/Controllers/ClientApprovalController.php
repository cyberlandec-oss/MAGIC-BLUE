<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ApprovalStatus;
use App\Models\Post;
use App\Models\PostApproval;
use App\Services\Posts\PostApprovalService;
use App\Support\ApprovalView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page a client opens from the private link. Holding the link is the only
 * credential, so it shows this one post and nothing else of the workspace.
 */
class ClientApprovalController extends Controller
{
    public function __construct(private readonly PostApprovalService $approvals) {}

    public function show(string $token): Response
    {
        $approval = $this->approvals->find($token);
        $post = $approval !== null ? $this->post($approval) : null;

        return Inertia::render('share/approval', [
            'token' => $token,
            'approval' => $post === null ? null : Context::scope(
                fn (): ?array => ApprovalView::forClient($post),
                ['workspace_id' => $post->workspace_id],
            ),
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $approval = $this->approvals->find($token);
        $post = $approval !== null ? $this->post($approval) : null;
        abort_if($approval === null || $post === null, 404);

        $validated = $request->validate([
            'decision' => ['required', Rule::in([ApprovalStatus::Approved->value, ApprovalStatus::ChangesRequested->value])],
            'name' => ['required', 'string', 'max:80'],
            'comment' => ['nullable', 'string', 'max:2000', 'required_if:decision,'.ApprovalStatus::ChangesRequested->value],
            'version' => ['required', 'string'],
        ], [
            'name.required' => __('Write your name.'),
            'comment.required_if' => __('Write what you would like to change.'),
        ]);

        $decision = Context::scope(
            fn () => $this->approvals->decide(
                $approval,
                ApprovalStatus::from($validated['decision']),
                $validated['name'],
                $validated['comment'] ?? null,
                $validated['version'],
            ),
            ['workspace_id' => $post->workspace_id],
        );

        if ($decision === null) {
            throw ValidationException::withMessages([
                'version' => __('The post changed while you were looking at it. Check it again before you answer.'),
            ]);
        }

        return to_route('approvals.show', $token);
    }

    private function post(PostApproval $approval): ?Post
    {
        return $approval->post()->withoutGlobalScopes()->whereNull('deleted_at')->first();
    }
}
