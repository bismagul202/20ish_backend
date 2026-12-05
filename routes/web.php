<?php

use App\Http\Controllers\CategoryLaunchController;
use App\Http\Controllers\CmsController;
use App\Http\Controllers\CmsEditorialController;
use App\Http\Controllers\CmsEmailController;
use App\Http\Controllers\CmsMediaController;
use App\Http\Controllers\CmsMetadataController;
use App\Http\Controllers\CmsOrderController;
use App\Http\Controllers\CmsPageIndexController;
use App\Http\Controllers\CmsSessionController;
use App\Http\Controllers\CmsStaffController;
use App\Http\Controllers\ContactSubmissionController;
use App\Http\Controllers\HomepageBuilderController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\PageBuilderController;
use App\Http\Controllers\RedirectManagerController;
use App\Http\Controllers\ReusableSectionController;
use App\Http\Controllers\SiteConfigurationController;
use App\Http\Controllers\StorefrontBuilderController;
use App\Http\Controllers\StorefrontCopyController;
use App\Http\Controllers\WebsiteProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/api/category-launch/unsubscribe/{token}', [CategoryLaunchController::class, 'unsubscribePage'])->where('token', '[a-f0-9]{64}')->name('category-launch.unsubscribe');
Route::post('/api/category-launch/unsubscribe/{token}', [CategoryLaunchController::class, 'unsubscribe'])->where('token', '[a-f0-9]{64}')->middleware('throttle:10,1')->name('category-launch.remove');

