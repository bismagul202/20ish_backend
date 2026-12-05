<?php

namespace Tests\Feature;

use App\Http\Controllers\SiteConfigurationController;
use App\Jobs\SendBusinessEmail;
use App\Models\BusinessEmail;
use App\Models\ContactSubmission;
use App\Models\Role;
use App\Models\User;
use App\Services\BusinessEmailService;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\MailManager;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Tests\TestCase;

class BusinessEmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('CMS_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Set CMS_TEST_MYSQL=1 to use local MySQL with rollback.');
        }
        config(['database.default' => 'mysql', 'database.connections.mysql.database' => getenv('DB_DATABASE'), 'business-email.enabled' => false]);
        config(['business-email.partnership_notices_enabled' => false, 'business-email.support_notices_enabled' => false]);
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
    }

    public function test_contact_and_partner_enquiries_are_saved_before_mail_and_retry_once_per_submission(): void
    {
        Mail::fake();
        foreach ([
            ['general', 'support', 'support-ack'],
            ['returns', 'support', 'return-ack'],
            ['partnership', 'partnerships', 'partner-ack'],
            ['wholesale', 'partnerships', 'partner-ack'],
            ['stockist', 'partnerships', 'partner-ack'],
        ] as $index => [$topic, $mailer, $ack]) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.($index + 1)]);
            $data = [
                'name' => 'Example Name', 'email' => 'form-'.$topic.'@example.test', 'topic' => $topic,
                'message' => 'A private enquiry message.', 'submission_token' => (string) Str::uuid(),
            ];
            $this->postJson('/api/contact', $data)->assertCreated();
            if ($topic === 'general') {
                $this->postJson('/api/contact', $data)->assertCreated();
                $this->postJson('/api/contact', [...$data, 'message' => 'Changed enquiry'])->assertConflict();
            }
            $submission = ContactSubmission::query()->where('submission_token', $data['submission_token'])->sole();
            $entries = BusinessEmail::query()->where('reference', 'ENQ-'.$submission->id)->orderBy('id')->get();
            $this->assertCount(2, $entries);
            $this->assertSame([$mailer, $mailer], $entries->pluck('mailer')->all());
            $this->assertSame($mailer.'@20ish.store', $entries[0]->recipient);
            $this->assertSame($data['email'], $entries[1]->recipient);
            $this->assertSame($ack, $entries[1]->template);
            $this->assertArrayNotHasKey('enquiry_message', $entries[1]->content);
            $this->assertSame($submission->message, $entries[0]->content['enquiry_message']);
            $this->assertSame($submission->email, $entries[0]->content['enquiry_email']);
        }
        Mail::assertNothingOutgoing();
        $storefront = $this->getJson('/api/storefront')->assertOk();
        $storefront->assertJsonPath('businessEmails.orders', 'orders@20ish.store');
        $storefront->assertDontSee(BusinessEmailService::PRIVATE_MAILBOX);
    }

    public function test_staff_permissions_template_draft_publish_reset_and_quotation_deduplication(): void
    {
        Mail::fake();
        $contact = ContactSubmission::query()->create([
            'name' => 'Example <script>', 'email' => 'quotation@example.test', 'topic' => 'stockist', 'message' => 'Stockist request.',
        ]);
        $path = '/admin/email/templates/quote';
        $this->get('/admin/email')->assertRedirect();
        $this->actingAs($this->user('content-manager'))->get('/admin/email')->assertForbidden();
        $this->postJson('/admin/website/global', [
            'revision' => 0, 'intent' => 'publish', 'values' => ['hello_email' => 'redirect@example.test'],
        ])->assertUnprocessable();
        $this->actingAs($this->user('admin'));
        $this->get('/admin/email')->assertOk()->assertSee('SMTP accepted')->assertSee('Email templates');
        $this->get($path)->assertOk()->assertSee('Brand logo');
        $default = BusinessEmailService::template('quote')['subject'];
        $data = [
            'subject' => 'New quote {{reference}}', 'heading' => 'Quotation {{name}}', 'body' => '{{details}}',
            'revision' => $this->version('email-tpl-quote'),
        ];
        $this->post($path, [...$data, 'intent' => 'draft'])->assertRedirect($path);
        $this->assertSame($default, BusinessEmailService::template('quote')['subject']);
        $this->post($path.'/preview', $data)->assertOk()->assertSee('Quotation Alex Taylor');
        $this->post($path, [...$data, 'intent' => 'publish', 'revision' => $this->version('email-tpl-quote')])->assertRedirect($path);
        $this->assertSame($data['subject'], BusinessEmailService::template('quote')['subject']);
        $this->post($path, ['intent' => 'reset', 'revision' => $this->version('email-tpl-quote')])->assertRedirect($path);
        $this->assertSame($data['subject'], BusinessEmailService::template('quote')['subject']);

        $url = '/admin/email/quote/'.$contact->id;
        $details = ['details' => '<script>This is plain text.</script>', 'confirm' => true];
        $this->post($url, $details)->assertRedirect();
        $this->post($url, $details)->assertRedirect();
        $email = BusinessEmail::query()->where(['template' => 'quote', 'reference' => 'ENQ-'.$contact->id])->sole();
        $this->assertSame('partnerships@20ish.store', $email->sender);
        $this->assertSame($contact->email, $email->recipient);
        $this->assertSame('New quote ENQ-'.$contact->id, $email->subject);
        $html = view('mail.business', ['messageData' => $email->content])->render();
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        Mail::assertNothingOutgoing();
    }

    public function test_named_configuration_queue_and_local_mail_catcher(): void
    {
        Queue::fake();
        $email = app(BusinessEmailService::class)->record('queue-test-'.Str::uuid(), 'general-ack', 'hello', 'queue@example.test', 'TEST-QUEUE', [
            'name' => 'Queue Test', 'reference' => 'TEST-QUEUE',
        ]);
        $this->artisan('business-email:queue')->assertSuccessful();
        Queue::assertNothingPushed();

        foreach (config('business-email.mailboxes') as $mailbox => $address) {
            $this->assertSame('smtp', config('mail.mailers.'.$mailbox.'.transport'));
            $this->assertSame($address, config('mail.mailers.'.$mailbox.'.username'));
            config(['mail.mailers.'.$mailbox.'.password' => 'fixture-only']);
            $this->assertTrue(BusinessEmailService::configured($mailbox));
        }
        config(['business-email.enabled' => true, 'mail.mailers.hello.transport' => 'array']);
        $this->artisan('business-email:queue')->assertSuccessful();
        $this->artisan('business-email:queue')->assertSuccessful();
        Queue::assertPushedOn('business-email', SendBusinessEmail::class, fn (SendBusinessEmail $job) => $job->emailId === $email->id);
        $this->assertCount(1, Queue::pushed(SendBusinessEmail::class, fn ($job) => $job->emailId === $email->id));

        (new SendBusinessEmail($email->id))->handle();
        (new SendBusinessEmail($email->id))->handle();
        $this->assertSame('accepted', $email->fresh()->status);
        $this->assertNull($email->fresh()->content);
        $messages = Mail::mailer('hello')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $message = $messages->first()->getOriginalMessage();
        $this->assertSame('hello@20ish.store', $message->getFrom()[0]->getAddress());
        $this->assertSame('queue@example.test', $message->getTo()[0]->getAddress());

        config(['business-email.limits.hello.minute' => 1]);
        $throttled = app(BusinessEmailService::class)->record('throttle-'.Str::uuid(), 'general-ack', 'hello', 'another@example.test', null, []);
        $throttled->update(['status' => 'queued']);
        (new SendBusinessEmail($throttled->id))->handle();
        $this->assertSame('pending', $throttled->fresh()->status);
        $this->assertSame(0, $throttled->fresh()->attempts);
        $this->assertNotNull($throttled->fresh()->available_at);
    }

    public function test_cron_command_drains_the_database_queue_through_the_local_mail_catcher(): void
    {
        foreach (array_keys(config('business-email.mailboxes')) as $mailbox) {
            config(['mail.mailers.'.$mailbox.'.transport' => 'array', 'mail.mailers.'.$mailbox.'.password' => null]);
        }
        config(['business-email.enabled' => true, 'mail.mailers.hello.password' => 'fixture-only']);
        $email = app(BusinessEmailService::class)->record('worker-'.Str::uuid(), 'general-ack', 'hello', 'worker@example.test', null, []);

        $this->artisan('business-email:queue', ['--work' => true])->assertSuccessful();

        $this->assertSame('accepted', $email->fresh()->status);
        $this->assertNotNull($email->fresh()->accepted_at);
        $messages = Mail::mailer('hello')->getSymfonyTransport()->messages();
        $this->assertTrue($messages->contains(fn ($message) => $message->getOriginalMessage()->getTo()[0]->getAddress() === 'worker@example.test'));
    }

    public function test_enquiry_delivery_sends_internal_notices_without_customer_acknowledgements(): void
    {
        config([
            'business-email.partnership_notices_enabled' => true,
            'business-email.support_notices_enabled' => true,
            'mail.mailers.partnerships.transport' => 'array',
            'mail.mailers.partnerships.password' => 'fixture-only',
            'mail.mailers.support.transport' => 'array',
            'mail.mailers.support.password' => 'fixture-only',
        ]);

        $this->postJson('/api/contact', [
            'name' => 'Example Stockist',
            'email' => 'stockist@example.test',
            'topic' => 'stockist',
            'message' => "I would like to discuss stocking these products.\n<script>Plain text only</script>",
        ])->assertCreated();

        $submission = ContactSubmission::query()->where('email', 'stockist@example.test')->latest('id')->firstOrFail();
        $emails = BusinessEmail::query()->where('reference', 'ENQ-'.$submission->id)->get()->keyBy('template');
        $this->postJson('/api/contact', [
            'name' => 'Example Customer',
            'email' => 'customer@example.test',
            'topic' => 'product',
            'message' => 'Is this product available?',
        ])->assertCreated();
        $customer = ContactSubmission::query()->where('email', 'customer@example.test')->latest('id')->firstOrFail();
        $supportEmails = BusinessEmail::query()->where('reference', 'ENQ-'.$customer->id)->get()->keyBy('template');

        $this->artisan('business-email:queue', ['--work' => true])->assertSuccessful();

        $this->assertSame('accepted', $emails['partner-notice']->fresh()->status);
        $this->assertSame('pending', $emails['partner-ack']->fresh()->status);
        $this->assertSame('accepted', $supportEmails['support-notice']->fresh()->status);
        $this->assertSame('support@20ish.store', $supportEmails['support-notice']->recipient);
        $this->assertSame('pending', $supportEmails['support-ack']->fresh()->status);
        $supportMessages = Mail::mailer('support')->getSymfonyTransport()->messages();
        $supportMessage = $supportMessages->first(fn ($message) => $message->getOriginalMessage()->getSubject() === 'New support enquiry ENQ-'.$customer->id)->getOriginalMessage();
        $this->assertStringContainsString('Is this product available?', $supportMessage->getHtmlBody());
        $messages = Mail::mailer('partnerships')->getSymfonyTransport()->messages();
        $message = $messages->first(fn ($message) => $message->getOriginalMessage()->getSubject() === 'New partnership enquiry ENQ-'.$submission->id)->getOriginalMessage();
        $this->assertSame('partnerships@20ish.store', $message->getTo()[0]->getAddress());
        $this->assertStringContainsString('stockist@example.test', $message->getHtmlBody());
        $this->assertStringContainsString('&lt;script&gt;Plain text only&lt;/script&gt;', $message->getHtmlBody());
        $this->assertStringNotContainsString('<script>', $message->getHtmlBody());
        $this->assertStringContainsString('I would like to discuss stocking these products.', $message->getTextBody());
    }

    public function test_failure_is_sanitized_and_only_an_administrator_can_retry(): void
    {
        config(['business-email.enabled' => true, 'mail.mailers.support.password' => 'fixture-only']);
        $email = app(BusinessEmailService::class)->record('failure-'.Str::uuid(), 'support-ack', 'support', 'failure@example.test', null, []);
        $email->update(['status' => 'queued']);
        $mailer = Mockery::mock(Mailer::class);
        $pending = Mockery::mock(PendingMail::class);
        $mailer->shouldReceive('to')->once()->with('failure@example.test')->andReturn($pending);
        $pending->shouldReceive('send')->once()->andThrow(new TransportException('SECRET diagnostic content', 535));
        Mail::shouldReceive('mailer')->once()->with('support')->andReturn($mailer);
        (new SendBusinessEmail($email->id))->handle();
        $this->assertSame('failed', $email->fresh()->status);
        $this->assertSame('SMTP authentication was rejected.', $email->fresh()->failure);

        $retry = '/admin/email/logs/'.$email->id.'/retry';
        $this->actingAs($this->user('content-manager'))->postJson($retry, ['confirm' => true])->assertForbidden();
        $this->actingAs($this->user('admin'))->get('/admin/email')->assertOk()->assertDontSee('SECRET diagnostic content');
        $this->postJson($retry)->assertUnprocessable();
        $this->post($retry, ['confirm' => true])->assertRedirect();
        $this->assertSame('pending', $email->fresh()->status);
        $this->post($retry, ['confirm' => true])->assertConflict();

        $transport = Mockery::mock(SmtpTransport::class);
        $transport->shouldReceive('start')->once();
        $transport->shouldReceive('stop')->once();
        $manager = Mockery::mock(MailManager::class);
        $manager->shouldReceive('createSymfonyTransport')->once()->andReturn($transport);
        $this->app->instance(MailManager::class, $manager);
        $this->post('/admin/email/test', ['intent' => 'connection', 'mailer' => 'support', 'token' => (string) Str::uuid()])->assertRedirect();

        $test = ['intent' => 'send', 'mailer' => 'support', 'token' => (string) Str::uuid(), 'recipient' => 'test@example.test'];
        config(['business-email.test_recipients' => ['test@example.test']]);
        $this->postJson('/admin/email/test', $test)->assertUnprocessable();
        $this->postJson('/admin/email/test', [...$test, 'recipient' => 'outside@example.test', 'confirm' => true])->assertUnprocessable();
        $this->post('/admin/email/test', [...$test, 'confirm' => true])->assertRedirect();
        $this->assertDatabaseHas('business_emails', ['event_key' => 'test-'.$test['token'], 'recipient' => 'test@example.test', 'status' => 'pending']);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->firstOrCreate(['slug' => $role], ['name' => $role]));

        return $user;
    }

    private function version(string $module): int
    {
        return (int) SiteConfigurationController::history($module)->latest('id')->value('id');
    }
}
