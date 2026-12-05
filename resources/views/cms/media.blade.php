@extends('cms.layout')
@section('title', 'Media library')
@section('content')
    <div class="media-library-header">
        <div>
            <h1>Media Library</h1>
            <p>{{ $media->total() }} {{ Str::plural('image', $media->total()) }}{{ $search !== '' || $extension !== '' ? ' found' : '' }}</p>
        </div>
        <form class="media-library-upload" method="post" enctype="multipart/form-data" action="{{ route('cms.media.upload', [], false) }}">
            @csrf
            <input type="file" name="images[]" multiple required accept="image/jpeg,image/png,image/webp" aria-label="Images to upload">
            <button>Upload images</button>
        </form>
    </div>
    <form class="media-library-filters" method="get" action="{{ route('cms.media.index', [], false) }}">
        <label>Search images <input name="q" type="search" placeholder="Search by name or source" value="{{ $search }}"></label>
        <label>File type
            <select name="type">
                <option value="">All images</option>
                @foreach (['jpg', 'png', 'webp', 'ico'] as $type)
                    <option value="{{ $type }}" @selected($extension === $type)>{{ strtoupper($type) }}</option>
                @endforeach
            </select>
        </label>
        <button class="quiet">Apply filters</button>
        @if ($search !== '' || $extension !== '')
            <a class="media-library-clear" href="{{ route('cms.media.index', [], false) }}">Clear filters</a>
        @endif
    </form>
    <div class="media-library-grid" data-media-gallery>
        @forelse ($media as $image)
            @php($name = $image['title'] ?: basename($image['path']))
            <button type="button" class="media-library-tile" aria-label="View {{ $name }}"
                aria-haspopup="dialog" data-image-url="{{ $image['url'] }}" data-image-name="{{ $name }}"
                data-image-alt="{{ $image['alt'] ?? '' }}">
                <img src="{{ $image['url'] }}" alt="" loading="lazy">
            </button>
        @empty
            <p class="muted">No images match your search.</p>
        @endforelse
    </div>
    <dialog class="panel media-library-dialog" aria-labelledby="media-image-name">
        <form method="dialog">
            <button class="quiet media-library-close" aria-label="Close image preview" autofocus>×</button>
        </form>
        <img data-modal-image alt="">
        <h2 id="media-image-name"></h2>
        <dl>
            <dt>URL</dt>
            <dd><a data-modal-url target="_blank" rel="noopener"></a></dd>
            <dt>Alt text</dt>
            <dd data-modal-alt></dd>
        </dl>
    </dialog>
    <script type="module">
        const gallery = document.querySelector('[data-media-gallery]');
        const dialog = document.querySelector('.media-library-dialog');
        const image = dialog.querySelector('[data-modal-image]');
        const name = dialog.querySelector('#media-image-name');
        const url = dialog.querySelector('[data-modal-url]');
        const alt = dialog.querySelector('[data-modal-alt]');

        gallery.addEventListener('click', (event) => {
            const tile = event.target.closest('[data-image-url]');
            if (!tile) return;

            const { imageUrl, imageName, imageAlt } = tile.dataset;
            const address = new URL(imageUrl, location.href).href;
            image.src = address;
            image.alt = imageAlt;
            name.textContent = imageName;
            url.href = address;
            url.textContent = address;
            alt.textContent = imageAlt || 'None';
            dialog.showModal();
        });

        dialog.addEventListener('click', (event) => {
            if (event.target !== dialog) return;
            const bounds = dialog.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right
                || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
        });
    </script>
    @if ($media->hasPages())
        @php($window = \Illuminate\Pagination\UrlWindow::make($media->onEachSide(1)))
        <nav class="media-library-pagination" aria-label="Media pages">
            <p>Showing {{ $media->firstItem() ?? 0 }}–{{ $media->lastItem() ?? 0 }} of {{ $media->total() }}</p>
            <div class="media-library-page-links">
                @if ($media->previousPageUrl())
                    <a href="{{ $media->previousPageUrl() }}" rel="prev" aria-label="Previous page">‹</a>
                @else
                    <span class="media-library-disabled" aria-disabled="true" aria-label="Previous page">‹</span>
                @endif
                @foreach (array_filter($window) as $pages)
                    @if (!$loop->first && array_key_first($pages) > $previousPage + 1)
                        <span class="media-library-ellipsis" aria-hidden="true">…</span>
                    @endif
                    @foreach ($pages as $number => $url)
                        @if ($number === $media->currentPage())
                            <span aria-current="page" aria-label="Page {{ $number }}">{{ $number }}</span>
                        @else
                            <a href="{{ $url }}" aria-label="Page {{ $number }}">{{ $number }}</a>
                        @endif
                    @endforeach
                    @php($previousPage = array_key_last($pages))
                @endforeach
                @if ($media->nextPageUrl())
                    <a href="{{ $media->nextPageUrl() }}" rel="next" aria-label="Next page">›</a>
                @else
                    <span class="media-library-disabled" aria-disabled="true" aria-label="Next page">›</span>
                @endif
            </div>
        </nav>
    @endif
@endsection
