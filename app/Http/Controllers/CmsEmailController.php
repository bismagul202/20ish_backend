<?php

namespace App\Http\Controllers;

use App\Models\BusinessEmail;
use App\Models\ContactSubmission;
use App\Services\BusinessEmailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

class CmsEmailController extends Controller
{
    public function index(Request $request): View
    {
        $q = $request->string('q')->trim()->limit(120)->toString();
        $status = $request->string('status')->toString();
        $mailer = $request->string('mailer')->toString();
        $boxes = config('business-email.mailboxes');
        $routing = BusinessEmailService::settings();
        $addresses = BusinessEmailService::publicAddresses();
        $version = $this->version('email-routing');
        $configured = array_map(BusinessEmailService::configured(...), array_keys($boxes));
        $configured = array_combine(array_keys($boxes), $configured);
        $counts = BusinessEmail::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $processed = BusinessEmail::query()->where('attempts', '>', 0)->count();
        $entries = BusinessEmail::query()
            ->when(in_array($status, BusinessEmail::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when(isset($boxes[$mailer]), fn ($query) => $query->where('mailer', $mailer))
            ->when($q !== '', fn ($query) => $query->where(fn ($query) => $query->whereLike('recipient', '%'.$q.'%')
                ->orWhereLike('subject', '%'.$q.'%')->orWhereLike('reference', '%'.$q.'%')))
            ->latest('id')->paginate(25)->withQueryString();
        $enquiry = ContactSubmission::query()->whereIn('topic', ['partnership', 'wholesale', 'stockist'])
            ->find($request->integer('enquiry'));

        return view('cms.email', compact('q', 'status', 'mailer', 'boxes', 'routing', 'addresses', 'version', 'configured', 'counts', 'processed', 'entries', 'enquiry') + [
            'testToken' => (string) Str::uuid(),
        ]);
    }

    public function routing(Request $request): RedirectResponse
    {
        $keys = array_keys(config('business-email.mailboxes'));
        $rules = [
            'revision' => ['required', 'integer', 'min:0'],
            'order_mailer' => ['required', Rule::in($keys)],
            'from_name' => ['sometimes', 'array:'.implode(',', $keys)],
            'reply_to' => ['sometimes', 'array:'.implode(',', $keys)],
            'disable_acknowledgements' => ['sometimes', 'boolean'],
            'disable_order_updates' => ['sometimes', 'boolean'],
        ];
        foreach ($keys as $key) {
            $rules['from_name.'.$key] = ['nullable', 'string', 'max:80', 'regex:/^[^\x00-\x1f\x7f]+$/uD'];
            $rules['reply_to.'.$key] = ['bail', 'nullable', 'string', 'email:rfc', 'max:254', $this->businessAddress()];
        }
        $data = $request->validate($rules);
        DB::transaction(function () use ($request, $data): void {
            SiteConfigurationController::assertVersion('email-routing', (int) $data['revision']);
            unset($data['revision']);
            SiteConfigurationController::record('email-routing', 'published', $data, $request);
        });

        return to_route('cms.email.index')->with('notice', 'Email routing preferences saved.');
    }

    public function editTemplate(string $template): View
    {
        $this->requireTemplate($template);
        $module = 'email-tpl-'.$template;
        $latest = SiteConfigurationController::history($module)->latest('id')->first();
        $defaults = BusinessEmailService::defaults($template);
        $values = $latest?->content ?? $defaults;
        $version = $latest?->id ?? 0;
        $published = $latest?->action === 'published';

        return view('cms.email-template', compact('template', 'values', 'defaults', 'version', 'published'));
    }

    public function saveTemplate(Request $request, string $template): RedirectResponse
    {
        $this->requireTemplate($template);
        $options = $request->validate(['revision' => ['required', 'integer', 'min:0'], 'intent' => ['required', Rule::in(['draft', 'publish', 'reset'])]]);
        $values = $options['intent'] === 'reset' ? BusinessEmailService::defaults($template) : $this->templateValues($request);
        DB::transaction(function () use ($request, $template, $options, $values): void {
            $module = 'email-tpl-'.$template;
            SiteConfigurationController::assertVersion($module, (int) $options['revision']);
            if ($values['logo'] ?? null) {
                $values['logo'] = CmsMediaController::libraryImage($values['logo']);
            }
            SiteConfigurationController::record($module, $options['intent'] === 'publish' ? 'published' : 'saved', $values, $request);
        });

        return to_route('cms.email.templates.edit', $template)->with('notice', $options['intent'] === 'publish' ? 'Template published.' : 'Template draft saved.');
    }

    public function preview(Request $request, string $template): Response
    {
        $this->requireTemplate($template);
        $values = $request->isMethod('post')
            ? $this->templateValues($request)
            : (SiteConfigurationController::history('email-tpl-'.$template)->latest('id')->first()?->content ?? BusinessEmailService::defaults($template));
        $messageData = BusinessEmailService::render($values, [
            'name' => 'Alex Taylor', 'reference' => '20ISH-EXAMPLE', 'topic' => 'General', 'total' => '£12.00',
            'status' => 'In progress', 'details' => 'Example quotation for a bulk stationery order.',
            'courier' => 'Example courier', 'tracking' => 'EXAMPLE-0001', 'mailbox' => 'orders@20ish.store',
            'category' => 'Handmade Studio',
        ]);

        return response()->view('mail.business', compact('messageData'))->header('Cache-Control', 'private, no-store');
    }

    public function test(Request $request, MailManager $manager, BusinessEmailService $email): RedirectResponse
    {
        $data = $request->validate([
            'mailer' => ['required', Rule::in(array_keys(config('business-email.mailboxes')))],
            'intent' => ['required', Rule::in(['connection', 'send'])],
            'recipient' => ['required_if:intent,send', 'nullable', 'email:rfc', 'max:254'],
            'confirm' => ['exclude_unless:intent,send', 'required', 'accepted'],
            'token' => ['required', 'uuid'],
        ]);
        $mailer = $data['mailer'];
        if (! BusinessEmailService::configured($mailer)) {
            throw ValidationException::withMessages(['mailer' => 'Complete the named SMTP configuration before testing.']);
        }
        if ($data['intent'] === 'connection') {
            try {
                $transport = $manager->createSymfonyTransport(config('mail.mailers.'.$mailer));
                if (! $transport instanceof SmtpTransport) {
                    throw new \RuntimeException;
                }
                $transport->start();
                $transport->stop();
            } catch (Throwable $error) {
                $message = in_array((int) $error->getCode(), [530, 534, 535], true)
                    ? 'SMTP authentication was rejected.' : 'The SMTP connection could not be verified.';
                throw ValidationException::withMessages(['mailer' => $message]);
            }

            return to_route('cms.email.index')->with('notice', 'SMTP connection verified. No message was sent.');
        }
        $recipient = strtolower($data['recipient']);
        if (! config('business-email.enabled') || ! BusinessEmailService::allowed($recipient)
            || ! in_array($recipient, array_map('strtolower', config('business-email.test_recipients')), true)) {
            throw ValidationException::withMessages(['recipient' => 'Enable business email and choose a recipient from the server-side test allowlist.']);
        }
        $email->record('test-'.$data['token'], 'test', $mailer, $recipient, null, []);

        return to_route('cms.email.index')->with('notice', 'Test message saved for the email queue.');
    }

    public function retry(Request $request, BusinessEmail $email): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'accepted']]);
        $updated = BusinessEmail::query()->whereKey($email->id)->whereIn('status', ['failed', 'needs_review'])
            ->where('attempts', '<', 5)->whereNotNull('content')
            ->update(['status' => 'pending', 'available_at' => now()->addMinute(), 'failure' => null]);
        abort_unless($updated, 409);

        return back()->with('notice', 'Email scheduled for retry.');
    }

    public function quote(Request $request, ContactSubmission $submission, BusinessEmailService $email): RedirectResponse
    {
        abort_unless($submission->mailbox() === 'partnerships', 404);
        $data = $request->validate(['details' => ['required', 'string', 'max:4000'], 'confirm' => ['required', 'accepted']]);
        $reference = 'ENQ-'.$submission->id;
        $record = $email->record($reference.'-quote-'.hash('sha256', $data['details']), 'quote', 'partnerships', $submission->email, $reference, [
            'name' => $submission->name, 'reference' => $reference, 'details' => $data['details'],
        ]);
        abort_unless($record, 422);

        return back()->with('notice', 'Quotation saved for the email queue.');
    }

    private function businessAddress(): \Closure
    {
        return function (string $field, string $address, \Closure $fail): void {
            if (! BusinessEmailService::allowed($address)) {
                $fail('Choose an address available for website email.');
            }
        };
    }

    private function templateValues(Request $request): array
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150', 'regex:/^[^\x00-\x1f\x7f]+$/uD'],
            'heading' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:8000'],
            'footer' => ['nullable', 'string', 'max:300'],
            'cta_label' => ['nullable', 'required_with:cta_path', 'string', 'max:80'],
            'cta_path' => ['nullable', 'required_with:cta_label', 'string', 'max:200', 'regex:~^/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]*$~D'],
            'logo' => ['nullable', 'string', 'regex:'.CmsMediaController::PICK_PATTERN, Rule::exists('media_details', 'path')],
        ]);
        foreach (['subject', 'heading', 'body', 'footer', 'cta_label'] as $key) {
            $text = $data[$key] ?? '';
            preg_match_all('/\{\{(.*?)\}\}/s', $text, $tokens);
            if (array_diff($tokens[1], BusinessEmailService::VARIABLES)) {
                throw ValidationException::withMessages([$key => 'Use only the listed template variables.']);
            }
        }

        return $data + ['logo' => null, 'cta_label' => null, 'cta_path' => null, 'footer' => null];
    }

    private function requireTemplate(string $template): void
    {
        abort_unless($template !== 'test' && array_key_exists($template, config('business-email.templates')), 404);
    }

    private function version(string $module): int
    {
        return (int) SiteConfigurationController::history($module)->latest('id')->value('id');
    }
}
