<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\TrackedLink;
use App\Services\Links\TrackedLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Sends the visitor of a short link to its page and counts the click.
 */
class LinkRedirectController extends Controller
{
    public function __invoke(Request $request, TrackedLinks $links, string $code): RedirectResponse
    {
        $link = TrackedLink::withoutGlobalScopes()->where('code', $code)->firstOrFail();

        // Counting must never keep the visitor from the page.
        rescue(fn () => $links->recordClick($link, $request));

        return redirect()->away($link->url)->withHeaders([
            // A stored answer would hide the next clicks.
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
