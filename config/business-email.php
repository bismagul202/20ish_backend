<?php

return [
    'enabled' => env('MAIL_BUSINESS_ENABLED', false),
    'partnership_notice_recipient' => env('MAIL_PARTNERSHIP_NOTICE_RECIPIENT', 'partnerships@20ish.store'),
    'partnership_notices_enabled' => env('MAIL_PARTNERSHIP_NOTICES_ENABLED', false),
    'support_notices_enabled' => env('MAIL_SUPPORT_NOTICES_ENABLED', false),
    'test_recipients' => array_filter(array_map('trim', explode(',', (string) env('MAIL_BUSINESS_TEST_RECIPIENTS', '')))),
    'mailboxes' => [
        'hello' => 'hello@20ish.store',
        'support' => 'support@20ish.store',
        'orders' => 'orders@20ish.store',
        'partnerships' => 'partnerships@20ish.store',
    ],
    'from_name' => env('MAIL_BUSINESS_FROM_NAME', '20ISH'),
    'limits' => collect(['hello', 'support', 'orders', 'partnerships'])->mapWithKeys(function (string $name): array {
        $prefix = 'MAIL_'.strtoupper($name).'_';

        return [$name => [
            'minute' => max(1, (int) env($prefix.'LIMIT_PER_MINUTE', 5)),
            'day' => max(1, (int) env($prefix.'LIMIT_PER_DAY', 100)),
        ]];
    })->all(),
    'templates' => [
        'general-notice' => ['General enquiry notification', 'New enquiry {{reference}}', 'New website enquiry', '{{name}} submitted a {{topic}} enquiry. Open the CMS inbox to read it.'],
        'general-ack' => ['General enquiry acknowledgement', 'We received your enquiry', 'Thanks for getting in touch', 'Hello {{name}}, we received enquiry {{reference}} and will reply as soon as we can.'],
        'support-notice' => ['Customer support notification', 'New support enquiry {{reference}}', 'New support enquiry', '{{name}} submitted a {{topic}} enquiry.'],
        'support-ack' => ['Customer support acknowledgement', 'We received your support request', 'Your request is with our support team', 'Hello {{name}}, your reference is {{reference}}. Our support team will be in touch.'],
        'partner-notice' => ['Partnership enquiry notification', 'New partnership enquiry {{reference}}', 'New partnership enquiry', '{{name}} submitted a {{topic}} enquiry.'],
        'partner-ack' => ['Partnership enquiry acknowledgement', 'We received your partnership enquiry', 'Thanks for reaching out', 'Hello {{name}}, we received enquiry {{reference}}. Our partnerships team will be in touch.'],
        'category-launch' => ['Category launch announcement', '{{category}} has arrived at 20ISH', '{{category}} is now available', 'You asked to hear when {{category}} launched. Explore the range at 20ISH.'],
        'quote' => ['Wholesale quotation', 'Your 20ISH quotation {{reference}}', 'Your quotation', "Hello {{name}},\n\n{{details}}"],
        'order' => ['Order confirmation', 'Order {{reference}} confirmed', 'Thanks for your order', 'Hello {{name}}, your order {{reference}} is confirmed. The total is {{total}}.'],
        'order-summary' => ['Order summary document', 'Order summary for {{reference}}', 'Your order summary', 'Hello {{name}},

{{details}}

Order total {{total}}.'],
        'payment' => ['Payment confirmation', 'Payment received for {{reference}}', 'Payment received', 'Hello {{name}}, we received your payment of {{total}} for order {{reference}}.'],
        'status' => ['Order status update', 'Update on order {{reference}}', 'Your order status', 'Hello {{name}}, order {{reference}} is now {{status}}.'],
        'shipping' => ['Shipping notification', 'Order {{reference}} has shipped', 'Your order is on its way', 'Hello {{name}}, {{courier}} has your order {{reference}}. Tracking reference {{tracking}}.'],
        'return-ack' => ['Return and refund acknowledgement', 'We received your return or refund request', 'Your request is with our support team', 'Hello {{name}}, your reference is {{reference}}. We will contact you about the next steps.'],
        'test' => ['SMTP test', '20ISH SMTP test', 'Mailbox connection test', 'This is an administrator-approved test of {{mailbox}}.'],
    ],
];
