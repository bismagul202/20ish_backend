<?php

namespace App\Services;

use App\Http\Controllers\CmsController;
use App\Http\Controllers\SiteConfigurationController;
use App\Models\BusinessEmail;
use App\Models\ContactSubmission;
use App\Models\Order;
use Illuminate\Support\Str;

class BusinessEmailService
{
    public const PRIVATE_MAILBOX = 'bisma@20ish.store';

    public const VARIABLES = ['name', 'reference', 'topic', 'total', 'status', 'details', 'courier', 'tracking', 'mailbox', 'category'];

    public static function settings(): array
    {
        return SiteConfigurationController::published('email-routing');
    }

    public static function publicAddresses(): array
    {
        $global = SiteConfigurationController::published('global');
        $addresses = config('business-email.mailboxes');
        foreach ($addresses as $key => $default) {
            $candidate = $global[$key.'_email'] ?? null;
            if (is_string($candidate) && self::allowed($candidate)) {
                $addresses[$key] = $candidate;
            }
        }

        return $addresses;
    }

    public static function allowed(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_EMAIL) !== false && strcasecmp($address, self::PRIVATE_MAILBOX) !== 0;
    }

    public static function configured(string $mailer): bool
    {
        $config = config('mail.mailers.'.$mailer, []);
        $expected = config('business-email.mailboxes')[$mailer] ?? null;

        return $expected && strcasecmp((string) ($config['username'] ?? ''), $expected) === 0
            && filled($config['password'] ?? null) && filled($config['host'] ?? null) && (int) ($config['port'] ?? 0) > 0
            && ($config['scheme'] ?? null) === 'smtps';
    }

    public static function partnershipNoticeRecipient(): string
    {
        return config('business-email.partnership_notice_recipient');
    }

    public static function deliveryEnabled(BusinessEmail $email): bool
    {
        return config('business-email.enabled') || in_array($email->only(['mailer', 'template', 'recipient']), self::enabledNoticeRoutes(), true);
    }

    public static function enabledNoticeRoutes(): array
    {
        $routes = [];
        if (config('business-email.partnership_notices_enabled')) {
            $routes[] = ['mailer' => 'partnerships', 'template' => 'partner-notice', 'recipient' => self::partnershipNoticeRecipient()];
        }
        if (config('business-email.support_notices_enabled')) {
            $routes[] = ['mailer' => 'support', 'template' => 'support-notice', 'recipient' => config('business-email.mailboxes.support')];
        }

        return $routes;
    }

    public static function template(string $key): array
    {
        return array_replace(self::defaults($key), SiteConfigurationController::published('email-tpl-'.$key));
    }

    public static function defaults(string $key): array
    {
        [, $subject, $heading, $body] = config('business-email.templates')[$key];

        return [
            'subject' => $subject, 'heading' => $heading, 'body' => $body,
            'logo' => null, 'cta_label' => null, 'cta_path' => null,
            'footer' => '20ISH • Good taste. Under £20.',
        ];
    }

    public static function render(array $template, array $variables): array
    {
        $replacements = [];
        foreach (self::VARIABLES as $name) {
            $replacements['{{'.$name.'}}'] = (string) ($variables[$name] ?? '');
        }
        foreach (['subject', 'heading', 'body', 'cta_label', 'footer'] as $field) {
            $template[$field] = strtr($template[$field] ?? '', $replacements);
        }
        $template['subject'] = Str::limit(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $template['subject']), 180, '');
        $template['body'] = Str::limit($template['body'], 12000);
        $template['heading'] = Str::limit($template['heading'], 180);
        $template['footer'] = Str::limit($template['footer'], 300);
        $template['cta_label'] = Str::limit($template['cta_label'], 80);
        $origin = rtrim(config('app.storefront_url'), '/');
        $template['cta_url'] = $template['cta_path'] ? $origin.$template['cta_path'] : null;
        $template['logo_url'] = $template['logo'] ? $origin.CmsController::imageUrl($template['logo']) : null;

        return $template;
    }

    public function enquiry(ContactSubmission $enquiry): void
    {
        $mailer = $enquiry->mailbox();
        $settings = self::settings();
        $reference = 'ENQ-'.$enquiry->id;
        $vars = ['name' => $enquiry->name, 'reference' => $reference, 'topic' => ContactSubmission::TOPICS[$enquiry->topic]];
        $prefix = $mailer === 'partnerships' ? 'partner' : 'support';
        $recipient = $mailer === 'partnerships' ? self::partnershipNoticeRecipient() : config('business-email.mailboxes.support');
        $notice = [...$vars, 'enquiry_email' => $enquiry->email, 'enquiry_message' => $enquiry->message];
        $this->record($reference.'-notice', $prefix.'-notice', $mailer, $recipient, $reference, $notice);
        if (! ($settings['disable_acknowledgements'] ?? false)) {
            $template = $enquiry->topic === 'returns' ? 'return-ack' : $prefix.'-ack';
            $this->record($reference.'-ack', $template, $mailer, $enquiry->email, $reference, $vars);
        }
    }

    public function order(Order $order, string $type, array $extra = []): void
    {
        $settings = self::settings();
        if (($settings['disable_order_updates'] ?? false) && in_array($type, ['status', 'shipping'], true)) {
            return;
        }
        $mailer = $settings['order_mailer'] ?? 'orders';
        $reference = $order->order_number;
        $suffix = match ($type) {
            'status' => '-'.$extra['transition'],
            'shipping' => '-'.$extra['shipment_id'],
            default => '',
        };
        if ($type === 'order-summary') {
            $extra['details'] = $order->items()->orderBy('id')->get()
                ->map(fn ($item) => $item->quantity.' × '.$item->product_name)->implode("\n");
        }
        $this->record($reference.'-'.$type.$suffix, $type, $mailer, $order->customer_email, $reference, [
            ...$extra, 'name' => $order->delivery_full_name, 'reference' => $reference,
            'total' => '£'.$order->total_amount, 'status' => $order->fulfillmentLabel(),
        ]);
    }

    public function record(string $event, string $template, string $mailer, string $recipient, ?string $reference, array $variables): ?BusinessEmail
    {
        if (! self::allowed($recipient)) {
            return null;
        }

        $sender = config('business-email.mailboxes')[$mailer];
        $message = self::render(self::template($template), ['mailbox' => $sender, ...$variables]);
        $enquiryRecipient = match ($template) {
            'partner-notice' => self::partnershipNoticeRecipient(),
            'support-notice' => config('business-email.mailboxes.support'),
            default => null,
        };
        if ($recipient === $enquiryRecipient && isset($variables['enquiry_email'], $variables['enquiry_message'])) {
            $message['enquiry_email'] = $variables['enquiry_email'];
            $message['enquiry_message'] = $variables['enquiry_message'];
        }
        if ($template === 'category-launch') {
            $origin = rtrim(config('app.storefront_url'), '/');
            $message['launch_subscription'] = $variables['launch_subscription'];
            $message['launch_token'] = $variables['launch_token'];
            $message['unsubscribe_url'] = $origin.'/api/category-launch/unsubscribe/'.$variables['launch_token'];
            if (! $message['cta_url'] || ! $message['cta_label']) {
                $message['cta_url'] = $origin.'/categories/'.rawurlencode($variables['category_slug']);
                $message['cta_label'] = 'Explore the range';
            }
        }
        $settings = self::settings();
        $reply = $settings['reply_to'][$mailer] ?? self::publicAddresses()[$mailer];
        $message['from_name'] = $settings['from_name'][$mailer] ?? config('business-email.from_name');
        $message['reply_to'] = self::allowed($reply) ? $reply : $sender;

        return BusinessEmail::query()->firstOrCreate(['event_key' => $event], [
            'template' => $template, 'mailer' => $mailer, 'sender' => $sender, 'recipient' => $recipient,
            'reference' => $reference, 'subject' => $message['subject'], 'content' => $message, 'status' => 'pending',
        ]);
    }
}
