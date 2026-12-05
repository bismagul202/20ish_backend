@extends('cms.layout')
@section('title', 'Category launch subscribers')
@section('content')
    <header class="dashboard-heading">
        <div><h1>Category launch subscribers</h1><p>Manage category-specific consent and approve launch announcements.</p></div>
        <div class="photo-actions">
            <a class="button quiet" href="{{ route('cms.email.index') }}">Email Management</a>
            <a class="button" href="{{ route('cms.category-launch.export', ['category' => $categoryId]) }}">Export CSV</a>
        </div>
    </header>
    <section class="panel">
        <form class="search" action="{{ route('cms.category-launch.index') }}">
            <label>Category
                <select name="category">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }} ({{ $category->subscribed_count }} subscribed)</option>
                    @endforeach
                </select>
            </label>
            <button class="quiet">Filter</button>
        </form>
        <div class="scroll">
            <table>
                <thead><tr><th scope="col">Category</th><th scope="col">Email</th><th scope="col">Consent recorded</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
                <tbody>
                    @forelse ($subscribers as $subscriber)
                        <tr>
                            <td>{{ $subscriber->category?->name ?? 'Archived category' }}</td>
                            <td>{{ $subscriber->email }}</td>
                            <td>{{ $subscriber->consented_at->format('d M Y H:i') }} UTC</td>
                            <td><span class="pill">{{ $subscriber->unsubscribed_at ? 'Unsubscribed' : 'Subscribed' }}</span></td>
                            <td>
                                @unless ($subscriber->unsubscribed_at)
                                    <form method="post" action="{{ route('cms.category-launch.remove', $subscriber) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="quiet">Unsubscribe</button>
                                    </form>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No subscriptions match this filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($subscribers->hasPages())
            <nav class="pagination" aria-label="Subscriber pages">
                @if ($subscribers->previousPageUrl())<a href="{{ $subscribers->previousPageUrl() }}">Previous</a>@endif
                <span>Page {{ $subscribers->currentPage() }} of {{ $subscribers->lastPage() }}</span>
                @if ($subscribers->nextPageUrl())<a href="{{ $subscribers->nextPageUrl() }}">Next</a>@endif
            </nav>
        @endif
    </section>
    @php($selected = $categories->find($categoryId))
    @if ($selected && $selected->subscribed_count && in_array($selected->id, $activeCategories, true))
        <section class="panel">
            <h2>Approve launch announcement for {{ $selected->name }}</h2>
            <p>Sender <strong>hello@20ish.store</strong>. The outbox queues one announcement per consenting subscription. <a href="{{ route('cms.email.templates.edit', 'category-launch') }}">Review the email template</a>.</p>
            @unless (config('business-email.enabled'))
                <p>Launch mail delivery is paused. Approved announcements remain in the outbox until business email delivery is enabled.</p>
            @endunless
            <form method="post" action="{{ route('cms.email.category-launch', $selected) }}">
                @csrf
                <div class="checks"><label><input type="checkbox" name="confirm" value="1" required> I approve this launch announcement for subscribed customers.</label></div>
                <button class="button">Approve and queue announcement</button>
            </form>
        </section>
    @endif
@endsection
