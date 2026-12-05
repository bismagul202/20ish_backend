@extends('cms.layout', ['section' => 'pages'])
@section('title', $page ? 'Edit page' : 'Create page')
@section('builder-shell', 'yes')
@section('content')
    @php($path = $page ? \App\Http\Controllers\PageBuilderController::previewPath($page->slug) : null)
    <form method="post" action="{{ route('cms.builder.update', $page?->slug ? [$page->slug] : []) }}" enctype="multipart/form-data" data-builder-form>
        @csrf
        <input type="hidden" name="revision" value="{{ $latest?->id ?? 0 }}">
        @include('cms.builder-toolbar', ['builderTitle' => $draft['title'] ?: 'Create page', 'publicationStatus' => $page?->status === 'published' ? 'Published' : 'Draft'])
        <dialog class="panel builder-dialog" data-builder-settings>
            <h2>Page settings</h2>
            <div class="fields">
                <label>Page title <input name="title" value="{{ old('title', $draft['title']) }}" maxlength="180" required></label>
                @if (!$page)<label>URL slug <input name="slug" value="{{ old('slug') }}" maxlength="120" pattern="[a-z0-9]+(-[a-z0-9]+)*" required></label>@endif
                <label>Content width <select name="layout">
                    <option value="">Default</option>
                    <option value="standard" @selected(old('layout', $draft['layout']) === 'standard')>Standard</option>
                    <option value="wide" @selected(old('layout', $draft['layout']) === 'wide')>Wide</option>
                </select></label>
                <label class="full">Page introduction <textarea name="content" rows="3" maxlength="30000">{{ old('content', $draft['content']) }}</textarea></label>
            </div>
            <button type="button" class="quiet save" data-close-editor-dialog>Done</button>
        </dialog>
        @include('cms.builder-workspace', ['previewUrl' => $path ? $path.'&frame=1' : null, 'previewEndpoint' => $path ? route('cms.builder.preview-state', $page->slug, false) : null])
    </form>
    <dialog class="panel builder-dialog" data-builder-history>
    <h2>Revisions</h2>
    @if ($page?->exists)
        @include('cms.builder-history', ['version' => $latest?->id ?? 0, 'restoreUrl' => fn ($id) => route('cms.builder.restore', [$page->slug, $id])])
    @endif
    <button type="button" class="quiet" data-close-editor-dialog>Close</button>
    </dialog>
@endsection
