<?php

namespace App\Http\Controllers;

use App\Models\NewsletterSubscriber;
use App\Models\WebsiteProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NewsletterController extends Controller
{
    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:254']]);
        WebsiteProfile::assertStorefrontAvailable();
        $email = mb_strtolower(trim($data['email']));
        $subscriber = NewsletterSubscriber::query()->firstOrCreate(['email' => $email], [
            'subscribed_at' => now(),
        ]);
        NewsletterSubscriber::query()->whereKey($subscriber->id)->where('status', 'unsubscribed')->update([
            'status' => 'subscribed', 'subscribed_at' => now(), 'unsubscribed_at' => null,
        ]);

        return response()->json(['subscribed' => true]);
    }

    public function index(Request $request): View
    {
        $search = $request->string('q')->trim()->limit(100)->toString();
        $subscribers = $this->subscribers($search)->latest('id')->paginate(25)->withQueryString();

        return view('cms.newsletter', compact('subscribers', 'search'));
    }

    public function export(Request $request): StreamedResponse
    {
        $search = $request->string('q')->trim()->limit(100)->toString();

        return response()->streamDownload(function () use ($search): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, ['Email', 'Status', 'Subscribed (UTC)'], escape: '');
            foreach ($this->subscribers($search)->lazyById() as $subscriber) {
                $email = preg_match('/^[=+@-]/', $subscriber->email) ? "'".$subscriber->email : $subscriber->email;
                fputcsv($stream, [$email, $subscriber->status, $subscriber->subscribed_at?->toIso8601String()], escape: '');
            }
            fclose($stream);
        }, '20ish-newsletter.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    private function subscribers(string $search): Builder
    {
        return NewsletterSubscriber::query()
            ->when($search !== '', fn (Builder $query): Builder => $query->whereLike('email', '%'.$search.'%'));
    }
}
