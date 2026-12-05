@extends('cms.layout')
@section('title', 'Email template')
@section('content')
    <header class="dashboard-heading">
        <div><h1>{{ config('business-email.templates')[$template][0] }}</h1><p>{{ $published ? 'Published' : ($version ? 'Draft' : 'Default template') }}</p></div>
        <a class="button quiet" href="{{ route('cms.email.index') }}">Email management</a>
    </header>
    <form method="post" action="{{ route('cms.email.templates.save', $template) }}" class="panel" data-site-configuration>
        @csrf
        <input type="hidden" name="revision" value="{{ $version }}">
        <div class="fields">
            <label>Subject <input name="subject" maxlength="150" value="{{ old('subject', $values['subject']) }}" required></label>
            <label>Heading <input name="heading" maxlength="150" value="{{ old('heading', $values['heading']) }}" required></label>
            <label class="full">Message body <textarea name="body" maxlength="8000" rows="9" required>{{ old('body', $values['body']) }}</textarea></label>
            @php($tokens = array_map(fn ($variable) => '{{'.$variable.'}}', \App\Services\BusinessEmailService::VARIABLES))
            <p class="full">Variables <code>{{ implode(' ', $tokens) }}</code></p>
            @include('cms.builder-image', ['label' => 'Brand logo', 'name' => 'logo', 'path' => old('logo', $values['logo'])])
            <label>Footer <textarea name="footer" maxlength="300" rows="3">{{ old('footer', $values['footer']) }}</textarea></label>
            <label>Button label <input name="cta_label" maxlength="80" value="{{ old('cta_label', $values['cta_label']) }}"></label>
            <label>Button destination <input name="cta_path" maxlength="200" placeholder="/contact" value="{{ old('cta_path', $values['cta_path']) }}"></label>
        </div>
        <div class="photo-actions">
            <button type="submit" class="quiet" formaction="{{ route('cms.email.templates.preview', $template) }}" formtarget="email-preview">Preview edits</button>
            <button name="intent" value="reset" class="quiet" formnovalidate>Reset draft to defaults</button>
            <button name="intent" value="draft" class="quiet">Save draft</button>
            <button name="intent" value="publish">Publish template</button>
        </div>
        @include('cms.site-media-dialog')
    </form>
    <section class="panel">
        <h2>Template preview</h2>
        <div class="photo-actions">
            <button type="button" class="quiet" data-email-preview-width="600" aria-pressed="true">Desktop</button>
            <button type="button" class="quiet" data-email-preview-width="390" aria-pressed="false">Mobile</button>
        </div>
        <iframe id="email-preview" name="email-preview" title="Email template preview" sandbox
            style="display:block;width:600px;max-width:100%;height:460px;margin:1rem auto 0;border:1px solid var(--line)"
            src="{{ route('cms.email.templates.preview', $template) }}"></iframe>
    </section>
    <script type="module" src="/cms-site-configuration.js"></script>
    <script type="module">
        const frame = document.querySelector('#email-preview');
        const choices = document.querySelectorAll('[data-email-preview-width]');
        for (const button of choices) button.addEventListener('click', () => {
            frame.style.width = button.dataset.emailPreviewWidth + 'px';
            for (const choice of choices) choice.setAttribute('aria-pressed', String(choice === button));
        });
    </script>
@endsection
