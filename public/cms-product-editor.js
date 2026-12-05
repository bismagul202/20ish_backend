(() => {
    const form = document.querySelector('[data-product-editor]');
    if (!form) return;

    const title = form.querySelector('[data-product-title]');
    const slug = form.querySelector('[data-product-slug]');
    const preview = form.querySelector('[data-slug-preview]');

    function updateSlugPreview() {
        if (!preview) return;
        const suggested = title.value.normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase()
            .replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 138).replace(/-$/, '');
        const sample = slug.value || suggested;
        preview.textContent = sample ? 'Product URL: /products/' + sample : 'Leave blank to generate it automatically.';
    }

    title.addEventListener('input', updateSlugPreview);
    slug.addEventListener('input', updateSlugPreview);
    updateSlugPreview();

    const category = form.querySelector('[data-product-category]');
    const subcategory = form.querySelector('[data-product-subcategory]');
    const subcategoryOptions = form.querySelector('[data-product-subcategories]').content.querySelectorAll('option');
    category.addEventListener('change', () => {
        const options = category.value ? Array.from(subcategoryOptions).filter(option => option.dataset.root === category.value) : [];
        const label = !category.value ? 'Select a category first' : options.length ? 'Select a subcategory (optional)' : 'No subcategories available';
        subcategory.replaceChildren(new Option(label, ''), ...options.map(option => option.cloneNode(true)));
        subcategory.disabled = options.length === 0;
    });

    const style = form.querySelector('[data-option-style]');
    const newOptions = form.querySelector('[data-new-options]');
    const simpleStock = form.querySelector('[data-simple-stock]');
    const rows = form.querySelector('[data-option-rows]');
    const template = form.querySelector('[data-option-template]');
    const addOption = form.querySelector('[data-add-option]');
    let nextIndex = Math.max(-1, ...Array.from(rows.children, (row) => Number(row.dataset.index))) + 1;

    function syncOptions() {
        const simple = style.value === 'simple';
        const custom = style.value === 'variant_list';
        const axes = style.selectedOptions[0].dataset.axes.split(' ').filter(Boolean);
        newOptions.hidden = simple;
        if (simpleStock) {
            simpleStock.hidden = !simple;
            simpleStock.querySelector('input').disabled = !simple;
        }
        for (const row of rows.children) {
            for (const input of row.querySelectorAll('input')) {
                const field = input.closest('[data-axis]');
                const axis = field?.dataset.axis;
                const visible = !field || custom || axes.includes(axis);
                if (field) field.hidden = !visible;
                input.disabled = simple || !visible;
                input.required = !input.disabled && (
                    (custom && input.name.endsWith('[name]')) ||
                    (axis && axes.includes(axis) && input.name.endsWith('[' + axis + ']'))
                );
            }
        }
        addOption.disabled = rows.children.length >= 24;
    }

    style.addEventListener('change', syncOptions);
    addOption.addEventListener('click', () => {
        if (rows.children.length >= 24) return;
        const row = template.content.cloneNode(true);
        const index = String(nextIndex++);
        row.querySelector('[data-option-row]').dataset.index = index;
        for (const input of row.querySelectorAll('input[name]')) {
            input.name = input.name.replace('__INDEX__', index);
        }
        rows.append(row);
        syncOptions();
        rows.lastElementChild.querySelector('input:not([disabled])')?.focus();
    });
    rows.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-remove-option]');
        if (!remove) return;
        remove.closest('[data-option-row]').remove();
        syncOptions();
        addOption.focus();
    });
    syncOptions();

    const images = form.querySelector('[data-product-images]');
    const imageCount = form.querySelector('[data-photo-count]');
    const previews = form.querySelector('[data-photo-previews]');
    let photos = [];
    let urls = [];

    function renderPhotos() {
        const transfer = new DataTransfer();
        for (const file of photos) transfer.items.add(file);
        images.files = transfer.files;
        const total = photos.reduce((sum, file) => sum + file.size, 0);
        let error = '';
        if (photos.length > 8) error = 'Select at most 8 photos per save.';
        else if (photos.some((file) => file.size > 2 * 1024 ** 2)) error = 'Each photo must be 2 MB or smaller.';
        else if (total > 7 * 1024 ** 2) error = 'The selected photos exceed 7 MB in total.';
        images.setCustomValidity(error);

        for (const url of urls) URL.revokeObjectURL(url);
        urls = [];
        previews.replaceChildren();
        imageCount.hidden = photos.length === 0;
        previews.hidden = photos.length === 0;
        imageCount.textContent = error || photos.length + (photos.length === 1 ? ' photo selected' : ' photos selected');

        photos.forEach((file, index) => {
            const card = document.createElement('div');
            card.className = 'photo';
            const image = document.createElement('img');
            const url = URL.createObjectURL(file);
            urls.push(url);
            image.src = url;
            image.alt = '';
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'quiet';
            remove.textContent = 'Remove';
            remove.setAttribute('aria-label', 'Remove ' + file.name);
            remove.addEventListener('click', () => {
                photos.splice(index, 1);
                renderPhotos();
                images.focus();
            });
            card.append(image, remove);
            previews.append(card);
        });
    }

    images.addEventListener('change', () => {
        for (const file of images.files) {
            if (!photos.some((existing) => existing.name === file.name && existing.size === file.size && existing.lastModified === file.lastModified)) {
                photos.push(file);
            }
        }
        renderPhotos();
    });
})();
