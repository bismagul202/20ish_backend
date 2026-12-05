@extends('cms.layout', ['section' => 'pages'])
@section('title', 'Reusable sections')
@section('content')
    <header class="dashboard-heading">
        <div><h1>Reusable sections</h1><p>Publish a section to make it available in the Page Builder.</p></div>
        <a class="button quiet" href="{{ route('cms.pages') }}">Pages</a>
    </header>
    <section class="panel">
        <h2>Create a section</h2>
        <div class="photo-actions">
            @foreach (\App\Http\Controllers\ReusableSectionController::TYPES as $type)
                <a class="button quiet" href="{{ route('cms.reusable.edit', ['type' => $type]) }}">{{ \App\Models\HomepageLayout::TYPES[$type] }}</a>
            @endforeach
        </div>
    </section>
    <section class="panel scroll">
        <table>
            <thead><tr><th>Section</th><th>Status</th><th>Linked placements</th><th>Actions</th></tr></thead>
            <tbody>
                @forelse ($entries as $id => $entry)
                    @php($block = $entry->content['blocks'][0])
                    <tr>
                        <td><a href="{{ route('cms.reusable.edit', $id) }}">{{ ($block['title'] ?? '') ?: \App\Models\HomepageLayout::TYPES[$block['type']] }}</a></td>
                        <td>{{ $entry->action === 'published' ? 'Published' : ($published->has($id) ? 'Published with draft changes' : 'Draft') }}</td>
                        <td>{{ implode(', ', $usage[$id] ?? []) ?: 'None' }}</td>
                        <td><form method="post" action="{{ route('cms.reusable.duplicate', $id) }}">@csrf<button class="quiet">Duplicate</button></form></td>
                    </tr>
                @empty
                    <tr><td colspan="4">No reusable sections yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
@endsection
