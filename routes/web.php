<?php

declare(strict_types=1);

use App\Http\Controllers\AboutPageController;
use App\Http\Controllers\AnalyticsEventController;
use App\Http\Controllers\ArtPieceController;
use App\Http\Controllers\ArtPieceImageController;
use App\Http\Controllers\AuditEntryController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ChatQuestionController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContactMessageController;
use App\Http\Controllers\FaqEntryController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\StripeWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', [GalleryController::class, 'index'])->name('home');
/*
 * /art/10 or /art/10/the-pieces-name: the number finds the piece, and any
 * other words redirect to its current ones.
 */
Route::get('art/{artPiece}/{slug?}', [GalleryController::class, 'show'])->name('gallery.show');
Route::get('about', [AboutPageController::class, 'show'])->name('about');
Route::get('contact', [ContactController::class, 'show'])->name('contact');
Route::post('chat', ChatController::class)
    ->middleware('throttle:chat')
    ->name('chat.ask');
Route::post('contact', [ContactController::class, 'store'])
    ->middleware('throttle:contact')
    ->name('contact.store');
Route::get('stats', [StatsController::class, 'show'])->name('stats');
// Analytics events from visitors' browsers (see AnalyticsEventController).
Route::post('events', [AnalyticsEventController::class, 'store'])
    ->middleware('throttle:events')
    ->name('events.store');
Route::post('art/{artPiece}/checkout', [CheckoutController::class, 'store'])
    ->middleware('throttle:checkout')
    ->name('checkout.store');
Route::get('checkout/complete', [CheckoutController::class, 'complete'])->name('checkout.complete');
Route::get('orders/{order}', [OrderController::class, 'show'])->middleware('signed')->name('orders.show');
Route::post('stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

/*
 * The admin pages, all under /admin (the login protects them, not the
 * address).
 */
Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::get('/', [ArtPieceController::class, 'index'])->name('dashboard');
    Route::post('art-pieces', [ArtPieceController::class, 'store'])->name('art-pieces.store');
    Route::get('art-pieces/{artPiece}', [ArtPieceController::class, 'show'])->name('art-pieces.show');
    Route::patch('art-pieces/{artPiece}', [ArtPieceController::class, 'update'])->name('art-pieces.update');
    Route::delete('art-pieces/{artPiece}', [ArtPieceController::class, 'destroy'])->name('art-pieces.destroy');
    Route::patch('art-pieces/{artPiece}/status', [ArtPieceController::class, 'updateStatus'])->name('art-pieces.status.update');
    Route::patch('art-pieces/{artPiece}/gallery-position', [ArtPieceController::class, 'updateGalleryPosition'])->name('art-pieces.gallery-position.update');
    Route::patch('art-pieces/{artPiece}/unranked-position', [ArtPieceController::class, 'updateUnrankedPosition'])->name('art-pieces.unranked-position.update');
    Route::post('art-pieces/{artPiece}/images', [ArtPieceImageController::class, 'store'])->name('art-pieces.images.store');
    // POST, not PUT: browsers can only send file uploads with POST.
    Route::post('art-pieces/{artPiece}/images/{image}/replace', [ArtPieceImageController::class, 'replace'])->scopeBindings()->name('art-pieces.images.replace');
    Route::post('art-pieces/{artPiece}/images/{image}/rotate', [ArtPieceImageController::class, 'rotate'])->scopeBindings()->name('art-pieces.images.rotate');
    Route::delete('art-pieces/{artPiece}/images/{image}', [ArtPieceImageController::class, 'destroy'])->scopeBindings()->name('art-pieces.images.destroy');
    Route::get('messages', [ContactMessageController::class, 'index'])->name('messages.index');
    Route::get('activity', [AuditEntryController::class, 'index'])->name('activity.index');
    Route::get('about', [AboutPageController::class, 'edit'])->name('about.edit');
    Route::put('about', [AboutPageController::class, 'update'])->name('about.update');
    Route::get('faq', [FaqEntryController::class, 'index'])->name('faq.index');
    Route::get('chat-questions', [ChatQuestionController::class, 'index'])->name('chat-questions.index');
    Route::get('faq/create', [FaqEntryController::class, 'create'])->name('faq.create');
    Route::post('faq', [FaqEntryController::class, 'store'])->name('faq.store');
    Route::get('faq/{faqEntry}/edit', [FaqEntryController::class, 'edit'])->name('faq.edit');
    Route::put('faq/{faqEntry}', [FaqEntryController::class, 'update'])->name('faq.update');
    Route::delete('faq/{faqEntry}', [FaqEntryController::class, 'destroy'])->name('faq.destroy');
    Route::post('stats/refresh', [StatsController::class, 'refresh'])
        ->middleware('throttle:analytics-refresh')
        ->name('stats.refresh');
    Route::get('sales', [SalesController::class, 'index'])->name('sales.index');
    Route::post('sales/{order}/ship', [SalesController::class, 'ship'])->name('sales.ship');
    Route::post('sales/{order}/refund', [SalesController::class, 'refund'])->name('sales.refund');
});

/*
 * The admin pages' addresses before /admin, kept working for bookmarks and
 * the phone home-screen icon (it opened /dashboard).
 */
Route::permanentRedirect('dashboard', '/admin');
Route::permanentRedirect('art-pieces/{artPiece}', '/admin/art-pieces/{artPiece}')->whereNumber('artPiece');
Route::permanentRedirect('messages', '/admin/messages');
Route::permanentRedirect('activity', '/admin/activity');
Route::permanentRedirect('about/edit', '/admin/about');
Route::permanentRedirect('sales', '/admin/sales');
Route::permanentRedirect('settings/{page?}', '/admin/settings/{page}');

require __DIR__.'/settings.php';
