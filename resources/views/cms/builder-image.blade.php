@php($path = \App\Http\Controllers\CmsMediaController::assetPath(($path ?? null) ?: ($fallback ?? null)) ?? ($path ?? null))
@php($url = \App\Http\Controllers\CmsController::imageUrl($path ?? null))
<div class="builder-media-field" data-media-field data-fallback-url="{{ $fallback ?? '' }}">
    <span>{{ $label }}</span>
    <img class="preview" @if ($url || !empty($fallback)) src="{{ $url ?: $fallback }}" @endif alt="" @if (!$url && empty($fallback)) hidden @endif data-media-preview>
    <input type="hidden" name="{{ $name }}" value="{{ $path ?? '' }}" data-media-path data-media-asset-id="{{ $path ?? '' }}">
    @if ($remove ?? null)
        <input type="hidden" name="{{ $remove }}" value="0" data-media-remove>
    @endif
    <div class="photo-actions">
        <button type="button" class="quiet" data-media-pick>Choose or upload image</button>
        <button type="button" class="quiet" data-media-clear @if (!$url) hidden @endif>{{ !empty($fallback) ? 'Reset image' : 'Remove image' }}</button>
    </div>
</div>
