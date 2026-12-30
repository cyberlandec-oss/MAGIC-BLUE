<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Posts\ShareService;
use App\Support\PublicPostView;
use Illuminate\Support\Facades\Context;
use Inertia\Inertia;
use Inertia\Response;

class PublicShareController extends Controller
{
    public function show(string $token, ShareService $shares): Response
    {
        $share = $shares->resolveActive($token);

        // Token proves authorization; bypass the workspace global scope for the
        // cross-workspace read. withoutGlobalScopes() removes the 'workspace'
        // named closure registered by HasWorkspaceScope.
        $post = $share?->post()->withoutGlobalScopes()->first();

        // A visitor signed in to another workspace must still see the accounts and
        // media, so load them inside the post's own workspace.
        $view = $post === null ? null : Context::scope(
            fn (): array => PublicPostView::make($post->load(['targets.account', 'media'])),
            ['workspace_id' => $post->workspace_id],
        );

        return Inertia::render('share/show', ['post' => $view]);
    }
}
