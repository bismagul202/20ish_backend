{!! $messageData['heading'] !!}

{!! $messageData['body'] !!}

@isset($messageData['enquiry_message'], $messageData['enquiry_email'])
Email: {!! $messageData['enquiry_email'] !!}

Enquiry message
{!! $messageData['enquiry_message'] !!}

@endisset
@if ($messageData['cta_url'] && $messageData['cta_label'])
{!! $messageData['cta_label'] !!} {!! $messageData['cta_url'] !!}

@endif
{!! $messageData['footer'] !!}
@isset($messageData['unsubscribe_url'])

Unsubscribe from category launch updates: {!! $messageData['unsubscribe_url'] !!}
@endisset
