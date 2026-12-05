@php
    $key = "sections[$index]";
    $native = 'native-'.$module;
    $title = $section['label'] ?? '';
@endphp
<div class="builder-section" data-section>
    <div class="storefront-row-bar" data-storefront-row-bar>
        <span class="builder-drag" draggable="true" title="Drag to reorder" aria-hidden="true">⠿</span>
        <button class="quiet storefront-row-toggle" type="button" data-action="select" aria-expanded="false">
            <span data-storefront-row-title>{{ $title }}</span>
            <small data-storefront-row-destination></small>
            <span class="storefront-row-chevron" aria-hidden="true">⌄</span>
        </button>
        <div class="storefront-row-actions">
            <button type="button" class="quiet storefront-visibility" data-action="visibility"></button>
            <button type="button" class="quiet" data-action="up" aria-label="Move up" title="Move up">↑</button>
            <button type="button" class="quiet" data-action="down" aria-label="Move down" title="Move down">↓</button>
            <button type="button" class="quiet storefront-delete" data-action="remove">Delete</button>
        </div>
    </div>
    <input type="hidden" name="{{ $key }}[id]" value="{{ $section['id'] }}" data-id>
    <input type="hidden" name="{{ $key }}[type]" value="{{ $section['type'] }}" data-type>
    <input type="hidden" name="{{ $key }}[enabled]" value="{{ ($section['enabled'] ?? true) ? '1' : '0' }}" data-enabled>
    <div class="builder-fields fields storefront-row-editor" data-storefront-row-editor hidden>
        <label>Label <input name="{{ $key }}[label]" value="{{ $title }}" maxlength="160" data-section-title></label>
        @if ($section['variant'] ?? null)
            <input type="hidden" name="{{ $key }}[variant]" value="{{ $section['variant'] }}">
        @endif
        <div data-types="{{ match ($module) { 'navigation' => 'link dropdown mega', 'header' => 'native-header promotion', 'footer' => 'link policy social' } }}">
            @include('cms.builder-link', ['prefix' => 'button'])
        </div>
        @if ($module !== 'header')
            <details class="full storefront-placement" data-types="{{ $module === 'navigation' ? 'link dropdown mega group' : 'link' }}">
                <summary>Placement</summary>
                <div class="fields">
                @if ($module === 'navigation')
                    <label>Menu
                        <select name="{{ $key }}[menu]" data-storefront-menu>
                            <option value="desktop" @selected(($section['menu'] ?? '') === 'desktop')>Desktop</option>
                            <option value="mobile" @selected(($section['menu'] ?? '') === 'mobile')>Mobile</option>
                        </select>
                    </label>
                @endif
                @if ($module !== 'header')
                    <label data-types="{{ $module === 'footer' ? 'link' : 'link group dropdown' }}">Parent
                        <select name="{{ $key }}[parent]" data-storefront-parent>
                            <option value="">Top level</option>
                            @if ($section['parent'] ?? null)<option value="{{ $section['parent'] }}" selected>{{ $section['parent'] }}</option>@endif
                        </select>
                    </label>
                @endif
                </div>
            </details>
        @endif
        @if ($module !== 'navigation')
            <div data-types="{{ $native }}" class="full builder-fields fields">
                @foreach (config('storefront-builders.'.$module.'.fields') as $field => $label)
                    @php($value = $section[$field] ?? null)
                    <label>{{ $label }}
                        @if (in_array($field, ['desktop_menu', 'mobile_menu']))
                            <select name="{{ $key }}[{{ $field }}]">
                                <option value="">Use {{ $field === 'desktop_menu' ? 'desktop' : 'mobile' }} menu</option>
                                <option value="desktop" @selected($value === 'desktop')>Desktop menu</option>
                                <option value="mobile" @selected($value === 'mobile')>Mobile menu</option>
                            </select>
                        @elseif (str_ends_with($field, '_icon'))
                            <select name="{{ $key }}[{{ $field }}]">
                                <option value="">Default icon</option>
                                @foreach (['search' => 'Search', 'user' => 'Account', 'heart' => 'Wishlist', 'bag' => 'Shopping bag'] as $icon => $iconLabel)
                                    <option value="{{ $icon }}" @selected($value === $icon)>{{ $iconLabel }}</option>
                                @endforeach
                            </select>
                        @else
                            <input name="{{ $key }}[{{ $field }}]" value="{{ $value }}" maxlength="1000">
                        @endif
                    </label>
                @endforeach
                @if ($module === 'footer' && $section['type'] === 'native-footer')
                    @can('manage-cms-staff')
                        <p><a href="{{ route('cms.website.configuration.edit', 'global') }}#business-email">Manage the footer email address</a></p>
                    @endcan
                @endif
                @php($visibility = $module === 'header' ? 'announcement_visible' : 'newsletter_visible')
                <label>{{ $module === 'header' ? 'Announcement bar' : 'Newsletter' }}
                    <select name="{{ $key }}[{{ $visibility }}]">
                        <option value="">Visible by default</option>
                        <option value="1" @selected(($section[$visibility] ?? null) === true || ($section[$visibility] ?? null) === '1')>Visible</option>
                        <option value="0" @selected(($section[$visibility] ?? null) === false || ($section[$visibility] ?? null) === '0')>Hidden</option>
                    </select>
                </label>
                @foreach (config('storefront-builders.'.$module.'.images') as $field => $label)
                    @include('cms.builder-image', ['name' => $key.'['.$field.']', 'path' => $section[$field] ?? null, 'label' => $label])
                @endforeach
                <details class="full">
                    <summary>{{ $module === 'header' ? 'Header and action wording' : 'Footer and newsletter wording' }}</summary>
                    @foreach (config('storefront-builders.'.$module.'.wording') as $wording)
                        <label>{{ str($wording)->after('.')->headline() }}
                            <input name="{{ $key }}[wording][{{ $wording }}]" value="{{ $section['wording'][$wording] ?? '' }}" maxlength="1000">
                        </label>
                    @endforeach
                </details>
            </div>
        @endif
        @if ($module === 'footer')
            <div data-types="payment" class="full">
                @include('cms.builder-image', ['name' => $key.'[image]', 'path' => $section['image'] ?? null, 'label' => 'Payment image'])
                <label>Image description <input name="{{ $key }}[alt]" value="{{ $section['alt'] ?? '' }}" maxlength="250"></label>
            </div>
        @endif
        @if ($module !== 'header')
            <div class="full storefront-nested-actions" data-storefront-nested hidden>
                <span data-storefront-child-count></span>
                <button type="button" class="quiet" data-add-child>{{ $module === 'footer' ? 'Add column link' : 'Add dropdown link' }}</button>
            </div>
        @endif
    </div>
</div>
