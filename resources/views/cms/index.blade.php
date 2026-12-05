@extends('cms.layout')
@section('title', ucfirst($section))
@section('content')
    @php($canDelete = in_array($section, ['products', 'categories'], true))
    @php($record = $subcategoryTab ? 'subcategory' : \Illuminate\Support\Str::singular($section))
    <header class="catalogue-heading">
        <h1>{{ ucfirst($section) }}</h1>
        @if ($section === 'categories')
            @can('manage-cms-staff')
                <a class="button quiet" href="{{ route('cms.category-launch.index') }}">Launch subscribers</a>
            @endcan
        @endif
        <a class="button" href="{{ route('cms.edit', [$section, ...($subcategoryTab ? ['preset' => 'subcategory'] : ($placement ? ['preset' => $placement] : []))]) }}"><span aria-hidden="true">＋</span> Add {{ $record }}</a>
    </header>
    @if ($section === 'categories')
        <nav class="catalogue-tabs" aria-label="Category management">
            <a href="{{ route('cms.section', 'categories') }}" @if(! $subcategoryTab) aria-current="page" @endif>Categories</a>
            <a href="{{ route('cms.section', ['section' => 'categories', 'tab' => 'subcategories']) }}" @if($subcategoryTab) aria-current="page" @endif>Subcategories</a>
        </nav>
    @endif
    <div class="panel catalogue-panel">
    <div class="toolbar catalogue-toolbar">
        <form class="search" action="{{ route('cms.section', $section) }}">
            @if ($subcategoryTab)<input type="hidden" name="tab" value="subcategories">@endif
            <input type="search" name="q" value="{{ $search }}" aria-label="Search {{ $subcategoryTab ? 'subcategories' : $section }}" placeholder="Search {{ $subcategoryTab ? 'subcategories' : $section }}">
            @if ($section === 'products' && $mainCategories->isNotEmpty())
                <select name="category" aria-label="Filter by category" onchange="this.form.elements.namedItem('subcategory')?.remove(); this.form.requestSubmit()">
                    <option value="">All categories</option>
                    @foreach ($mainCategories as $main)
                        <option value="{{ $main->id }}" @selected($category?->id === $main->id)>{{ $main->name }}</option>
                    @endforeach
                </select>
                @if ($subcategories->isNotEmpty())
                    <select name="subcategory" aria-label="Filter by subcategory" onchange="this.form.requestSubmit()">
                        <option value="">All subcategories</option>
                        @foreach ($subcategories as $child)
                            <option value="{{ $child->id }}" @selected($subcategory?->id === $child->id)>{{ $child->name }}</option>
                        @endforeach
                    </select>
                @endif
            @endif
            @if ($section === 'banners')
                <select name="placement" aria-label="Image placement">
                    <option value="">All placements</option>
                    @foreach (\App\Http\Controllers\CmsController::BANNER_PLACEMENTS as $value => $label)
                        <option value="{{ $value }}" @selected($placement === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            @endif
            <button class="quiet">Search</button>
        </form>
        <span class="muted">{{ $items->total() }} {{ \Illuminate\Support\Str::plural($record, $items->total()) }}</span>
    </div>
    @if ($section === 'products' && $items->count())
        <form id="bulk-products" class="toolbar" method="post" action="{{ route('cms.products.bulk') }}" onsubmit="return this.operation.value !== 'delete' || confirm('Delete the selected products?')">
            @csrf
            <label>Bulk action
                <select name="operation" required>
                    <option value="">Choose an action</option>
                    <option value="active">Publish</option>
                    <option value="draft">Move to draft</option>
                    <option value="archived">Archive</option>
                    <option value="delete">Delete</option>
                </select>
            </label>
            <button class="quiet">Apply to selected</button>
        </form>
    @endif
    <div class="scroll">
        <table class="catalogue-table">
            <thead><tr>@if ($section === 'products')<th scope="col">Select</th>@endif<th scope="col">{{ ucfirst($title) }}</th>@if ($subcategoryTab)<th scope="col">Parent category</th>@endif<th scope="col">Status</th>@if ($section === 'products')<th scope="col">Price</th>@elseif ($section === 'banners')<th scope="col">Placement</th>@endif<th scope="col">Updated</th>@if ($canDelete)<th scope="col">Actions</th>@endif</tr></thead>
            <tbody>
                @forelse ($items as $item)
                    <tr>
                        @if ($section === 'products')<td><input form="bulk-products" type="checkbox" name="ids[]" value="{{ $item->id }}" aria-label="Select {{ $item->name }}"></td>@endif
                        <td>
                            <div class="catalogue-item">
                                @if ($canDelete || $section === 'banners')
                                    @php($photo = $section === 'products' ? $item->images->first()?->image_path : $item->image_path)
                                    @if ($photo)
                                        <img class="catalogue-thumbnail" src="{{ \App\Http\Controllers\CmsController::imageUrl($photo) }}" width="42" height="42" loading="lazy" alt="">
                                    @else
                                        <span class="catalogue-thumbnail catalogue-placeholder" aria-hidden="true">{{ mb_strtoupper(mb_substr($item->$title, 0, 1)) }}</span>
                                    @endif
                                @endif
                                <div>
                                    <a href="{{ route('cms.edit', [$section, $item->id]) }}">{{ $item->$title }}</a>
                                    @if ($section === 'products')<small>{{ $item->sku }}</small>@endif
                                </div>
                            </div>
                        </td>
                        @if ($subcategoryTab)<td>{{ $item->parent?->name ?? '—' }}</td>@endif
                        <td><span @class(['pill', 'catalogue-status', 'catalogue-status-live' => $item->status === 'active'])>{{ $section === 'categories' ? (\App\Models\Category::STATUSES[$item->status] ?? $item->status) : ($item->status === 'active' ? 'Published' : $item->status) }}</span></td>
                        @if ($section === 'products')<td>&pound;{{ $item->selling_price }}</td>@endif
                        @if ($section === 'banners')<td>{{ \App\Http\Controllers\CmsController::BANNER_PLACEMENTS[$item->placement] ?? $item->placement }}</td>@endif
                        <td>{{ $item->updated_at?->format('d M Y') }}</td>
                        @if ($canDelete)
                            <td class="catalogue-row-actions">
                                <button type="button" class="catalogue-action-trigger" popovertarget="actions-{{ $item->id }}" aria-label="Actions for {{ $item->$title }}">
                                    <span aria-hidden="true">&hellip;</span>
                                </button>
                                <div class="catalogue-actions" id="actions-{{ $item->id }}" popover>
                                    <a href="{{ route('cms.edit', [$section, $item->id]) }}">Edit</a>
                                    <form method="post" action="{{ route('cms.duplicate', [$section, $item->id]) }}">
                                        @csrf
                                        <button type="submit">Duplicate</button>
                                    </form>
                                    <a href="{{ route('cms.seo', [$section, $item->id]) }}">SEO</a>
                                    <a class="catalogue-delete" href="{{ route('cms.confirm-delete', [$section, $item->id]) }}" aria-label="Delete {{ $item->$title }}">Delete</a>
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ 3 + (int) ($section !== 'categories') + (int) $canDelete + (int) ($section === 'products') + (int) $subcategoryTab }}">No {{ $subcategoryTab ? 'subcategories' : $section }} found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
        @if ($items->hasPages())
            <nav class="pagination" aria-label="Pagination">
                @if ($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
                <span>Page {{ $items->currentPage() }} of {{ $items->lastPage() }}</span>
                @if ($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif
            </nav>
        @endif
    </div>
    @if ($canDelete)
        <script type="module">
            const menus = document.querySelectorAll('.catalogue-actions');
            for (const menu of menus) {
                const trigger = document.querySelector(`[popovertarget="${menu.id}"]`);
                menu.addEventListener('toggle', ({ newState }) => {
                    if (newState !== 'open') return;
                    const anchor = trigger.getBoundingClientRect();
                    const { offsetWidth, offsetHeight } = menu;
                    const top = anchor.bottom + offsetHeight + 8 <= window.innerHeight
                        ? anchor.bottom + 6 : anchor.top - offsetHeight - 6;
                    menu.style.top = `${Math.max(8, top)}px`;
                    menu.style.left = `${Math.max(8, anchor.right - offsetWidth)}px`;
                });
            }
            function closeActions() {
                document.querySelector('.catalogue-actions:popover-open')?.hidePopover();
            }
            window.addEventListener('resize', closeActions);
            document.addEventListener('scroll', closeActions, true);
        </script>
    @endif
@endsection
