<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\CategoryLaunchSubscription;
use App\Models\WebsiteProfile;
use App\Services\BusinessEmailService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CategoryLaunchController extends Controller
{
    public function subscribe(Request $request, Category $category): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'consent' => ['accepted'],
            'website' => ['prohibited'],
        ]);
        WebsiteProfile::assertStorefrontAvailable();

        $token = DB::transaction(function () use ($category, $data): ?string {
            $category = Category::query()->lockForUpdate()->findOrFail($category->id);
            abort_unless($category->notify_enabled && Category::upcomingCategories(Category::visibleCategories())->contains($category), 404);
            $subscriber = $category->launchSubscriptions()->firstOrCreate([
                'email' => mb_strtolower(trim($data['email'])),
            ], ['token' => bin2hex(random_bytes(32)), 'consented_at' => now()]);
            if ($subscriber->unsubscribed_at !== null) {
                $subscriber->update(['token' => bin2hex(random_bytes(32)), 'consented_at' => now(), 'unsubscribed_at' => null]);

                return $subscriber->token;
            }

            return $subscriber->wasRecentlyCreated ? $subscriber->token : null;
        }, 3);

        return response()->json([
            'subscribed' => true,
            'manageUrl' => $token ? '/api/category-launch/unsubscribe/'.$token : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function unsubscribePage(string $token): Response
    {
        $subscriber = CategoryLaunchSubscription::query()->where('token', $token)->firstOrFail();

        return response()->view('launch-unsubscribe', compact('subscriber'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function unsubscribe(string $token): RedirectResponse
    {
        CategoryLaunchSubscription::query()->where('token', $token)->firstOrFail();
        CategoryLaunchSubscription::query()->where('token', $token)->whereNull('unsubscribed_at')->update(['unsubscribed_at' => now()]);

        return redirect('/api/category-launch/unsubscribe/'.$token);
    }

    public function index(Request $request): View
    {
        $categoryId = $request->integer('category') ?: null;
        $categories = Category::query()->withCount([
            'launchSubscriptions as subscribed_count' => fn (Builder $query) => $query->whereNull('unsubscribed_at'),
        ])->orderBy('name')->get();
        $activeCategories = Category::visibleCategories()->modelKeys();
        $subscribers = $this->subscribers($categoryId)->with('category')->latest('id')->paginate(25)->withQueryString();

        return view('cms.category-launch', compact('categoryId', 'categories', 'subscribers', 'activeCategories'));
    }

    public function export(Request $request): StreamedResponse
    {
        $categoryId = $request->integer('category') ?: null;

        return response()->streamDownload(function () use ($categoryId): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, ['Category', 'Email', 'Consent recorded (UTC)', 'Unsubscribed (UTC)'], escape: '');
            foreach ($this->subscribers($categoryId)->with('category')->lazyById() as $subscriber) {
                $cells = [$subscriber->category?->name ?? '', $subscriber->email];
                $cells = array_map(fn (string $cell): string => preg_match('/^\s*[=+@-]|^[\t\r\n]/u', $cell) ? "'".$cell : $cell, $cells);
                fputcsv($stream, [...$cells, $subscriber->consented_at->toIso8601String(), $subscriber->unsubscribed_at?->toIso8601String()], escape: '');
            }
            fclose($stream);
        }, '20ish-category-launch.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    public function remove(CategoryLaunchSubscription $subscriber): RedirectResponse
    {
        CategoryLaunchSubscription::query()->whereKey($subscriber->id)->whereNull('unsubscribed_at')->update(['unsubscribed_at' => now()]);

        return back()->with('notice', 'Subscription cancelled.');
    }

    public function announce(Request $request, Category $category, BusinessEmailService $email): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']]);
        $count = DB::transaction(function () use ($category, $email): int {
            $category = Category::query()->lockForUpdate()->findOrFail($category->id);
            abort_unless(Category::visibleCategories()->contains($category), 409, 'Make the category active and visible before approving a launch announcement.');

            $count = 0;
            foreach ($category->launchSubscriptions()->whereNull('unsubscribed_at')->lazyById() as $subscriber) {
                $record = $email->record(
                    'category-launch-'.$subscriber->id.'-'.hash('sha256', $subscriber->token),
                    'category-launch', 'hello', $subscriber->email, 'CAT-'.$category->id,
                    ['category' => $category->name, 'launch_subscription' => $subscriber->id, 'launch_token' => $subscriber->token, 'category_slug' => $category->slug],
                );
                $count += (int) ($record?->wasRecentlyCreated ?? false);
            }

            return $count;
        }, 3);

        return back()->with('notice', "$count launch announcements added to the Email Management outbox.");
    }

    private function subscribers(?int $categoryId): Builder
    {
        return CategoryLaunchSubscription::query()->when($categoryId, fn (Builder $query) => $query->where('category_id', $categoryId));
    }
}
