@extends('cms.layout')
@section('title', 'Email management')
@section('content')
    <header class="dashboard-heading">
        <div><h1>Email management</h1><p>Business mailboxes, templates and SMTP activity.</p></div>
        <div class="photo-actions">
            <a class="button quiet" href="{{ route('cms.category-launch.index') }}">Category launch subscribers</a>
            <a class="button quiet" href="{{ route('cms.website.configuration.edit', 'global') }}#business-email">Business email addresses</a>
        </div>
    </header>
    <section class="panel">
        <h2>Overview</h2>
        <p>Delivery is {{ config('business-email.enabled') ? 'enabled' : 'paused' }}. SMTP acceptance records the mail server accepting a message.</p>
        <div class="scroll">
            <table>
                <thead><tr><th scope="col">Total emails</th><th scope="col">Processed</th><th scope="col">SMTP accepted</th><th scope="col">Pending</th><th scope="col">Failed</th><th scope="col">Needs review</th></tr></thead>
                <tbody><tr><td>{{ $counts->sum() }}</td><td>{{ $processed }}</td><td>{{ $counts['accepted'] ?? 0 }}</td><td>{{ ($counts['pending'] ?? 0) + ($counts['queued'] ?? 0) + ($counts['sending'] ?? 0) }}</td><td>{{ $counts['failed'] ?? 0 }}</td><td>{{ $counts['needs_review'] ?? 0 }}</td></tr></tbody>
            </table>
        </div>
    </section>
    <details class="panel">
        <summary><strong>Routing and sender settings</strong></summary>
        <form method="post" action="{{ route('cms.email.routing') }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $version }}">
            <div class="fields">
                @foreach ($boxes as $key => $address)
                    <fieldset>
                        <legend>{{ $address }} · {{ $configured[$key] ? 'Configured' : 'Configuration incomplete' }}</legend>
                        <p>Default inbox <strong>{{ $addresses[$key] }}</strong></p>
                        <label>Sender display name <input name="from_name[{{ $key }}]" maxlength="80" value="{{ old('from_name.'.$key, $routing['from_name'][$key] ?? '') }}" placeholder="{{ config('business-email.from_name') }}"></label>
                        <label>Reply-to address <input type="email" name="reply_to[{{ $key }}]" maxlength="254" value="{{ old('reply_to.'.$key, $routing['reply_to'][$key] ?? '') }}" placeholder="{{ $addresses[$key] }}"></label>
                    </fieldset>
                @endforeach
                <label>Order notification mailer <select name="order_mailer">
                    @foreach ($boxes as $key => $address)<option value="{{ $key }}" @selected(old('order_mailer', $routing['order_mailer'] ?? 'orders') === $key)>{{ $address }}</option>@endforeach
                </select></label>
                <div class="checks">
                    <label><input type="checkbox" name="disable_acknowledgements" value="1" @checked(old('disable_acknowledgements', $routing['disable_acknowledgements'] ?? false))> Pause enquiry acknowledgements</label>
                    <label><input type="checkbox" name="disable_order_updates" value="1" @checked(old('disable_order_updates', $routing['disable_order_updates'] ?? false))> Pause order status and shipping emails</label>
                </div>
            </div>
            <button class="save">Save email routing</button>
        </form>
    </details>
    <details class="panel">
        <summary><strong>SMTP testing</strong></summary>
        <form method="post" action="{{ route('cms.email.test') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $testToken }}">
            <div class="fields">
                <label>Mailbox <select name="mailer">@foreach ($boxes as $key => $address)<option value="{{ $key }}">{{ $address }} · {{ $configured[$key] ? 'Configured' : 'Incomplete' }}</option>@endforeach</select></label>
                <label>Authorized test recipient <input type="email" name="recipient" maxlength="254"></label>
                <label><input type="checkbox" name="confirm" value="1"> I authorize a test email to this allowlisted recipient.</label>
            </div>
            <div class="photo-actions">
                <button class="quiet" name="intent" value="connection">Test SMTP connectivity</button>
                <button name="intent" value="send">Queue confirmed test email</button>
            </div>
        </form>
    </details>
    @if ($enquiry)
        <section class="panel" id="quotation">
            <h2>Quotation for ENQ-{{ $enquiry->id }}</h2>
            <p>{{ $enquiry->email }}</p>
            <form method="post" action="{{ route('cms.email.quote', $enquiry) }}">
                @csrf
                <label>Quotation details <textarea name="details" maxlength="4000" rows="6" required>{{ old('details') }}</textarea></label>
                <label><input type="checkbox" name="confirm" value="1" required> Approve this quotation for the email queue.</label>
                <button class="save">Queue quotation</button>
            </form>
        </section>
    @endif
    <details class="panel">
        <summary><strong>Email templates</strong></summary>
        <ul>
            @foreach (config('business-email.templates') as $key => [$label])
                @if ($key !== 'test')<li><a href="{{ route('cms.email.templates.edit', $key) }}">{{ $label }}</a></li>@endif
            @endforeach
        </ul>
    </details>
    <section class="panel">
        <h2>Email activity</h2>
        <form method="get" class="toolbar">
            <label>Search recipient, subject or reference <input type="search" name="q" value="{{ $q }}"></label>
            <label>Status <select name="status"><option value="">All</option>
                @foreach (\App\Models\BusinessEmail::STATUSES as $option)<option value="{{ $option }}" @selected($status === $option)>{{ $option === 'accepted' ? 'SMTP accepted' : str_replace('_', ' ', ucfirst($option)) }}</option>@endforeach
            </select></label>
            <label>Mailbox <select name="mailer"><option value="">All</option>
                @foreach ($boxes as $key => $address)<option value="{{ $key }}" @selected($mailer === $key)>{{ $address }}</option>@endforeach
            </select></label>
            <button class="quiet">Filter</button>
        </form>
        <div class="scroll">
            <table>
                <thead><tr><th scope="col">Subject and template</th><th scope="col">Recipient and sender</th><th scope="col">Reference</th><th scope="col">Status and time</th><th scope="col">Action</th></tr></thead>
                <tbody>
                    @forelse ($entries as $entry)
                        <tr>
                            <td>{{ $entry->subject }}<br><small>{{ config('business-email.templates')[$entry->template][0] ?? $entry->template }}</small></td>
                            <td>{{ $entry->recipient }}<br><small>{{ $entry->sender }}</small></td>
                            <td>{{ $entry->reference ?? '—' }}</td>
                            <td>{{ $entry->status === 'accepted' ? 'SMTP accepted' : str_replace('_', ' ', ucfirst($entry->status)) }}<br>
                                <small>{{ ($entry->accepted_at ?? $entry->created_at)->format('d M Y H:i') }} UTC</small>
                                @if ($entry->failure)<br><small>{{ $entry->failure }}</small>@endif
                            </td>
                            <td>
                                @if (in_array($entry->status, ['failed', 'needs_review']) && $entry->attempts < 5)
                                    <form method="post" action="{{ route('cms.email.retry', $entry) }}">
                                        @csrf
                                        <label><input type="checkbox" name="confirm" value="1" required> SMTP acceptance checked</label>
                                        <button class="quiet">Retry</button>
                                    </form>
                                @else — @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No matching email activity.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $entries->links() }}
    </section>
@endsection
