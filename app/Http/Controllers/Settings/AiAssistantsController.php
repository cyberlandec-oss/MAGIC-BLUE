<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Enums\McpAccess;
use App\Http\Controllers\Controller;
use App\Models\McpGrantWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passport\Passport;

/**
 * AI assistants (Claude, ChatGPT…) the user connected through the MCP endpoint.
 */
class AiAssistantsController extends Controller
{
    public function index(Request $request): Response
    {
        $assistants = McpGrantWorkspace::query()
            ->where('user_id', $request->user()->id)
            // A connection lives as long as its refresh token, not the short-lived
            // access token.
            ->whereIn('access_token_id', Passport::refreshToken()->newQuery()
                ->where('revoked', false)
                ->where('expires_at', '>', now())
                ->select('access_token_id'))
            ->with('workspace')
            ->latest()
            ->get();

        $clientNames = Passport::client()->newQuery()
            ->whereKey($assistants->pluck('client_id')->unique())
            ->pluck('name', 'id');

        return Inertia::render('settings/ai-assistants', [
            'endpoint' => url('/mcp'),
            'accessLevels' => array_map(fn (McpAccess $access): array => [
                'value' => $access->value,
                'label' => $access->label(),
                'description' => $access->description(),
            ], McpAccess::cases()),
            'assistants' => $assistants->map(fn (McpGrantWorkspace $grant): array => [
                'id' => $grant->id,
                'name' => $clientNames[$grant->client_id] ?? __('Unknown app'),
                'workspace' => $grant->workspace->name,
                'access' => $grant->access->value,
                'connected_at' => $grant->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function update(Request $request, McpGrantWorkspace $grant): RedirectResponse
    {
        abort_unless($grant->user_id === $request->user()->id, 404);

        $grant->update($request->validate(['access' => ['required', Rule::enum(McpAccess::class)]]));

        return back()->with('success', __('Access updated.'));
    }

    public function destroy(Request $request, McpGrantWorkspace $grant): RedirectResponse
    {
        abort_unless($grant->user_id === $request->user()->id, 404);

        DB::transaction(function () use ($grant): void {
            Passport::token()->newQuery()->whereKey($grant->access_token_id)->update(['revoked' => true]);
            Passport::refreshToken()->newQuery()->where('access_token_id', $grant->access_token_id)->update(['revoked' => true]);
            $grant->delete();
        });

        return back()->with('success', __('Assistant disconnected.'));
    }
}
