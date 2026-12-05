        <div class="builder-device-bar photo-actions" aria-label="Preview viewport">
            @foreach ([1440 => 'Desktop', 768 => 'Tablet', 390 => 'Mobile'] as $width => $label)
                <button class="quiet" type="button" data-preview-width="{{ $width }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>
        @if ($previewUrl)
            <p class="builder-preview-note" data-preview-status role="status">Unsaved changes appear here after validation.</p>
            <div class="builder-viewport" data-preview-container><iframe src="{{ $previewUrl }}" title="Saved draft storefront preview" data-storefront-preview></iframe></div>
        @else
            <p class="muted">{{ ($singleSection ?? false) ? 'Insert the published section into a page to preview it in context.' : 'Save a draft to open the storefront preview.' }}</p>
        @endif
