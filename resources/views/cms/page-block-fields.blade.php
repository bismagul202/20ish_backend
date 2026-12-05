@php($key = "blocks[$index]")
<div class="website-link-row" data-row>
    <input type="hidden" name="{{ $key }}[id]" value="{{ $block['id'] ?? '' }}" data-id>
    <div class="fields">
        <label>Section heading <input name="{{ $key }}[title]" value="{{ $block['title'] ?? '' }}" maxlength="150"></label>
        <label>Image alt text <input name="{{ $key }}[alt]" value="{{ $block['alt'] ?? '' }}" maxlength="250"></label>
        <label class="full">Section text <textarea name="{{ $key }}[body]" rows="4" maxlength="8000">{{ $block['body'] ?? '' }}</textarea></label>
        <label>Button label <input name="{{ $key }}[button_label]" value="{{ $block['button_label'] ?? '' }}" maxlength="100"></label>
        <label>Button destination <input name="{{ $key }}[button_url]" value="{{ $block['button_url'] ?? '' }}" placeholder="/shop" maxlength="255"></label>
        <label>Image
            @if ($imagePath)<img class="preview" src="{{ \App\Http\Controllers\CmsController::imageUrl($imagePath) }}" alt="Current image">@endif
            <input type="file" name="{{ $key }}[image]" accept="image/jpeg,image/png,image/webp">
        </label>
        @if ($imagePath)<div class="checks"><label><input name="{{ $key }}[remove_image]" type="checkbox" value="1"> Remove image</label></div>@endif
    </div>
    <div class="photo-actions">
        <button type="button" class="quiet" data-move="up">Move up</button>
        <button type="button" class="quiet" data-move="down">Move down</button>
        <button type="button" class="quiet" data-move="remove">Remove section</button>
    </div>
</div>
