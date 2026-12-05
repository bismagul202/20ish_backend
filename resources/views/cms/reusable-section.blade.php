@extends('cms.layout', ['section' => 'pages'])
@section('title', 'Edit reusable section')
@section('builder-shell', 'yes')
@section('content')
    <form method="post" action="{{ route('cms.reusable.save', $id ? [$id] : []) }}" enctype="multipart/form-data" data-builder-form>
        @csrf
        <input type="hidden" name="revision" value="{{ $latest?->id ?? 0 }}">
        @include('cms.builder-toolbar', [
            'builderTitle' => ($sections[0]['title'] ?? '') ?: 'Reusable section',
            'publicationStatus' => $latest && $latest->id === $published ? 'Published' : 'Draft',
            'backUrl' => route('cms.reusable.index'), 'backLabel' => 'Reusable sections',
            'hideSavePreview' => true, 'showBuilderSettings' => false,
        ])
        @include('cms.builder-workspace', ['previewUrl' => null, 'singleSection' => true])
    </form>
    <dialog class="panel builder-dialog" data-builder-history>
        <h2>Revisions</h2>
        @include('cms.builder-history', [
            'version' => $latest?->id ?? 0, 'publishedRevision' => $published,
            'restoreUrl' => fn ($revision) => route('cms.reusable.restore', [$id, $revision]),
        ])
        <button type="button" class="quiet" data-close-editor-dialog>Close</button>
    </dialog>
@endsection
