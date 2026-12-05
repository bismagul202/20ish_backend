<header class="builder-toolbar">
    <div class="builder-toolbar-title">
        <a href="{{ $backUrl ?? route('cms.pages') }}" aria-label="Back to {{ $backLabel ?? 'Pages' }}">← <span>{{ $backLabel ?? 'Pages' }}</span></a>
        <h1>{{ $builderTitle }}</h1>
        <span @class(['pill', 'pill-live' => $publicationStatus === 'Published'])>{{ $publicationStatus }}</span>
    </div>
    <div class="photo-actions">
        @if ($showBuilderSettings ?? true)<button type="button" class="quiet" data-editor-dialog="settings">Settings</button>@endif
        @if ($showStorefrontPreview ?? false)<button type="button" class="quiet" data-editor-dialog="storefront-preview">Preview</button>@endif
        <button type="button" class="quiet" data-editor-dialog="history">Revisions</button>
        <button name="intent" value="draft" class="quiet">Save draft</button>
        @unless (($showStorefrontPreview ?? false) || ($hideSavePreview ?? false))<button name="intent" value="preview" class="quiet">Save and preview</button>@endunless
        <button name="intent" value="publish">Publish</button>
    </div>
</header>
