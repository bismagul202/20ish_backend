@extends('cms.layout')
@section('title', 'URL redirects')
@section('content')
    <header class="dashboard-heading"><h1>URL redirects</h1><a href="{{ route('cms.website.edit') }}">Website settings</a></header>
    <form class="toolbar" method="get">
        <label>Search <input type="search" name="q" value="{{ $q }}"></label>
        <label>Status <select name="active"><option value="">All</option><option value="1" @selected($filter === '1')>Active</option><option value="0" @selected($filter === '0')>Inactive</option></select></label>
        <button class="quiet">Filter</button>
    </form>
    <section class="panel scroll">
        <table><thead><tr><th>Old path</th><th>Destination</th><th>Type</th><th>Status</th><th></th></tr></thead><tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row['source'] }}</td><td>{{ \App\Http\Controllers\RedirectManagerController::destination($row, $destinations) ?? 'Unavailable' }}</td>
                    <td>{{ $row['status'] }}</td><td>{{ $row['active'] ? 'Active' : 'Inactive' }}</td>
                    <td><a href="{{ route('cms.website.redirects', ['edit' => $row['id']]) }}">Edit</a>
                        <form method="post" action="{{ route('cms.website.redirects.remove', $row['id']) }}" onsubmit="return confirm('Remove this redirect?')">
                            @csrf @method('DELETE')<input type="hidden" name="revision" value="{{ $revision }}"><button class="quiet">Remove</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">No redirects match.</td></tr>
            @endforelse
        </tbody></table>
    </section>
    <form class="panel" method="post" action="{{ route('cms.website.redirects.save') }}">
        @csrf
        <input type="hidden" name="revision" value="{{ $revision }}">
        <input type="hidden" name="id" value="{{ old('id', $selected['id'] ?? '') }}">
        <h2>{{ $selected ? 'Edit redirect' : 'Add redirect' }}</h2>
        <div class="fields">
            <label>Old path <input name="source" required placeholder="/old-page" value="{{ old('source', $selected['source'] ?? '') }}"></label>
            <label>Search a published destination
                <input list="redirect-destinations" data-destination-search type="search" autocomplete="off">
                <input type="hidden" name="reference" value="{{ old('reference', $selected['reference'] ?? '') }}" data-destination-ref>
                <datalist id="redirect-destinations">
                    @foreach ($destinations as $group => $options)
                        @foreach ($options as $id => $option)
                            <option data-reference="{{ $group.'|'.$id }}" value="{{ $option['label'].' · '.$option['url'].' ('.$group.')' }}"></option>
                        @endforeach
                    @endforeach
                </datalist>
            </label>
            <label>Or enter a published storefront path <input name="target" value="{{ old('target', $selected['target'] ?? '') }}" placeholder="/shop"></label>
            <label>Type <select name="status"><option value="301">301 permanent</option><option value="302" @selected((int) old('status', $selected['status'] ?? 301) === 302)>302 temporary</option></select></label>
            <label>Status <select name="active"><option value="1">Active</option><option value="0" @selected(!(bool) old('active', $selected['active'] ?? true))>Inactive</option></select></label>
        </div>
        <button class="save">Save redirect</button>
    </form>
    <script>
        const search = document.querySelector('[data-destination-search]');
        const reference = document.querySelector('[data-destination-ref]');
        const options = [...document.querySelector('#redirect-destinations').options];
        search.value = options.find(option => option.dataset.reference === reference.value)?.value ?? '';
        search.addEventListener('input', () => { reference.value = options.find(option => option.value === search.value)?.dataset.reference ?? ''; });
    </script>
@endsection
