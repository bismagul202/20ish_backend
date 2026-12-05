@extends('cms.layout')
@section('title', 'Newsletter subscribers')
@section('content')
    <header class="dashboard-heading">
        <div>
            <h1>Newsletter subscribers</h1>
            <p class="muted">{{ $subscribers->total() }} results</p>
        </div>
        <div class="photo-actions">
            <a class="button quiet" href="{{ route('cms.copy', ['group' => 'newsletter']) }}">Edit form wording</a>
            <a class="button" href="{{ route('cms.newsletter.export', ['q' => $search]) }}">Export CSV</a>
        </div>
    </header>
    <section class="panel">
        <form class="search" action="{{ route('cms.newsletter.index') }}">
            <input name="q" type="search" value="{{ $search }}" aria-label="Search email" placeholder="Search email">
            <button class="quiet">Search</button>
        </form>
        <div class="scroll">
            <table>
                <thead><tr><th scope="col">Email</th><th scope="col">Status</th><th scope="col">Subscribed</th></tr></thead>
                <tbody>
                    @forelse ($subscribers as $subscriber)
                        <tr><td>{{ $subscriber->email }}</td><td><span class="pill">{{ $subscriber->status }}</span></td><td>{{ $subscriber->subscribed_at?->format('d M Y') }}</td></tr>
                    @empty
                        <tr><td colspan="3">No subscribers match your search.</td></tr>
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
@endsection
