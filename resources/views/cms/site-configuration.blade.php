@extends('cms.layout', ['section' => 'website'])
@section('title', $builderTitle)
@section('builder-shell', $module === 'appearance' ? 'yes' : '')
@section('content')
    <form method="post" action="{{ route('cms.website.configuration.save', $module) }}" data-site-configuration data-builder-form
        @if ($module === 'appearance') data-preview-endpoint="{{ route('cms.website.configuration.preview-state', [], false) }}" @endif>
        @csrf
        <input type="hidden" name="revision" value="{{ $version }}">
        @include('cms.builder-toolbar', ['backUrl' => route('cms.website.edit'), 'backLabel' => 'Website settings', 'showBuilderSettings' => false, 'hideSavePreview' => true])
        @if ($module === 'appearance')
            <div class="builder-workspace appearance-workspace" data-active-panel="editor">
                <div class="builder-panel-switcher photo-actions">
                    <button type="button" class="quiet" data-appearance-panel="sections">Categories</button>
                    <button type="button" class="quiet" data-appearance-panel="preview">Preview</button>
                    <button type="button" class="quiet" data-appearance-panel="editor">Settings</button>
                </div>
                <aside class="panel builder-outline" aria-label="Appearance categories">
                    @foreach ($fields as $group => $items)
                        <button type="button" class="quiet appearance-category" data-appearance-group="{{ $loop->index }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $group }}</button>
                    @endforeach
                </aside>
                <section class="panel builder-preview" aria-label="Storefront preview">
                    @include('cms.builder-preview', ['previewUrl' => '/?preview=appearance'])
                </section>
                <section class="panel builder-inspector" aria-label="Appearance settings">
                    @foreach ($fields as $group => $items)
                        <section data-appearance-fields="{{ $loop->index }}" @if (!$loop->first) hidden @endif>
                            <h2>{{ $group }}</h2>
                            @foreach ($items as $key => $spec)
                                @php([$label, $default] = $spec)
                                @php($value = old('values.'.$key, $settings[$key] ?? null))
                                @php($kind = $spec[3] ?? null)
                                <div class="appearance-field" data-appearance-field>
                                    @if ($kind === 'image')
                                        @include('cms.builder-image', ['label' => $label, 'name' => 'values['.$key.']', 'path' => $value])
                                    @elseif ($kind === null)
                                        <label>{{ $label }}
                                            <span class="appearance-color">
                                                <input type="color" aria-label="{{ $label }} colour picker" value="{{ $value ?? $default }}" data-appearance-color>
                                                <input name="values[{{ $key }}]" value="{{ $value }}" placeholder="{{ $default }}" pattern="#[0-9a-fA-F]{6}" data-appearance-value>
                                            </span>
                                        </label>
                                    @elseif (is_string($kind[0]))
                                        <label>{{ $label }}
                                            <select name="values[{{ $key }}]" data-appearance-value>
                                                <option value="">Storefront default ({{ $default }})</option>
                                                @foreach ($kind as $option)<option @selected($value === $option)>{{ $option }}</option>@endforeach
                                            </select>
                                        </label>
                                    @else
                                        <label>{{ $label }}
                                            <input type="number" name="values[{{ $key }}]" value="{{ $value }}" placeholder="{{ $default }}" min="{{ $kind[0] }}" max="{{ $kind[1] }}" step="{{ $key === 'leading' ? '.05' : '1' }}" data-appearance-value>
                                        </label>
                                    @endif
                                    @if ($kind !== 'image')<button type="button" class="quiet" data-appearance-reset data-default="{{ $default }}">Reset</button>@endif
                                </div>
                            @endforeach
                        </section>
                    @endforeach
                </section>
            </div>
        @else
            <section class="panel">
                <h2>Identity and contact</h2>
                <p><a href="{{ route('cms.website.builders.edit', 'header') }}">Website name, logos, favicon and announcements</a> ·
                    <a href="{{ route('cms.website.builders.edit', 'footer') }}">Tagline, contact details, social links and newsletter</a></p>
                <div class="fields">
                    <label>Business name <input name="values[business_name]" value="{{ old('values.business_name', $settings['business_name'] ?? '') }}" maxlength="120"></label>
                    @include('cms.builder-image', ['label' => 'Default social sharing image', 'name' => 'values[social_image]', 'path' => old('values.social_image', $settings['social_image'] ?? null)])
                </div>
            </section>
            @can('manage-cms-staff')
                <section class="panel" id="business-email">
                    <h2>Business email addresses</h2>
                    <p>These addresses appear on the storefront and receive enquiries for the corresponding mailbox.</p>
                    <div class="fields">
                        @foreach (['hello' => 'General enquiries', 'support' => 'Customer support and returns', 'orders' => 'Order enquiries', 'partnerships' => 'Partnerships'] as $key => $label)
                            <label>{{ $label }}
                                <input type="email" name="values[{{ $key }}_email]" value="{{ old('values.'.$key.'_email', $settings[$key.'_email'] ?? '') }}"
                                    maxlength="254" placeholder="{{ config('business-email.mailboxes')[$key] }}">
                            </label>
                        @endforeach
                    </div>
                </section>
            @endcan
            <section class="panel">
                <h2>Store preferences</h2>
                <p>Currency GBP (£) · Locale English (United Kingdom)</p>
                <div class="fields">
                    <label>Business timezone <input name="values[timezone]" value="{{ old('values.timezone', $settings['timezone'] ?? '') }}" placeholder="Europe/London"></label>
                    <label>Default catalogue sorting
                        <select name="values[catalogue_sort]">
                            <option value="">Storefront default</option>
                            @foreach (['featured' => 'Featured', 'new' => 'New arrivals', 'trending' => 'Trending', 'bestsellers' => 'Best sellers', 'price-low' => 'Lowest price', 'price-high' => 'Highest price'] as $key => $label)
                                <option value="{{ $key }}" @selected(old('values.catalogue_sort', $settings['catalogue_sort'] ?? null) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="full">Catalogue message <input name="values[catalogue_message]" value="{{ old('values.catalogue_message', $settings['catalogue_message'] ?? '') }}" maxlength="250"></label>
                </div>
            </section>
            <section class="panel">
                <h2>Website features and indexing</h2>
                <div class="checks">
                    @foreach (['hide_wishlist' => 'Hide wishlist controls', 'noindex' => 'Discourage indexing across the storefront'] as $key => $label)
                        <label><input type="checkbox" name="values[{{ $key }}]" value="1" @checked(old('values.'.$key, $settings[$key] ?? false))> {{ $label }}</label>
                    @endforeach
                </div>
                <label>Product link sharing
                    <select name="values[hide_social_sharing]">
                        @php($sharing = old('values.hide_social_sharing', $settings['hide_social_sharing'] ?? null))
                        <option value="" @selected($sharing === null || $sharing === '')>Storefront default</option>
                        <option value="0" @selected((string) $sharing === '0')>Show copy link</option>
                        <option value="1" @selected((string) $sharing === '1')>Hide copy link</option>
                    </select>
                </label>
                <label>Additional robots.txt exclusions <textarea name="values[robots_disallow]" rows="4" placeholder="/example">{{ old('values.robots_disallow', $settings['robots_disallow'] ?? '') }}</textarea></label>
                <p>Enter one local path per line. <a href="/robots.txt">Robots.txt</a> · <a href="/sitemap.xml">XML sitemap</a></p>
            </section>
        @endif
        @include('cms.site-media-dialog')
    </form>
    <dialog class="panel builder-dialog" data-builder-history>
        <h2>Revisions</h2>
        @include('cms.builder-history')
        @if ($history->isEmpty())<p>No revisions yet.</p>@endif
        <button type="button" class="quiet" data-close-editor-dialog>Close</button>
    </dialog>
    <script type="module" src="/cms-site-configuration.js"></script>
@endsection