Route::prefix('admin')->group(function (): void {
    Route::get('/', [CmsController::class, 'dashboard'])->name('cms.index');
    Route::get('/login', fn () => to_route('cms.index'))->name('login');
    Route::post('/login', [CmsSessionController::class, 'store'])->middleware('throttle:6,1')->name('cms.login');
    Route::post('/logout', [CmsSessionController::class, 'destroy'])->middleware('auth')->name('cms.logout');

    Route::middleware(['auth', 'can:manage-cms'])->name('cms.')->group(function (): void {
        Route::middleware('can:manage-cms-orders')->group(function (): void {
            Route::get('/orders', [CmsOrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/{order}', [CmsOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
            Route::patch('/orders/{order}/status', [CmsOrderController::class, 'updateStatus'])->whereNumber('order')->name('orders.status');
            Route::post('/orders/{order}/cash-received', [CmsOrderController::class, 'cashReceived'])->whereNumber('order')->name('orders.cash');
            Route::post('/orders/{order}/email-summary', [CmsOrderController::class, 'emailSummary'])->whereNumber('order')->name('orders.email-summary');
            Route::post('/orders/{order}/shipments', [CmsOrderController::class, 'dispatchShipment'])->whereNumber('order')->name('orders.ship');
        });
        Route::get('/overview-data', [CmsController::class, 'overview'])->middleware('can:manage-cms-staff')->name('overview.data');
        Route::middleware('can:manage-cms-staff')->prefix('staff')->name('staff.')->group(function (): void {
            Route::get('/', [CmsStaffController::class, 'index'])->name('index');
            Route::post('/', [CmsStaffController::class, 'store'])->name('store');
            Route::delete('/{user}', [CmsStaffController::class, 'revoke'])->whereNumber('user')->name('revoke');
        });
        Route::middleware('can:manage-cms-staff')->prefix('email')->name('email.')->group(function (): void {
            Route::get('/', [CmsEmailController::class, 'index'])->name('index');
            Route::post('/routing', [CmsEmailController::class, 'routing'])->name('routing');
            Route::post('/test', [CmsEmailController::class, 'test'])->middleware('throttle:5,1')->name('test');
            Route::post('/logs/{email}/retry', [CmsEmailController::class, 'retry'])->whereNumber('email')->name('retry');
            Route::post('/quote/{submission}', [CmsEmailController::class, 'quote'])->whereNumber('submission')->name('quote');
            Route::post('/category-launch/{category}', [CategoryLaunchController::class, 'announce'])->whereNumber('category')->name('category-launch');
            Route::get('/templates/{template}', [CmsEmailController::class, 'editTemplate'])->name('templates.edit');
            Route::post('/templates/{template}', [CmsEmailController::class, 'saveTemplate'])->name('templates.save');
            Route::match(['get', 'post'], '/templates/{template}/preview', [CmsEmailController::class, 'preview'])->name('templates.preview');
        });
        Route::middleware('can:manage-cms-staff')->prefix('category-launch')->name('category-launch.')->group(function (): void {
            Route::get('/', [CategoryLaunchController::class, 'index'])->name('index');
            Route::get('/export', [CategoryLaunchController::class, 'export'])->name('export');
            Route::delete('/{subscriber}', [CategoryLaunchController::class, 'remove'])->whereNumber('subscriber')->name('remove');
        });

        Route::middleware('can:manage-cms-content')->group(function (): void {
            Route::get('/storefront-copy', [StorefrontCopyController::class, 'edit'])->name('copy');
            Route::post('/storefront-copy', [StorefrontCopyController::class, 'update'])->name('copy.update');
            Route::get('/contact-inbox', [ContactSubmissionController::class, 'index'])->name('contact.index');
            Route::get('/contact-inbox/{submission}', [ContactSubmissionController::class, 'show'])->whereNumber('submission')->name('contact.show');
            Route::get('/newsletter', [NewsletterController::class, 'index'])->name('newsletter.index');
            Route::get('/newsletter/export', [NewsletterController::class, 'export'])->name('newsletter.export');
            Route::prefix('page-builder')->name('builder.')->group(function (): void {
                Route::post('/preview/{slug}', [PageBuilderController::class, 'previewState'])->middleware('throttle:90,1')->name('preview-state');
                Route::get('/preview/{slug}', [PageBuilderController::class, 'preview'])->name('preview');
                Route::get('/{slug?}', [PageBuilderController::class, 'edit'])->name('edit');
                Route::post('/{slug?}', [PageBuilderController::class, 'update'])->name('update');
                Route::post('/{slug}/restore/{revision}', [PageBuilderController::class, 'restore'])->whereNumber('revision')->name('restore');
                Route::post('/{slug}/duplicate', [PageBuilderController::class, 'duplicate'])->name('duplicate');
            });
            Route::prefix('reusable-sections')->name('reusable.')->group(function (): void {
                Route::get('/', [ReusableSectionController::class, 'index'])->name('index');
                Route::get('/edit/{id?}', [ReusableSectionController::class, 'edit'])->whereUlid('id')->name('edit');
                Route::post('/edit/{id?}', [ReusableSectionController::class, 'save'])->whereUlid('id')->name('save');
                Route::post('/{id}/duplicate', [ReusableSectionController::class, 'duplicate'])->whereUlid('id')->name('duplicate');
                Route::post('/{id}/restore/{revision}', [ReusableSectionController::class, 'restore'])->whereUlid('id')->whereNumber('revision')->name('restore');
            });
            Route::get('/pages', [CmsPageIndexController::class, 'index'])->name('pages');
            Route::get('/pages/preview-data/{page:slug}', [CmsPageIndexController::class, 'preview'])->name('pages.preview');
            Route::prefix('editorial/{module}')->where(['module' => 'faqs|testimonials'])->name('editorial.')->group(function (): void {
                Route::get('/', [CmsEditorialController::class, 'index'])->name('index');
                Route::get('/edit/{id?}', [CmsEditorialController::class, 'edit'])->whereNumber('id')->name('edit');
                Route::post('/edit/{id?}', [CmsEditorialController::class, 'save'])->whereNumber('id')->name('save');
                Route::delete('/{id}', [CmsEditorialController::class, 'destroy'])->whereNumber('id')->name('destroy');
            });
            Route::get('/media', [CmsMediaController::class, 'index'])->name('media.index');
            Route::post('/media', [CmsMediaController::class, 'upload'])->name('media.upload');
            Route::post('/media/details', [CmsMediaController::class, 'update'])->name('media.update');
            Route::delete('/media', [CmsMediaController::class, 'destroy'])->name('media.destroy');
            Route::get('/seo', [CmsMetadataController::class, 'edit'])->name('metadata.edit');
            Route::post('/seo', [CmsMetadataController::class, 'update'])->name('metadata.update');
            Route::prefix('storefront-builder/{module}')->where(['module' => 'navigation|header|footer'])->name('website.builders.')->group(function (): void {
                Route::get('/', [StorefrontBuilderController::class, 'edit'])->name('edit');
                Route::post('/', [StorefrontBuilderController::class, 'update'])->name('update');
                Route::get('/preview-data', [StorefrontBuilderController::class, 'preview'])->name('preview');
                Route::post('/preview-data', [StorefrontBuilderController::class, 'previewState'])->middleware('throttle:90,1')->name('preview-state');
                Route::post('/restore/{revision}', [StorefrontBuilderController::class, 'restore'])->whereNumber('revision')->name('restore');
            });
            Route::get('/website/redirects', [RedirectManagerController::class, 'index'])->name('website.redirects');
            Route::post('/website/redirects', [RedirectManagerController::class, 'save'])->name('website.redirects.save');
            Route::delete('/website/redirects/{id}', [RedirectManagerController::class, 'remove'])->whereUuid('id')->name('website.redirects.remove');
            Route::get('/website/appearance/preview-data', [SiteConfigurationController::class, 'preview'])->name('website.configuration.preview');
            Route::post('/website/appearance/preview-data', [SiteConfigurationController::class, 'previewState'])->middleware('throttle:90,1')->name('website.configuration.preview-state');
            Route::prefix('website/{module}')->where(['module' => 'appearance|global'])->name('website.configuration.')->group(function (): void {
                Route::get('/', [SiteConfigurationController::class, 'edit'])->name('edit');
                Route::post('/', [SiteConfigurationController::class, 'save'])->name('save');
                Route::post('/restore/{revision}', [SiteConfigurationController::class, 'restore'])->whereNumber('revision')->name('restore');
            });
            Route::get('/website', [WebsiteProfileController::class, 'edit'])->name('website.edit');
            Route::post('/website', [WebsiteProfileController::class, 'update'])->name('website.update');
            Route::get('/website/preview-data', [WebsiteProfileController::class, 'preview'])->name('website.preview');
            Route::get('/homepage', [HomepageBuilderController::class, 'edit'])->name('homepage.edit');
            Route::post('/homepage', [HomepageBuilderController::class, 'update'])->name('homepage.update');
            Route::post('/homepage/restore/{revision}', [HomepageBuilderController::class, 'restore'])->whereNumber('revision')->name('homepage.restore');
            Route::post('/homepage/preview-data', [HomepageBuilderController::class, 'previewState'])->middleware('throttle:90,1')->name('homepage.preview-state');
            Route::get('/homepage/preview-data', [HomepageBuilderController::class, 'preview'])->name('homepage.preview');
        });
        Route::middleware('can:manage-cms-section,section')->group(function (): void {
            Route::get('/{section}', [CmsController::class, 'index'])
                ->whereIn('section', ['products', 'categories', 'banners'])->name('section');
            Route::get('/{section}/edit/{id?}', [CmsController::class, 'edit'])
                ->whereIn('section', array_keys(CmsController::SECTIONS))->whereNumber('id')->name('edit');
            Route::post('/{section}/edit/{id?}', [CmsController::class, 'save'])
                ->whereIn('section', array_keys(CmsController::SECTIONS))->whereNumber('id')->name('save');
            Route::get('/{section}/{id}/delete', [CmsController::class, 'confirmDelete'])
                ->whereIn('section', ['products', 'categories', 'pages'])->whereNumber('id')->name('confirm-delete');
            Route::delete('/{section}/{id}', [CmsController::class, 'destroy'])
                ->whereIn('section', ['products', 'categories', 'pages'])->whereNumber('id')->name('destroy');
            Route::post('/{section}/{id}/duplicate', [CmsController::class, 'duplicate'])
                ->whereIn('section', ['products', 'categories'])->whereNumber('id')->name('duplicate');
            Route::get('/{section}/{id}/seo', [CmsController::class, 'seo'])
                ->whereIn('section', ['products', 'categories'])->whereNumber('id')->name('seo');
            Route::patch('/{section}/{id}/seo', [CmsController::class, 'saveSeo'])
                ->whereIn('section', ['products', 'categories'])->whereNumber('id')->name('seo.save');
        });
        Route::middleware('can:manage-cms-products')->group(function (): void {
            Route::post('/products/bulk', [CmsController::class, 'bulkProducts'])->name('products.bulk');
            Route::post('/products/{product}/variants/{variant?}', [CmsController::class, 'variant'])
                ->whereNumber(['product', 'variant'])->name('variant');
            Route::post('/products/{product}/images/{image}/{action}', [CmsController::class, 'image'])
                ->whereNumber(['product', 'image'])->whereIn('action', ['primary', 'remove'])->name('image');
        });
    });
});
