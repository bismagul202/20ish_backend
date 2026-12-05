@extends('cms.layout')
@section('title', 'Website settings')
@section('content')
    <header class="dashboard-heading">
        <div>
            <h1>Website settings</h1>
            <p class="muted">Manage site identity, menus, announcement, footer and business information.</p>
        </div>
        <a class="button quiet" href="{{ route('cms.copy', ['group' => 'site']) }}">Edit site wording</a>
    </header>
    <nav class="photo-actions" aria-label="Storefront builders">
        @foreach (\App\Http\Controllers\StorefrontBuilderContent::MODULES as $module => $title)
            <a class="button quiet" href="{{ route('cms.website.builders.edit', $module) }}">{{ $title }}</a>
        @endforeach
    </nav>
    <nav class="photo-actions" aria-label="Website configuration">
        <a class="button" href="{{ route('cms.website.configuration.edit', 'appearance') }}">Appearance</a>
        <a class="button quiet" href="{{ route('cms.website.configuration.edit', 'global') }}">Global settings</a>
        <a class="button quiet" href="{{ route('cms.metadata.edit') }}">SEO and indexing</a>
        <a class="button quiet" href="{{ route('cms.website.redirects') }}">URL redirects</a>
        @can('manage-cms-staff')
            <a class="button quiet" href="{{ route('cms.email.index') }}">Email management</a>
        @endcan
    </nav>
    @php($value = fn (string $field, mixed $default = '') => old("settings.$field", $settings[$field] ?? $default))
    <form class="panel" action="{{ route('cms.website.update') }}" method="post" id="website-settings">
        @csrf
        <input type="hidden" name="revision" value="{{ $profile->revision }}">
        <details class="builder-section" open>
            <summary><strong>Brand and appearance</strong></summary>
            <div class="builder-fields fields">
                <label>Website name <input name="settings[name]" value="{{ $value('name') }}" maxlength="100" placeholder="20ISH"></label>
                <label>Tagline <input name="settings[tagline]" value="{{ $value('tagline') }}" maxlength="160"></label>
                <label>Primary colour <input name="settings[primary_color]" value="{{ $value('primary_color') }}" placeholder="#672536" pattern="#[0-9a-fA-F]{6}"></label>
                <label>Secondary colour <input name="settings[secondary_color]" value="{{ $value('secondary_color') }}" placeholder="#25265b" pattern="#[0-9a-fA-F]{6}"></label>
                <label>Typography
                    <select name="settings[font]">
                        <option value="">Storefront default</option>
                        <option value="system" @selected($value('font') === 'system')>System sans-serif</option>
                        <option value="serif" @selected($value('font') === 'serif')>Serif</option>
                    </select>
                </label>
                <p>Currency <strong>GBP</strong></p>
                <label>Header logo width (px) <input type="number" name="settings[header_logo_width]" value="{{ $value('header_logo_width') }}" min="36" max="200"></label>
                <label>Footer logo width (px) <input type="number" name="settings[footer_logo_width]" value="{{ $value('footer_logo_width') }}" min="36" max="240"></label>
                <div class="photo-actions full">
                    <a href="{{ route('cms.section', ['banners', 'placement' => 'site-logo']) }}">Header logo</a>
                    <a href="{{ route('cms.section', ['banners', 'placement' => 'footer-logo']) }}">Footer logo</a>
                    <a href="{{ route('cms.section', ['banners', 'placement' => 'site-icon']) }}">Browser tab icon</a>
                </div>
            </div>
        </details>
        <details class="builder-section">
            <summary><strong>Announcement and footer colours</strong></summary>
            <div class="builder-fields fields">
                <label>Announcement bar
                    <select name="settings[announcement_visible]">
                        <option value="1" @selected((bool) $value('announcement_visible', true))>Visible</option>
                        <option value="0" @selected(! (bool) $value('announcement_visible', true))>Hidden</option>
                    </select>
                </label>
                <label>Announcement title <input name="settings[announcement_title]" value="{{ $value('announcement_title') }}" maxlength="100"></label>
                <label>Announcement text <input name="settings[announcement_text]" value="{{ $value('announcement_text') }}" maxlength="300"></label>
                <label>Announcement link <input name="settings[announcement_url]" value="{{ $value('announcement_url') }}" maxlength="500"></label>
                <label>Announcement background <input name="settings[announcement_color]" value="{{ $value('announcement_color') }}" pattern="#[0-9a-fA-F]{6}"></label>
                <label>Footer background <input name="settings[footer_background]" value="{{ $value('footer_background') }}" pattern="#[0-9a-fA-F]{6}"></label>
                <label>Footer text colour <input name="settings[footer_color]" value="{{ $value('footer_color') }}" pattern="#[0-9a-fA-F]{6}"></label>
                <a href="{{ route('cms.copy', ['group' => 'footer']) }}">Edit footer wording</a>
            </div>
        </details>
        @foreach (['header' => 'Desktop navigation', 'mobile' => 'Mobile navigation', 'footer' => 'Footer links', 'social' => 'Social and external links'] as $menu => $heading)
            <details class="builder-section" data-menu="{{ $menu }}">
                <summary><strong>{{ $heading }}</strong></summary>
                <div class="builder-fields">
                    @if ($menu !== 'social')
                        <div class="checks"><label><input type="checkbox" name="settings[custom_{{ $menu }}]" value="1" @checked((bool) $value("custom_$menu"))> Use this menu</label></div>
                    @endif
                    <p class="muted">{{ $menu === 'footer' ? 'Use a shared group name to put links in the same column.' : ($menu === 'social' ? 'These links appear on the contact page and in the footer.' : 'Use a shared group name to put links in the same dropdown.') }}</p>
                    <div data-rows>
                        @foreach ($value("{$menu}_links", []) as $index => $item)
                            @include('cms.website-link', ['base' => "settings[{$menu}_links][$index]"])
                        @endforeach
                    </div>
                    <template>@include('cms.website-link', ['base' => "settings[{$menu}_links][NEW]", 'item' => []])</template>
                    <button class="quiet" type="button" data-add>Add link</button>
                </div>
            </details>
        @endforeach
        <details class="builder-section">
            <summary><strong>Business information and default SEO</strong></summary>
            <div class="builder-fields fields">
                @can('manage-cms-staff')
                    <p><a href="{{ route('cms.website.configuration.edit', 'global') }}#business-email">Manage public email addresses</a></p>
                @endcan
                <label>Phone <input type="tel" name="settings[phone]" value="{{ $value('phone') }}" maxlength="35"></label>
                <label>Address <textarea name="settings[address]" rows="3" maxlength="350">{{ $value('address') }}</textarea></label>
                <label>Business hours <textarea name="settings[hours]" rows="3" maxlength="250">{{ $value('hours') }}</textarea></label>
                <label>Default meta title <input name="settings[seo_title]" value="{{ $value('seo_title') }}" maxlength="150"></label>
                <label>Default meta description <textarea name="settings[seo_description]" rows="3" maxlength="255">{{ $value('seo_description') }}</textarea></label>
            </div>
        </details>
        @can('manage-cms-staff')
            <details class="builder-section">
                <summary><strong>Maintenance mode</strong></summary>
                <div class="builder-fields fields">
                    <label>Public storefront
                        <select name="settings[maintenance]">
                            <option value="0" @selected(! (bool) $value('maintenance'))>Open</option>
                            <option value="1" @selected((bool) $value('maintenance'))>Maintenance</option>
                        </select>
                    </label>
                    <label>Maintenance heading <input name="settings[maintenance_title]" value="{{ $value('maintenance_title') }}" maxlength="100"></label>
                    <label class="full">Maintenance message <textarea name="settings[maintenance_message]" maxlength="400" rows="3">{{ $value('maintenance_message') }}</textarea></label>
                </div>
            </details>
        @endcan
        <p id="website-settings-status" role="status" class="muted"></p>
        <div class="photo-actions">
            <button class="quiet" name="intent" value="draft">Save draft</button>
            <button class="quiet" name="intent" value="preview">Save and preview</button>
            <button name="intent" value="publish">Publish settings</button>
        </div>
    </form>
    <script type="module">
        const form = document.getElementById('website-settings');
        const status = document.getElementById('website-settings-status');
        let index = Date.now();
        form.addEventListener('click', (event) => {
            const button = event.target.closest('button');
            const menu = button?.closest('[data-menu]');
            if (!menu) return;
            const rows = menu.querySelector('[data-rows]');
            if (button.matches('[data-add]')) {
                if (rows.children.length >= 50) {
                    status.textContent = 'This menu can contain up to 50 links.';
                    return;
                }
                const template = document.createElement('template');
                template.innerHTML = menu.querySelector('template').innerHTML.replaceAll('[NEW]', `[${index++}]`);
                rows.append(template.content);
                rows.lastElementChild.querySelector('input').focus();
                status.textContent = 'Link added.';
                return;
            }
            const row = button.closest('[data-row]');
            if (button.matches('[data-remove]')) {
                row.remove();
                menu.querySelector('[data-add]').focus();
                status.textContent = 'Link removed.';
            } else if (button.matches('[data-up]') && row.previousElementSibling) {
                row.previousElementSibling.before(row);
                button.focus();
                status.textContent = 'Link moved up.';
            } else if (button.matches('[data-down]') && row.nextElementSibling) {
                row.nextElementSibling.after(row);
                button.focus();
                status.textContent = 'Link moved down.';
            }
        });
    </script>
@endsection
