<?php

namespace App\Console\Commands;

use App\Jobs\SendBusinessEmail;
use App\Models\BusinessEmail;
use App\Services\BusinessEmailService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class QueueBusinessEmails extends Command
{
    protected $signature = 'business-email:queue {--work : Drain a bounded email batch after queuing}';

    protected $description = 'Move pending business emails to the database queue';

    public function handle(): int
    {
        if (! $this->option('work')) {
            return $this->enqueue();
        }
        $lock = Cache::lock('business-email:cron', 120);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            $status = $this->enqueue();
            if ($status !== self::SUCCESS || ! $this->deliveryEnabled()) {
                return $status;
            }

            return $this->call('queue:work', [
                'connection' => 'database', '--queue' => 'business-email', '--stop-when-empty' => true,
                '--max-time' => 45, '--max-jobs' => 5, '--timeout' => 40, '--tries' => 1, '--sleep' => 0,
            ]);
        } finally {
            $lock->release();
        }
    }

    private function enqueue(): int
    {
        BusinessEmail::query()->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))->update([
            'status' => 'needs_review',
            'failure' => 'The worker stopped. Check SMTP acceptance before retrying.',
        ]);
        DB::table('business_email_attempts')->where('attempted_at', '<', now()->subDays(2))->delete();

        if (! $this->deliveryEnabled()) {
            return self::SUCCESS;
        }

        $queueDatabase = config('queue.connections.database.connection') ?? config('database.default');
        if ($queueDatabase !== config('database.default')) {
            $this->error('The business-email outbox and queue require the same database connection.');

            return self::FAILURE;
        }
        $configured = array_values(array_filter(array_keys(config('business-email.mailboxes')), BusinessEmailService::configured(...)));
        $pending = BusinessEmail::query()->where('status', 'pending')->whereIn('mailer', $configured);
        if (! config('business-email.enabled')) {
            $pending->where(function ($query): void {
                foreach (BusinessEmailService::enabledNoticeRoutes() as $route) {
                    $query->orWhere(fn ($notice) => $notice->where($route));
                }
            });
        }
        $ids = $pending
            ->where(fn ($query) => $query->whereNull('available_at')->orWhere('available_at', '<=', now()))
            ->oldest('id')->limit(100)->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id): void {
                $claimed = BusinessEmail::query()->whereKey($id)->where('status', 'pending')
                    ->where(fn ($query) => $query->whereNull('available_at')->orWhere('available_at', '<=', now()))
                    ->update(['status' => 'queued']);
                if ($claimed) {
                    Queue::connection('database')->push(new SendBusinessEmail($id), '', 'business-email');
                }
            });
        }

        return self::SUCCESS;
    }

    private function deliveryEnabled(): bool
    {
        return config('business-email.enabled') || BusinessEmailService::enabledNoticeRoutes() !== [];
    }
}
