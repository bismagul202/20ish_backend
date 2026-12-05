<?php

namespace App\Jobs;

use App\Mail\BusinessMessage;
use App\Models\BusinessEmail;
use App\Models\Category;
use App\Models\CategoryLaunchSubscription;
use App\Models\WebsiteProfile;
use App\Services\BusinessEmailService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

class SendBusinessEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 40;

    public function __construct(public readonly int $emailId) {}

    public function handle(): void
    {
        $email = $this->claim();
        if (! $email) {
            return;
        }

        try {
            $message = new BusinessMessage($email->sender, $email->content);
            $receipt = Mail::mailer($email->mailer)->to($email->recipient)->send($message);
            $email->update($receipt ? [
                'status' => 'accepted', 'accepted_at' => now(), 'failure' => null, 'content' => null,
            ] : [
                'status' => 'failed', 'failure' => 'The mailer did not accept the message.',
            ]);
        } catch (TransportExceptionInterface $error) {
            $code = (int) $error->getCode();
            $rejected = $code >= 400 && $code <= 599;
            $email->update([
                'status' => $rejected ? 'failed' : 'needs_review',
                'failure' => match (true) {
                    in_array($code, [530, 534, 535], true) => 'SMTP authentication was rejected.',
                    $rejected => 'SMTP rejected the message.',
                    default => 'SMTP acceptance could not be verified.',
                },
            ]);
        } catch (Throwable) {
            $email->update(['status' => 'needs_review', 'failure' => 'Acceptance could not be verified. Check the mailbox before retrying.']);
        }
    }

    private function claim(): ?BusinessEmail
    {
        return DB::transaction(function (): ?BusinessEmail {
            WebsiteProfile::query()->lockForUpdate()->findOrFail(1);
            $email = BusinessEmail::query()->lockForUpdate()->find($this->emailId);
            if (! $email || $email->status !== 'queued') {
                return null;
            }
            if (! BusinessEmailService::deliveryEnabled($email) || ! BusinessEmailService::configured($email->mailer)) {
                $email->update(['status' => 'pending', 'available_at' => now()->addMinutes(5)]);

                return null;
            }
            if ($email->template === 'category-launch') {
                $subscriber = CategoryLaunchSubscription::query()
                    ->whereKey($email->content['launch_subscription'])
                    ->where('token', $email->content['launch_token'])
                    ->where('email', $email->recipient)
                    ->whereNull('unsubscribed_at')
                    ->lockForUpdate()->first();
                if (! $subscriber || ! Category::visibleCategories()->contains('id', $subscriber->category_id)) {
                    $email->update(['status' => 'cancelled', 'failure' => 'The subscription or category is no longer eligible.', 'content' => null]);

                    return null;
                }
            }
            $now = now();
            $limits = config('business-email.limits')[$email->mailer];
            $attempts = DB::table('business_email_attempts')->where('mailer', $email->mailer);
            $day = (clone $attempts)->where('attempted_at', '>', $now->copy()->subDay())->count();
            $minute = $attempts->where('attempted_at', '>', $now->copy()->subMinute())->count();
            if ($day >= $limits['day'] || $minute >= $limits['minute']) {
                $email->update([
                    'status' => 'pending',
                    'available_at' => $day >= $limits['day'] ? $now->copy()->addHour() : $now->copy()->addMinute(),
                ]);

                return null;
            }

            DB::table('business_email_attempts')->insert(['mailer' => $email->mailer, 'attempted_at' => $now]);
            $email->update(['status' => 'sending', 'attempts' => $email->attempts + 1, 'failure' => null]);

            return $email;
        });
    }

    public function failed(?Throwable $exception): void
    {
        BusinessEmail::query()->whereKey($this->emailId)->whereIn('status', ['sending', 'queued'])->update([
            'status' => 'needs_review',
            'failure' => 'The worker stopped. Check SMTP acceptance before retrying.',
        ]);
    }
}
