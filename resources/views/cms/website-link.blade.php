<div class="website-link-row" data-row>
    <div class="fields">
        <label>Label <input name="{{ $base }}[label]" value="{{ $item['label'] ?? '' }}" required maxlength="100"></label>
        <label>URL <input name="{{ $base }}[href]" value="{{ $item['href'] ?? '' }}" required maxlength="500" placeholder="/shop or https://…"></label>
        @if ($menu !== 'social')
            <label>Group <input name="{{ $base }}[group]" value="{{ $item['group'] ?? '' }}" maxlength="100"></label>
        @endif
    </div>
    <div class="photo-actions">
        <button class="quiet" type="button" data-up>Move up</button>
        <button class="quiet" type="button" data-down>Move down</button>
        <button class="quiet" type="button" data-remove>Remove</button>
    </div>
</div>
