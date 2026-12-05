@extends('cms.layout')
@section('title', $faq ? 'FAQs' : 'Testimonials')
@section('content')
    <header class="dashboard-heading">
        <h1>{{ $faq ? 'FAQs' : 'Testimonials' }}</h1>
        <a class="button" href="{{ route('cms.editorial.edit', $module) }}">Add {{ $faq ? 'FAQ' : 'testimonial' }}</a>
    </header>
    <div class="panel">
        <form class="search" action="{{ route('cms.editorial.index', $module) }}">
            <input type="search" name="q" aria-label="Search entries" placeholder="Search entries" value="{{ $search }}">
            <button class="quiet">Search</button>
        </form>
        <div class="scroll">
            <table>
                <thead><tr><th scope="col">{{ ucfirst($title) }}</th><th scope="col">{{ $faq ? 'Category' : 'Rating' }}</th><th scope="col">Status</th><th scope="col">Order</th></tr></thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td><a href="{{ route('cms.editorial.edit', [$module, $item->id]) }}">{{ $item->$title }}</a></td>
                            <td>{{ $faq ? $item->category : $item->rating.' / 5' }}</td>
                            <td>{{ $item->is_active ? 'Published' : 'Hidden' }}</td>
                            <td>{{ $item->sort_order }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No entries found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($items->hasPages())
            <nav class="pagination" aria-label="Entry pages">
                @if ($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
                <span>Page {{ $items->currentPage() }} of {{ $items->lastPage() }}</span>
                @if ($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif
            </nav>
        @endif
    </div>
@endsection
