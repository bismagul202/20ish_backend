const form = document.querySelector('[data-site-configuration]');
const iframe = form?.querySelector('[data-storefront-preview]');
const previewContainer = form?.querySelector('[data-preview-container]');
const previewStatus = form?.querySelector('[data-preview-status]');
const media = document.querySelector('[data-site-media]');
let width = 1440;
let timer;
let pendingPreview;
let activeField;
let mediaPage = 1;
let mediaRequest;
let dirty = false;

function fitPreview() {
    if (!previewContainer?.clientWidth) return;
    const scale = Math.min(1, previewContainer.clientWidth / width);
    Object.assign(iframe.style, {
        width: `${width}px`,
        height: `${previewContainer.clientHeight / scale}px`,
        left: `${(previewContainer.clientWidth - width * scale) / 2}px`,
        transform: `scale(${scale})`,
    });
}

if (previewContainer) new ResizeObserver(fitPreview).observe(previewContainer);

function refreshPreview() {
    dirty = true;
    if (!iframe) return;
    clearTimeout(timer);
    pendingPreview?.abort();
    timer = setTimeout(async () => {
        const request = new AbortController();
        pendingPreview = request;
        previewStatus.textContent = 'Updating preview…';
        try {
            const response = await fetch(form.dataset.previewEndpoint, {
                method: 'POST', headers: { Accept: 'application/json' },
                body: new FormData(form), signal: request.signal,
            });
            if (!response.ok) throw new Error('Check the settings highlighted by your browser.');
            const { token } = await response.json();
            iframe.src = `/?preview=appearance&state=${encodeURIComponent(token)}`;
            previewStatus.textContent = 'Showing unsaved changes';
        } catch (error) {
            if (!request.signal.aborted) previewStatus.textContent = error.message;
        }
    }, 350);
}

function setImage(field, asset) {
    field.querySelector('[data-media-path]').value = asset?.id ?? '';
    const img = field.querySelector('[data-media-preview]');
    img.hidden = !asset;
    if (asset) img.src = asset.url;
    else img.removeAttribute('src');
    field.querySelector('[data-media-clear]').hidden = !asset;
    const removal = field.querySelector('[data-media-remove]');
    if (removal) removal.value = asset ? '0' : '1';
    renderSeoPreview();
    refreshPreview();
}

async function loadMedia() {
    mediaRequest?.abort();
    const request = new AbortController();
    mediaRequest = request;
    const results = media.querySelector('[data-site-media-results]');
    const status = media.querySelector('[data-site-media-status]');
    const query = new URLSearchParams({ page: mediaPage, q: media.querySelector('[data-site-media-search]').value });
    status.textContent = 'Loading images…';
    try {
        const response = await fetch(`${media.dataset.libraryUrl}?${query}`, {
            headers: { Accept: 'application/json' }, signal: request.signal,
        });
        if (!response.ok) throw new Error('Media Library could not load.');
        const page = await response.json();
        results.replaceChildren();
        for (const asset of page.data) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'quiet';
            const image = document.createElement('img');
            image.src = asset.url;
            image.alt = '';
            button.append(image, asset.title || asset.alt || asset.path);
            button.addEventListener('click', () => { setImage(activeField, asset); media.close(); });
            results.append(button);
        }
        status.textContent = page.data.length ? `Page ${page.current_page} of ${page.last_page}` : 'No matching images.';
        media.querySelector('[data-site-media-page="-1"]').disabled = !page.prev_page_url;
        media.querySelector('[data-site-media-page="1"]').disabled = !page.next_page_url;
    } catch (error) {
        if (!request.signal.aborted) status.textContent = error.message;
    }
}

let searchTimer;
media?.querySelector('[data-site-media-search]').addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { mediaPage = 1; loadMedia(); }, 180);
});

document.addEventListener('click', (event) => {
    const control = event.target.closest('button');
    if (!control) return;
    const group = control.dataset.appearanceGroup;
    const panel = control.dataset.appearancePanel;
    if (group !== undefined) {
        for (const choice of form.querySelectorAll('[data-appearance-group]')) choice.setAttribute('aria-pressed', String(choice === control));
        for (const fields of form.querySelectorAll('[data-appearance-fields]')) fields.hidden = fields.dataset.appearanceFields !== group;
        form.querySelector('.appearance-workspace').dataset.activePanel = 'editor';
    }
    if (panel) form.querySelector('.appearance-workspace').dataset.activePanel = panel;
    if (control.dataset.previewWidth) {
        width = Number(control.dataset.previewWidth);
        for (const choice of form.querySelectorAll('[data-preview-width]')) choice.setAttribute('aria-pressed', String(choice === control));
        fitPreview();
    }
    if (control.matches('[data-appearance-reset]')) {
        const field = control.closest('[data-appearance-field]');
        field.querySelector('[data-appearance-value]').value = '';
        const color = field.querySelector('[data-appearance-color]');
        if (color) color.value = control.dataset.default;
        refreshPreview();
    }
    if (control.matches('[data-media-pick]')) {
        activeField = control.closest('[data-media-field]');
        mediaPage = 1;
        media.querySelector('[data-site-media-search]').value = '';
        media.showModal();
        loadMedia();
    }
    if (control.matches('[data-media-clear]')) setImage(control.closest('[data-media-field]'), null);
    if (control.dataset.siteMediaPage) {
        mediaPage += Number(control.dataset.siteMediaPage);
        loadMedia();
    }
    if (control.dataset.editorDialog) document.querySelector(`[data-builder-${control.dataset.editorDialog}]`)?.showModal();
    if (control.matches('[data-close-editor-dialog]')) control.closest('dialog').close();
});

form?.addEventListener('input', (event) => {
    const field = event.target.closest('[data-appearance-field]');
    if (field) {
        const color = field.querySelector('[data-appearance-color]');
        const value = field.querySelector('[data-appearance-value]');
        if (event.target === color) value.value = color.value;
        else if (color && /^#[\da-f]{6}$/i.test(value.value)) color.value = value.value;
    }
    if (!event.target.closest('dialog')) refreshPreview();
});
form?.addEventListener('submit', () => { dirty = false; });
window.addEventListener('beforeunload', (event) => { if (dirty) event.preventDefault(); });

function renderSeoPreview() {
    if (!form?.querySelector('[data-seo-preview]')) return;
    for (const counter of form.querySelectorAll('[data-seo-count]')) {
        counter.textContent = `${form.elements[counter.dataset.seoCount].value.length} characters · aim for about ${counter.dataset.guide}`;
    }
    const text = {
        title: form.elements.title.value || form.dataset.defaultTitle,
        description: form.elements.description.value || form.dataset.defaultDescription,
    };
    text.og_title = form.elements.og_title.value || text.title;
    text.og_description = form.elements.og_description.value || text.description;
    for (const preview of form.querySelectorAll('[data-seo-preview]')) preview.textContent = text[preview.dataset.seoPreview];
    const image = form.querySelector('[data-seo-social-image]');
    const selected = form.querySelector('[data-media-preview]:not([hidden])')?.getAttribute('src') || image.dataset.defaultImage;
    image.hidden = !selected;
    if (selected) image.src = selected;
}
form?.addEventListener('input', renderSeoPreview);
renderSeoPreview();
