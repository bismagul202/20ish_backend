@extends('cms.layout')
@section('title', ($item->exists ? 'Edit ' : 'Add ').($faq ? 'FAQ' : 'testimonial'))
@section('content')
    <a class="back" href="{{ route('cms.editorial.index', $module) }}">Back to {{ $faq ? 'FAQs' : 'testimonials' }}</a>
    <h1>@yield('title')</h1>
    <form class="panel" method="post" action="{{ route('cms.editorial.save', $item->exists ? [$module, $item->id] : [$module]) }}" enctype="multipart/form-data">
        @csrf
        <div class="fields">
            @if ($faq)
                <label>Question <input name="question" required maxlength="200" value="{{ old('question', $item->question) }}"></label>
                <label>Category <input name="category" list="faq-categories" required maxlength="100" value="{{ old('category', $item->category) }}"></label>
                <datalist id="faq-categories">@foreach ($categories as $category)<option value="{{ $category }}">@endforeach</datalist>
                <label class="full">Answer <textarea name="answer" required maxlength="8000" rows="6">{{ old('answer', $item->answer) }}</textarea></label>
            @else
                <label>Customer name <input name="name" required maxlength="100" value="{{ old('name', $item->name) }}"></label>
                <label>Rating (out of 5) <input name="rating" type="number" required min="1" max="5" value="{{ old('rating', $item->rating) }}"></label>
                <label class="full">Testimonial <textarea name="content" required maxlength="4000" rows="6">{{ old('content', $item->content) }}</textarea></label>
                <label class="full">Customer photo
                    @if ($item->image_path)<img class="preview" src="{{ \App\Http\Controllers\CmsController::imageUrl($item->image_path) }}" alt="Current photo">@endif
                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
                </label>
                @if ($item->image_path)<div class="checks full"><label><input type="checkbox" name="remove_image" value="1"> Remove photo</label></div>@endif
            @endif
            <label>Display order <input type="number" name="sort_order" min="0" max="65535" required value="{{ old('sort_order', $item->sort_order ?? 0) }}"></label>
            <label>Visibility
                <select name="is_active">
                    <option value="0" @selected(! (bool) old('is_active', $item->is_active))>Hidden</option>
                    <option value="1" @selected((bool) old('is_active', $item->is_active))>Published</option>
                </select>
            </label>
        </div>
        <button class="save">Save changes</button>
    </form>
    @if ($item->exists)
        <form class="toolbar" method="post" action="{{ route('cms.editorial.destroy', [$module, $item->id]) }}" onsubmit="return confirm('Permanently delete this entry?')">
            @csrf
            @method('DELETE')
            <button class="quiet">Delete entry</button>
        </form>
    @endif
@endsection
