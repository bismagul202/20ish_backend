<?php

use App\Http\Controllers\CategoryLaunchController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ContactSubmissionController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\StorefrontController;
use App\Http\Controllers\WebsiteProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok']))
    ->name('health');
Route::get('/availability', [WebsiteProfileController::class, 'availability'])->name('storefront.availability');
Route::get('/storefront', StorefrontController::class)->name('storefront');
Route::get('/media/{file}', [StorefrontController::class, 'media'])
    ->where('file', '[A-Za-z0-9]{40}\.(?:jpe?g|png|webp|ico)')
    ->name('cms.media');

Route::post('/newsletter', [NewsletterController::class, 'subscribe'])->middleware('throttle:5,1')->name('newsletter.subscribe');
Route::post('/categories/{category:slug}/notify', [CategoryLaunchController::class, 'subscribe'])->middleware('throttle:5,1')->name('category-launch.subscribe');

Route::post('/contact', [ContactSubmissionController::class, 'store'])->middleware('throttle:5,1')->name('contact.store');

Route::get('/checkout', [CheckoutController::class, 'options']);
Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1');
Route::get('/checkout/{token}', [CheckoutController::class, 'show'])->whereUuid('token')->middleware('throttle:90,1');
Route::post('/checkout/{token}/cancel', [CheckoutController::class, 'cancel'])->whereUuid('token')->middleware('throttle:10,1');
Route::post('/payments/stripe/webhook', [CheckoutController::class, 'webhook']);
