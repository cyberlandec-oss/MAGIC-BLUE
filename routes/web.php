<?php

use App\Http\Controllers\ClientApprovalController;
use App\Http\Controllers\CommandSearchController;
use App\Http\Controllers\ContentAssistantUsageController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Gifs\GifBrowserController;
use App\Http\Controllers\LinkRedirectController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PublicShareController;
use App\Http\Controllers\WorkspaceMentionController;
use App\Http\Middleware\NoIndex;
use App\Services\Gifs\KlipyClient;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
})->name('home');

Route::get('terminos', fn (): View => view('legal.terms'))->name('legal.terms');
Route::get('privacidad', fn (): View => view('legal.privacy'))->name('legal.privacy');
Route::get('eliminar-datos', fn (): View => view('legal.data-deletion'))->name('legal.data-deletion');

Route::get('/share/{token}', [PublicShareController::class, 'show'])
    ->middleware([NoIndex::class, 'throttle:30,1'])
    ->name('share.show')
    ->where('token', '[A-Za-z0-9\-]+');

// No session or cookies: visitors of a short link only pass through.
Route::get('/l/{code}', LinkRedirectController::class)
    ->withoutMiddleware('web')
    ->name('links.redirect')
    ->where('code', '[A-Za-z0-9]+');

Route::middleware(NoIndex::class)->group(function (): void {
    Route::get('/approve/{token}', [ClientApprovalController::class, 'show'])
        ->middleware('throttle:30,1')
        ->name('approvals.show')
        ->where('token', '[A-Za-z0-9]+');
    Route::post('/approve/{token}', [ClientApprovalController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('approvals.store')
        ->where('token', '[A-Za-z0-9]+');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('workspace-mentions', [WorkspaceMentionController::class, 'store'])->name('workspace-mentions.store');
    Route::delete('workspace-mentions/{workspaceMention}', [WorkspaceMentionController::class, 'destroy'])->name('workspace-mentions.destroy');

    Route::middleware('config.enabled:assistant.enabled')->group(function (): void {
        Route::post('content-assistant/generations', [ContentAssistantUsageController::class, 'reserve'])->name('content-assistant.generations.reserve');
        Route::get('content-assistant/quota', [ContentAssistantUsageController::class, 'quota'])->name('content-assistant.quota');
        Route::post('content-assistant/generations/{generation}/complete', [ContentAssistantUsageController::class, 'complete'])->name('content-assistant.generations.complete');
        Route::post('content-assistant/generations/{generation}/accept', [ContentAssistantUsageController::class, 'accept'])->name('content-assistant.generations.accept');
        Route::post('content-assistant/generations/{generation}/release', [ContentAssistantUsageController::class, 'release'])->name('content-assistant.generations.release');
    });

    // Browsing is a proxied third-party read; throttle it like the media routes.
    // whereIn('catalog', ...) below is a route constraint, so Laravel evaluates it during
    // route matching, before the `auth` middleware above ever runs. An unknown catalog
    // therefore 404s even for a guest (rather than the 401 an authenticated-only guard would
    // produce). That's acceptable: the catalog list is already public (it ships in the client
    // bundle as GIF_CATALOGS), so the 404-vs-401 distinction doesn't leak anything new.
    Route::middleware(['gifs.enabled', 'throttle:120,1'])->group(function (): void {
        Route::get('gifs/{catalog}/recent', [GifBrowserController::class, 'recent'])
            ->name('gifs.recent')
            ->whereIn('catalog', KlipyClient::CATALOGS);
        Route::get('gifs/{catalog}', [GifBrowserController::class, 'index'])
            ->name('gifs.browse')
            ->whereIn('catalog', KlipyClient::CATALOGS);
    });
});

Route::middleware('auth')->group(function () {
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::delete('notifications', [NotificationController::class, 'destroyAll'])->name('notifications.destroy-all');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::delete('notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::get('command-search', CommandSearchController::class)
        ->middleware('throttle:60,1')
        ->name('command-search');
});

require __DIR__.'/workspace.php';
require __DIR__.'/auth.php';
require __DIR__.'/settings.php';
require __DIR__.'/accounts.php';
require __DIR__.'/posts.php';
require __DIR__.'/engagement.php';
require __DIR__.'/messaging.php';
require __DIR__.'/feedback.php';
require __DIR__.'/commercial.php';
require __DIR__.'/auto-replies.php';
require __DIR__.'/ads.php';
