<!doctype html>
<html lang="en-GB">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $messageData['subject'] }}</title></head>
<body style="margin:0;background:#faf7f2;color:#242424;font:16px/1.55 Arial,sans-serif">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#faf7f2">
        <tr><td align="center" style="padding:20px 12px">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#ffffff;text-align:left">
                <tr><td style="padding:20px 24px;background:#500d1b;color:#faf7f2;font:bold 24px Georgia,serif">
                    @if ($messageData['logo_url'])<img src="{{ $messageData['logo_url'] }}" alt="20ISH" width="96" style="display:block;max-width:100%;height:auto">@else 20ISH @endif
                </td></tr>
                <tr><td style="padding:24px">
                    <h1 style="margin:0 0 10px;color:#500d1b;font:normal 28px/1.2 Georgia,serif">{{ $messageData['heading'] }}</h1>
                    <p style="margin:0;overflow-wrap:anywhere">{!! nl2br(e($messageData['body'])) !!}</p>
                    @isset($messageData['enquiry_message'], $messageData['enquiry_email'])
                        <p style="margin:16px 0 0;overflow-wrap:anywhere"><strong>Email</strong><br>{{ $messageData['enquiry_email'] }}</p>
                        <p style="margin:16px 0 0;overflow-wrap:anywhere"><strong>Enquiry message</strong><br>{!! nl2br(e($messageData['enquiry_message'])) !!}</p>
                    @endisset
                    @if ($messageData['cta_url'] && $messageData['cta_label'])
                        <p style="margin:20px 0 0"><a href="{{ $messageData['cta_url'] }}" style="display:inline-block;background:#800020;color:#ffffff;padding:10px 16px;text-decoration:none;border-radius:3px">{{ $messageData['cta_label'] }}</a></p>
                    @endif
                </td></tr>
                <tr><td style="padding:16px 24px;background:#f4e5e8;color:#500d1b;font-size:13px">
                    {{ $messageData['footer'] }}
                    @isset($messageData['unsubscribe_url'])
                        <br><a href="{{ $messageData['unsubscribe_url'] }}" style="color:#500d1b">Unsubscribe from category launch updates</a>
                    @endisset
                </td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
