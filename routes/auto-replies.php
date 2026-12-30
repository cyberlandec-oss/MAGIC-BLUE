<?php

declare(strict_types=1);

use App\Http\Controllers\AutoReplyController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('auto-replies')->name('auto-replies.')->group(function (): void {
    Route::get('/', [AutoReplyController::class, 'index'])->name('index');
    Route::put('/', [AutoReplyController::class, 'update'])->name('update');
    Route::put('power', [AutoReplyController::class, 'power'])->name('power');
    Route::put('accounts/{account}', [AutoReplyController::class, 'account'])->whereUuid('account')->name('account');
    Route::post('preview', [AutoReplyController::class, 'preview'])->middleware('throttle:60,1')->name('preview');
    Route::post('starter', [AutoReplyController::class, 'starter'])->name('starter');
    Route::post('rules', [AutoReplyController::class, 'store'])->name('rules.store');
    Route::put('rules/{rule}', [AutoReplyController::class, 'updateRule'])->whereUuid('rule')->name('rules.update');
    Route::put('rules/{rule}/up', [AutoReplyController::class, 'moveUp'])->whereUuid('rule')->name('rules.up');
    Route::delete('rules/{rule}', [AutoReplyController::class, 'destroy'])->whereUuid('rule')->name('rules.destroy');
});
