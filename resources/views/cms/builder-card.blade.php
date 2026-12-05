<details class="builder-item-row" data-card draggable="true">
    <summary>{{ $card['title'] ?? 'New item' }}</summary>
    <input type="hidden" name="{{ $cardKey }}[id]" value="{{ $card['id'] ?? '' }}" data-card-id>
    <label data-card-group @if (! in_array($section['type'] ?? null, ['signature', 'native-collections'])) hidden @endif>Group
        <select name="{{ $cardKey }}[role]" @disabled(! in_array($section['type'] ?? null, ['signature', 'native-collections']))>
            @foreach ((($section['type'] ?? null) === 'native-collections'
                ? ['' => 'Shop link', 'collage' => 'Collage image']
                : ['studio' => 'Studio', 'occasion' => 'Occasion link', 'budget' => 'Budget feature', 'story' => 'Family story']) as $role => $label)
                <option value="{{ $role }}" @selected(($card['role'] ?? '') === $role)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label>Title <input name="{{ $cardKey }}[title]" maxlength="150" value="{{ $card['title'] ?? '' }}" data-card-title></label>
    <label>Description <textarea name="{{ $cardKey }}[description]" maxlength="1500" rows="3">{{ $card['description'] ?? '' }}</textarea></label>
    @include('cms.builder-image', ['name' => $cardKey.'[image_path]', 'path' => $card['image_path'] ?? null, 'remove' => null, 'label' => 'Item image', 'fallback' => null])
    <div data-card-mobile @if (($card['role'] ?? null) !== 'collage') hidden @endif>
        @include('cms.builder-image', ['name' => $cardKey.'[mobile_image_path]', 'path' => $card['mobile_image_path'] ?? null, 'remove' => null, 'label' => 'Mobile collage image', 'fallback' => null])
    </div>
    <label>Image alt text <input name="{{ $cardKey }}[alt]" maxlength="250" value="{{ $card['alt'] ?? '' }}"></label>
    <label>Button label <input name="{{ $cardKey }}[button_label]" maxlength="100" value="{{ $card['button_label'] ?? '' }}"></label>
    @include('cms.builder-link', ['key' => $cardKey, 'section' => $card, 'prefix' => 'button'])
    <label>Visibility
        <select name="{{ $cardKey }}[enabled]">
            <option value="1" @selected($card['enabled'] ?? true)>Visible</option>
            <option value="0" @selected(! ($card['enabled'] ?? true))>Hidden</option>
        </select>
    </label>
    <div class="photo-actions">
        <button type="button" class="quiet" data-card-action="up">Move up</button>
        <button type="button" class="quiet" data-card-action="down">Move down</button>
        <button type="button" class="quiet" data-card-action="duplicate">Duplicate</button>
        <button type="button" class="quiet" data-card-action="remove">Remove</button>
    </div>
</details>
