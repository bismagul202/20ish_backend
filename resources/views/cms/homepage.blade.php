@extends('cms.layout')
@section('title', 'Homepage builder')
@section('builder-shell', 'yes')
@section('content')
    <form action="{{ route('cms.homepage.update') }}" method="post" enctype="multipart/form-data" id="homepage-builder" data-builder-form>
        @csrf
        <input type="hidden" name="revision" value="{{ $layout->revision }}">
        @include('cms.builder-toolbar', ['builderTitle' => 'Homepage', 'publicationStatus' => $layout->scheduled_at?->isFuture() ? 'Scheduled' : ($layout->liveSections() !== null ? 'Published' : 'Default live layout')])
        @include('cms.builder-workspace', ['previewUrl' => '/?preview=homepage&frame=1', 'previewEndpoint' => route('cms.homepage.preview-state', [], false)])
        <dialog class="panel builder-dialog" data-builder-settings>
        <h2>Homepage settings</h2>
        @if ($layout->scheduled_at?->isFuture())
            <p>Scheduled for {{ $layout->scheduled_at->format('d M Y H:i') }} UTC</p>
        @endif
        <div class="toolbar">
            <label>Publish at (UTC)
                <input type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at', $layout->scheduled_at?->isFuture() ? $layout->scheduled_at->format('Y-m-d\TH:i') : '') }}">
            </label>
            <button name="intent" value="schedule" class="quiet">Schedule publication</button>
        </div>
        <button type="button" class="quiet" data-close-editor-dialog>Close</button>
        </dialog>
    </form>
    <dialog class="panel builder-dialog" data-builder-history>
    <h2>Revisions and publishing</h2>
    @if ($layout->liveSections() !== null || $layout->scheduled_at?->isFuture())
        <form class="toolbar" action="{{ route('cms.homepage.update') }}" method="post">
            @csrf
            <input type="hidden" name="revision" value="{{ $layout->revision }}">
            @if ($layout->scheduled_at?->isFuture())
                <button name="intent" value="cancel-schedule" class="quiet">Cancel scheduled publication</button>
            @endif
            @if ($layout->liveSections() !== null)
                <button name="intent" value="unpublish" class="quiet" onclick="return confirm('Restore the original storefront layout? Your draft will be kept.')">Restore original layout</button>
            @endif
        </form>
    @endif
    @include('cms.builder-history', ['version' => $layout->revision, 'restoreUrl' => fn ($id) => route('cms.homepage.restore', $id)])
    <button type="button" class="quiet" data-close-editor-dialog>Close</button>
    </dialog>
@endsection
