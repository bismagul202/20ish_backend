@extends('cms.layout', ['section' => 'website'])
@section('title', $builderTitle)
@section('content')
    <div class="storefront-editor">
    <nav class="photo-actions storefront-builder-tabs" aria-label="Storefront builders">
        @foreach (\App\Http\Controllers\StorefrontBuilderContent::MODULES as $key => $title)
            <a class="button quiet" href="{{ route('cms.website.builders.edit', $key) }}" @if ($module === $key) aria-current="page" @endif>{{ $title }}</a>
        @endforeach
    </nav>
    <form action="{{ route('cms.website.builders.update', $module) }}" method="post" enctype="multipart/form-data" data-builder-form>
        @csrf
        <input type="hidden" name="revision" value="{{ $version }}">
        @include('cms.builder-toolbar', ['backUrl' => route('cms.website.edit'), 'backLabel' => 'Website settings', 'showBuilderSettings' => false, 'showStorefrontPreview' => true])
        @include('cms.builder-workspace', ['sectionView' => 'cms.storefront-builder-row'])
    </form>
    <dialog class="panel builder-dialog" data-builder-history>
        <h2>Revisions</h2>
        @include('cms.builder-history')
        @if ($history->isEmpty())<p class="muted">Save a draft to create the first revision.</p>@endif
        <button type="button" class="quiet" data-close-editor-dialog>Close</button>
    </dialog>
    </div>
@endsection
