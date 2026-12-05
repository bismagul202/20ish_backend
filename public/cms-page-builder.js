const workspace = document.querySelector('[data-builder]');
const form = workspace.closest('form');
const storefrontModule = workspace.dataset.storefrontModule;
const outline = workspace.querySelector('[data-outline]') ?? workspace.querySelector('[data-section-fields]');
const expandedRows = new Set();
let menuView = 'desktop';
const fields = workspace.querySelector('[data-section-fields]');
const template = workspace.querySelector('[data-section-template]');
const types = JSON.parse(workspace.dataset.typesList);
const status = workspace.querySelector('[data-builder-status]');
const library = workspace.querySelector('[data-section-library]');
const media = workspace.querySelector('[data-media-dialog]');
const mediaStatus = media.querySelector('[data-media-status]');
const mediaResults = media.querySelector('[data-media-results]');
const mediaSearch = media.querySelector('[data-media-search]');
const preview = workspace.querySelector('[data-storefront-preview]');
const previewContainer = workspace.querySelector('[data-preview-container]');
let previewWidth = 1440;
let previewHighlight;
const panelButtons = workspace.querySelectorAll('[data-builder-panel]');

function setActivePanel(panel) {
    workspace.dataset.activePanel = panel;
    for (const button of panelButtons) {
        button.setAttribute('aria-pressed', String(button.dataset.builderPanel === panel));
    }
}

for (const button of panelButtons) {
    button.addEventListener('click', () => setActivePanel(button.dataset.builderPanel));
}

function fitPreview() {
    const scale = Math.min(1, previewContainer.clientWidth / previewWidth);
    if (!scale) return;
    preview.style.width = `${previewWidth}px`;
    preview.style.height = `${previewContainer.clientHeight / scale}px`;
    preview.style.transform = `scale(${scale})`;
    preview.style.left = `${(previewContainer.clientWidth - previewWidth * scale) / 2}px`;
}

if (previewContainer) {
    const resize = new ResizeObserver(fitPreview);
    resize.observe(previewContainer);
    fitPreview();
}
const destinationName = (choice) => choice.label + ' · ' + choice.url;
const destinations = JSON.parse(workspace.querySelector('[data-destination-options]').textContent);
for (const [group, choices] of Object.entries(destinations)) {
    const list = document.getElementById(`builder-destinations-${group}`);
    for (const choice of Object.values(choices)) {
        const option = document.createElement('option');
        option.value = destinationName(choice);
        list.append(option);
    }
}
let selected;
let dragged;
let activeMedia;
let mediaPage = 1;
let mediaRequest;
let index = Date.now();
let dirty = false;

const id = (section) => section.querySelector('[data-id]').value;
const type = (section) => section.querySelector('[data-type]').value;
const sectionTitle = (section) => section.querySelector('[data-section-title]')?.value.trim() || types[type(section)];
const setDirty = () => {
    dirty = true;
    workspace.querySelector('[data-storefront-save-state]')?.replaceChildren('Unsaved changes');
    queuePreview();
};

function button(text, action, label = text) {
    const element = document.createElement('button');
    element.type = 'button';
    element.className = 'quiet';
    element.dataset.action = action;
    element.textContent = text;
    element.setAttribute('aria-label', label);
    element.title = label;
    return element;
}

function storefrontSiblings(section) {
    const parent = section.querySelector('[data-storefront-parent]')?.value || '';
    const menu = section.querySelector('[data-storefront-menu]')?.value;
    return [...fields.children].filter((item) => {
        const itemParent = item.querySelector('[data-storefront-parent]')?.value || '';
        const itemMenu = item.querySelector('[data-storefront-menu]')?.value;
        return parent === itemParent && (menu ? menu === itemMenu : type(section) === type(item));
    });
}

function syncStorefrontParents() {
    const sections = [...fields.children];
    const sectionById = new Map(sections.map((section) => [id(section), section]));
    for (const section of sections) {
        const picker = section.querySelector('[data-storefront-parent]');
        if (!picker || picker.disabled) continue;
        const current = picker.value;
        const menu = section.querySelector('[data-storefront-menu]')?.value;
        const parentTypes = menu ? ['dropdown', 'mega', 'group'] : ['column'];
        picker.replaceChildren(new Option(menu ? 'Top level' : 'Choose a column', ''));
        for (const candidate of sections) {
            if (candidate === section || !parentTypes.includes(type(candidate))
                || menu !== candidate.querySelector('[data-storefront-menu]')?.value) continue;
            const ancestors = new Set([id(section)]);
            let ancestor = candidate;
            while (ancestor && !ancestors.has(id(ancestor))) {
                ancestors.add(id(ancestor));
                ancestor = sectionById.get(ancestor.querySelector('[data-storefront-parent]')?.value);
            }
            if (ancestor) continue;
            picker.add(new Option(sectionTitle(candidate), id(candidate)));
        }
        if ([...picker.options].some((option) => option.value === current)) picker.value = current;
    }
}

function renderStorefrontRows() {
    syncStorefrontParents();
    const rowsByParent = new Map();
    for (const row of fields.children) {
        row.hidden = true;
        if (storefrontModule === 'navigation' && row.querySelector('[data-storefront-menu]').value !== menuView) continue;
        const parent = row.querySelector('[data-storefront-parent]')?.value || '';
        if (!rowsByParent.has(parent)) rowsByParent.set(parent, []);
        rowsByParent.get(parent).push(row);
    }
    let order = 0;

    function showRows(parent, depth, show, published) {
        const structure = document.createElement('ul');
        for (const row of rowsByParent.get(parent) ?? []) {
            const key = id(row);
            const expanded = expandedRows.has(key);
            const locked = type(row).startsWith('native-');
            const visible = row.querySelector('[data-enabled]').value === '1';
            const children = rowsByParent.get(key) ?? [];
            const siblings = storefrontSiblings(row);
            const controls = row.querySelector('.storefront-row-actions');
            const destination = row.querySelector('[data-destination]');
            const linkType = destination?.querySelector('[data-link-type]').value;
            const reference = destination?.querySelector('[data-link-ref]').value;
            const path = destinations[linkType]?.[reference]?.url
                ?? (['internal', 'external'].includes(linkType) ? destination.querySelector('[data-manual-link] input').value : '');
            row.dataset.key = key;
            row.hidden = !show;
            row.style.order = order++;
            row.style.setProperty('--row-depth', Math.min(depth, 4));
            row.toggleAttribute('data-row-open', expanded);
            row.querySelector('[data-storefront-row-editor]').hidden = !expanded;
            row.querySelector('[data-action="select"]').setAttribute('aria-expanded', String(expanded));
            row.querySelector('[data-storefront-row-title]').textContent = sectionTitle(row);
            row.querySelector('[data-storefront-row-destination]').textContent = path || types[type(row)];
            controls.hidden = locked;
            row.querySelector('.builder-drag').hidden = locked;
            const visibility = row.querySelector('[data-action="visibility"]');
            visibility.textContent = visible ? 'Visible' : 'Hidden';
            visibility.setAttribute('aria-label', visible ? 'Hide item' : 'Show item');
            visibility.setAttribute('aria-pressed', String(visible));
            row.querySelector('[data-action="up"]').disabled = siblings[0] === row;
            row.querySelector('[data-action="down"]').disabled = siblings.at(-1) === row;
            const nested = row.querySelector('[data-storefront-nested]');
            if (nested) {
                nested.hidden = storefrontModule === 'footer' ? type(row) !== 'column' : false;
                nested.querySelector('[data-storefront-child-count]').textContent = children.length === 1 ? '1 nested item' : `${children.length} nested items`;
            }
            const substructure = showRows(key, depth + 1, show && expanded, published && visible);
            if (published && visible) {
                const entry = document.createElement('li');
                entry.textContent = sectionTitle(row);
                if (substructure.childElementCount) entry.append(substructure);
                structure.append(entry);
            }
        }
        return structure;
    }

    const structure = showRows('', 0, true, true);
    const summary = workspace.querySelector('[data-storefront-structure]');
    summary.replaceChildren(...structure.children);
    workspace.querySelector('[data-empty-section]').hidden = Boolean(rowsByParent.get('')?.length);
}

function render() {
    if (storefrontModule) {
        renderStorefrontRows();
        return;
    }
    outline.replaceChildren();
    const sections = [...fields.children].filter((section) => !section.hasAttribute('data-outline-hidden'));
    if (!sections.some((section) => id(section) === selected)) selected = sections[0] && id(sections[0]);

    for (const section of sections) {
        const title = sectionTitle(section);
        const item = document.createElement('li');
        item.dataset.key = id(section);
        const sectionType = types[type(section)];
        const open = button(sectionType, 'select');
        if (title !== sectionType) {
            const heading = document.createElement('small');
            heading.textContent = title;
            open.append(heading);
            open.setAttribute('aria-label', `${sectionType}: ${title}`);
            open.title = `${sectionType}: ${title}`;
        }
        const menu = section.querySelector('[data-storefront-menu]')?.value;
        const parent = section.querySelector('[data-storefront-parent]')?.selectedOptions[0];
        if (menu || parent?.value) {
            const placement = document.createElement('small');
            placement.textContent = [menu === 'desktop' ? 'Desktop' : menu === 'mobile' ? 'Mobile' : '', parent?.value ? parent.textContent : ''].filter(Boolean).join(' / ');
            open.append(placement);
        }
        open.classList.add('builder-section-name');
        open.setAttribute('aria-expanded', String(selected === id(section)));
        const controls = document.createElement('div');
        controls.className = 'photo-actions';
        const visible = section.querySelector('[data-enabled]').value === '1';
        const handle = document.createElement('span');
        handle.textContent = '⠿';
        handle.title = 'Drag to reorder';
        handle.setAttribute('aria-hidden', 'true');
        const single = workspace.hasAttribute('data-single-section');
        const fixed = single || (workspace.dataset.storefrontModule && type(section).startsWith('native-'));
        handle.draggable = !fixed;
        handle.className = 'builder-drag';
        handle.hidden = Boolean(fixed);
        if (!fixed) {
            controls.append(button('↑', 'up', 'Move up'), button('↓', 'down', 'Move down'),
                button(visible ? 'Hide' : 'Show', 'visibility'));
        }
        if (!single && !type(section).startsWith('native-')) {
            if (workspace.dataset.captureUrl && ['promotion', 'cta', 'content', 'rich-text', 'image-text'].includes(type(section))
                && !section.querySelector('[data-shared-section]')?.value) controls.append(button('Save as reusable', 'capture'));
            if (!workspace.dataset.storefrontModule) controls.append(button('Duplicate', 'duplicate'));
            controls.append(button('Delete', 'remove'));
        }
        const row = document.createElement('div');
        row.className = 'builder-outline-row';
        row.append(handle, open);
        item.append(row);
        if (controls.childElementCount) item.append(controls);
        outline.append(item);
        section.hidden = selected !== id(section);
        section.querySelector('[data-section-heading]').textContent = types[type(section)];
    }
    workspace.querySelector('[data-empty-section]').hidden = !!selected;
    focusPreview();
}

function initialize(section) {
    for (const group of section.querySelectorAll('[data-types]')) {
        group.hidden = group.hasAttribute('data-legacy-replaced') || !group.dataset.types.split(' ').includes(type(section));
        if (group.hidden) {
            for (const control of group.querySelectorAll('input, textarea, select')) {
                if (!control.value || control.value === '0') control.disabled = true;
            }
        }
    }
    for (const select of section.querySelectorAll('[data-ordered]')) {
        const choices = JSON.parse(select.dataset.values);
        const sorted = choices.map((value) => [...select.options].find((option) => option.value === value)).filter(Boolean);
        for (const option of sorted.reverse()) {
            select.prepend(option);
            option.selected = true;
        }
        showOrder(select);
        select.addEventListener('change', () => showOrder(select));
    }
    section.querySelectorAll('[data-destination]').forEach(initializeDestination);
    initializeCards(section);
    initializeItems(section);
}

function initializeDestination(editor) {
    const type = editor.querySelector('[data-link-type]');
    const entity = editor.querySelector('[data-entity-picker]');
    const search = editor.querySelector('[data-entity-search]');
    const ref = editor.querySelector('[data-link-ref]');
    const manual = editor.querySelector('[data-manual-link]');
    const url = manual.querySelector('input');
    function sync() {
        const choices = destinations[type.value];
        entity.hidden = !choices;
        manual.hidden = !['internal', 'external'].includes(type.value);
        url.disabled = manual.hidden && type.value !== 'legacy';
        ref.disabled = !choices;
        search.setAttribute('list', choices ? `builder-destinations-${type.value}` : '');
        search.value = choices?.[ref.value] ? destinationName(choices[ref.value]) : '';
    }
    type.addEventListener('change', () => { ref.value = ''; sync(); });
    search.addEventListener('input', () => {
        const match = Object.entries(destinations[type.value] ?? {}).find(([, choice]) => destinationName(choice) === search.value);
        ref.value = match?.[0] ?? '';
    });
    sync();
}

function cardInputs(card) {
    return [...card.querySelectorAll('input[name], textarea[name], select[name]')];
}

function appendCard(editor, original = null, interactive = true) {
    const list = editor.querySelector('[data-card-list]');
    if (list.children.length >= 30) return;
    const markup = document.createElement('template');
    markup.innerHTML = editor.querySelector('[data-card-template]').innerHTML.replaceAll('[CARD]', `[${index++}]`);
    const card = markup.content.firstElementChild;
    if (original) {
        const inputs = cardInputs(card);
        cardInputs(original).forEach((input, position) => { inputs[position].value = input.value; });
        const mediaFields = card.querySelectorAll('[data-media-field]');
        original.querySelectorAll('[data-media-field]').forEach((field, position) => {
            const image = field.querySelector('[data-media-preview]');
            updateMediaField(mediaFields[position], field.querySelector('[data-media-path]').value, image.hidden ? '' : image.getAttribute('src'));
        });
    }
    initializeCardGroup(card, editor);
    card.querySelector('[data-card-id]').value = globalThis.crypto?.randomUUID?.() ?? `item-${Date.now()}-${index}`;
    card.querySelector('summary').textContent = card.querySelector('[data-card-title]').value || 'New item';
    card.querySelectorAll('[data-destination]').forEach(initializeDestination);
    if (original?.parentElement === list) original.after(card);
    else list.append(card);
    editor.querySelector('[data-cards-present]').disabled = false;
    if (interactive) {
        card.open = true;
        card.querySelector('[data-card-title]').focus();
        setDirty();
    }
}

function initializeCardGroup(card, editor) {
    const sectionType = type(editor.closest('[data-section]'));
    const group = card.querySelector('[data-card-group]');
    const role = group.querySelector('select');
    group.hidden = !['signature', 'native-collections'].includes(sectionType);
    role.disabled = group.hidden;
    const mobile = card.querySelector('[data-card-mobile]');
    const syncMedia = () => {
        mobile.hidden = role.value !== 'collage';
        mobile.querySelector('input').disabled = mobile.hidden;
    };
    role.addEventListener('change', syncMedia);
    syncMedia();
}

function initializeCards(section) {
    const editor = section.querySelector('[data-card-editor]');
    if (!editor || editor.hidden) return;
    const list = editor.querySelector('[data-card-list]');
    for (const card of list.children) initializeCardGroup(card, editor);
    let draggedCard;
    editor.querySelector('[data-add-card]').addEventListener('click', () => appendCard(editor));
    editor.addEventListener('click', (event) => {
        const action = event.target.closest('[data-card-action]');
        if (!action) return;
        const card = action.closest('[data-card]');
        switch (action.dataset.cardAction) {
            case 'duplicate': appendCard(editor, card); return;
            case 'remove': card.remove(); break;
            case 'up': card.previousElementSibling?.before(card); break;
            case 'down': card.nextElementSibling?.after(card); break;
        }
        setDirty();
    });
    editor.addEventListener('input', (event) => {
        if (event.target.matches('[data-card-title]')) {
            event.target.closest('[data-card]').querySelector('summary').textContent = event.target.value || 'New item';
        }
    });
    list.addEventListener('dragstart', (event) => {
        draggedCard = event.target.closest('[data-card]');
        if (draggedCard) event.dataTransfer.setData('text/plain', draggedCard.querySelector('[data-card-id]').value);
    });
    list.addEventListener('dragover', (event) => { if (draggedCard) event.preventDefault(); });
    list.addEventListener('dragend', () => { draggedCard = null; });
    list.addEventListener('drop', (event) => {
        const target = event.target.closest('[data-card]');
        if (!draggedCard || !target || target === draggedCard) return;
        event.preventDefault();
        const bounds = target.getBoundingClientRect();
        if (event.clientY < bounds.top + bounds.height / 2) target.before(draggedCard);
        else target.after(draggedCard);
        draggedCard = null;
        setDirty();
    });
}

function initializeItems(section) {
    const editor = section.querySelector('[data-repeat-items]');
    if (!editor || editor.hidden) return;
    const values = editor.querySelector('[data-item-values]');
    values.closest('label').hidden = true;
    const rows = editor.querySelector('[data-item-rows]');
    const faq = ['faq', 'native-body'].includes(type(section));
    const labels = faq ? ['Question', 'Answer'] : ['Title', 'Description', 'Internal link (optional)'];
    const serialize = () => {
        values.value = [...rows.children].map((row) => [...row.querySelectorAll('input, textarea')]
            .map((input) => input.value.trim().replaceAll('|', ' ').replace(/\r?\n/g, ' ')).join(' | ')).join('\n');
        setDirty();
    };

    function addItem(parts = []) {
        const row = document.createElement('fieldset');
        row.className = 'builder-item-row';
        for (const [position, text] of labels.entries()) {
            const label = document.createElement('label');
            label.textContent = text;
            const input = document.createElement(position === 1 ? 'textarea' : 'input');
            input.value = parts[position]?.trim() ?? '';
            input.maxLength = position === 1 ? 600 : 150;
            label.append(input);
            row.append(label);
        }
        const actions = document.createElement('div');
        actions.className = 'photo-actions';
        const move = button('Move up', 'move-item');
        move.addEventListener('click', () => { row.previousElementSibling?.before(row); serialize(); });
        const remove = button('Remove item', 'remove-item');
        remove.addEventListener('click', () => { row.remove(); serialize(); });
        actions.append(move, remove);
        row.append(actions);
        rows.append(row);
        return row;
    }

    for (const line of values.value.split(/\r?\n/).filter((line) => line.trim())) addItem(line.split('|'));
    rows.addEventListener('input', serialize);
    editor.querySelector('[data-item-add]').addEventListener('click', () => {
        if (rows.children.length < 20) addItem().querySelector('input').focus();
    });
}

function showOrder(select) {
    const order = select.closest('label').nextElementSibling;
    order.replaceChildren();
    const options = [...select.selectedOptions];
    for (const [position, option] of options.entries()) {
        const move = button('↑', 'order-choice', `Move ${option.textContent} earlier`);
        move.disabled = position === 0;
        move.addEventListener('click', () => {
            options[position - 1].before(option);
            setDirty();
            showOrder(select);
        });
        const row = document.createElement('div');
        row.append(move, ' ', option.textContent);
        order.append(row);
    }
}

function addSection(sectionType, source, parent, sharedId) {
    const maximum = Number(workspace.dataset.maxSections || 30);
    if (fields.children.length >= maximum) {
        status.textContent = `This builder can have up to ${maximum} items.`;
        return;
    }
    const markup = document.createElement('template');
    markup.innerHTML = template.innerHTML.replaceAll('[NEW]', `[${index++}]`);
    const section = markup.content.firstElementChild;
    if (source) {
        const controls = cardInputs(section);
        const fieldName = (input) => input.name.slice(input.name.indexOf(']') + 1);
        const matches = new Map();
        for (const input of controls) {
            const name = fieldName(input);
            if (!matches.has(name)) matches.set(name, []);
            matches.get(name).push(input);
        }
        cardInputs(source).filter((input) => !input.closest('[data-card]')).forEach((input) => {
            const copy = matches.get(fieldName(input))?.shift();
            if (!copy || copy.matches('[data-shared-section]')) return;
            if (input.matches('[data-editorial-display]')) copy.disabled = input.disabled;
            if (input.matches('[data-ordered]')) {
                copy.dataset.values = JSON.stringify([...input.selectedOptions].map((option) => option.value));
            } else {
                copy.value = input.value;
            }
        });
        [...source.querySelectorAll('[data-media-field]')].filter((field) => !field.closest('[data-card]')).forEach((field, position) => {
            const copy = section.querySelectorAll('[data-media-field]')[position];
            const image = field.querySelector('[data-media-preview]');
            updateMediaField(copy, field.querySelector('[data-media-path]').value, image.hidden ? '' : image.getAttribute('src'));
        });
    }
    const key = globalThis.crypto?.randomUUID?.() ?? `section-${Date.now()}-${index}`;
    section.querySelector('[data-id]').value = key;
    section.querySelector('[data-type]').value = sectionType;
    if (storefrontModule === 'navigation') section.querySelector('[data-storefront-menu]').value = menuView;
    if (parent) {
        const picker = section.querySelector('[data-storefront-parent]');
        picker.add(new Option(sectionTitle(parent), id(parent), true, true));
    }
    if (sharedId) {
        section.querySelector('[data-shared-section]').value = sharedId;
        section.querySelector('.builder-fields').hidden = true;
        const note = document.createElement('p');
        note.textContent = 'Linked reusable section. Duplicate this placement to make an independent copy.';
        section.querySelector('[data-section-heading]').after(note);
    }
    if (source?.parentElement === fields) source.after(section);
    else fields.append(section);
    initialize(section);
    if (source) source.querySelectorAll('[data-card]').forEach((card) => appendCard(section.querySelector('[data-card-editor]'), card, false));
    selected = key;
    if (storefrontModule) expandedRows.add(key);
    setDirty();
    render();
    if (storefrontModule) section.querySelector('[data-section-title]').focus();
    else outline.querySelector('[aria-expanded="true"]').focus();
    status.textContent = `${types[sectionType]} ${source ? 'duplicated' : 'added'}.`;
}

for (const section of fields.children) initialize(section);
render();

workspace.querySelector('[data-add-section]').addEventListener('click', () => {
    if (storefrontModule === 'header') addSection('promotion');
    else library.showModal();
});
workspace.querySelectorAll('[data-menu-view]').forEach((control) => {
    control.addEventListener('click', () => {
        menuView = control.dataset.menuView;
        workspace.querySelectorAll('[data-menu-view]').forEach((choice) => choice.setAttribute('aria-pressed', String(choice === control)));
        render();
    });
});
library.addEventListener('click', (event) => {
    const reusable = event.target.closest('[data-insert-shared]');
    if (reusable) {
        const sharedId = reusable.dataset.insertShared;
        const source = library.querySelector(`[data-shared-template="${CSS.escape(sharedId)}"]`).content.firstElementChild;
        library.close();
        addSection(type(source), source, null, reusable.hasAttribute('data-link-section') ? sharedId : null);
        return;
    }
    const typeButton = event.target.closest('[data-add-type]');
    if (!typeButton) return;
    library.close();
    addSection(typeButton.dataset.addType);
});
workspace.querySelectorAll('[data-close-dialog]').forEach((close) => {
    close.addEventListener('click', () => close.closest('dialog').close());
});

outline.addEventListener('click', async (event) => {
    const childButton = event.target.closest('[data-add-child]');
    if (childButton) {
        const parent = childButton.closest('[data-section]');
        if (type(parent) === 'link') parent.querySelector('[data-type]').value = 'dropdown';
        addSection('link', null, parent);
        return;
    }
    const control = event.target.closest('[data-action]');
    if (!control || (storefrontModule && !control.closest('[data-storefront-row-bar]'))) return;
    const key = control.closest(storefrontModule ? '[data-section]' : 'li').dataset.key;
    const section = [...fields.children].find((item) => id(item) === key);
    const action = control.dataset.action;
    if (action === 'capture') {
        control.disabled = true;
        const data = new FormData(form);
        data.set('capture', key);
        data.set('revision', '0');
        data.set('intent', 'draft');
        try {
            const response = await fetch(workspace.dataset.captureUrl, {
                method: 'POST', body: data, headers: { Accept: 'application/json' },
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.message || 'Unable to save this section.');
            status.textContent = 'Reusable section draft saved. Open Manage reusable sections to publish it.';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            control.disabled = false;
        }
        return;
    }
    if (action === 'duplicate') {
        addSection(type(section), section);
        return;
    }
    if (action === 'remove') {
        const hasChildren = workspace.dataset.storefrontModule && [...fields.children].some((item) => item.querySelector('[data-storefront-parent]')?.value === key);
        if (!confirm(`Remove ${sectionTitle(section)}${hasChildren ? ' and its nested items' : ''} from this draft?`)) return;
        if (workspace.dataset.storefrontModule) {
            const removed = new Set([key]);
            let previous;
            do {
                previous = removed.size;
                for (const item of fields.children) {
                    if (removed.has(item.querySelector('[data-storefront-parent]')?.value)) removed.add(id(item));
                }
            } while (removed.size !== previous);
            for (const item of [...fields.children]) if (removed.has(id(item))) item.remove();
        } else {
            section.remove();
        }
    } else if (action === 'select') {
        if (storefrontModule) {
            if (expandedRows.has(key)) expandedRows.delete(key);
            else expandedRows.add(key);
            render();
            return;
        }
        selected = key === selected ? null : key;
        for (const item of fields.children) item.hidden = id(item) !== selected;
        for (const item of outline.querySelectorAll('[data-action="select"]')) {
            item.setAttribute('aria-expanded', String(item.closest('li').dataset.key === selected));
        }
        workspace.querySelector('[data-empty-section]').hidden = !!selected;
        if (selected) setActivePanel('editor');
        focusPreview(true);
        return;
    } else if (action === 'visibility') {
        const enabled = section.querySelector('[data-enabled]');
        enabled.value = enabled.value === '1' ? '0' : '1';
    } else if (action === 'up' || action === 'down') {
        const siblings = workspace.dataset.storefrontModule ? storefrontSiblings(section) : [...fields.children];
        const position = siblings.indexOf(section);
        if (action === 'up') siblings[position - 1]?.before(section);
        else siblings[position + 1]?.after(section);
    }
    setDirty();
    render();
    const item = [...outline.children].find((row) => row.dataset.key === key);
    (item?.querySelector(`[data-action="${action}"]`) ?? workspace.querySelector('[data-add-section]')).focus();
});

outline.addEventListener('dragstart', (event) => {
    if (!event.target.matches('.builder-drag')) return;
    dragged = event.target.closest(storefrontModule ? '[data-section]' : 'li').dataset.key;
    event.dataTransfer.setData('text/plain', dragged);
    event.dataTransfer.effectAllowed = 'move';
});
outline.addEventListener('dragover', (event) => { if (dragged) event.preventDefault(); });
outline.addEventListener('dragend', () => { dragged = null; });
outline.addEventListener('drop', (event) => {
    if (!dragged) return;
    event.preventDefault();
    const destination = event.target.closest(storefrontModule ? '[data-storefront-row-bar]' : 'li')?.closest(storefrontModule ? '[data-section]' : 'li');
    if (!destination || destination.dataset.key === dragged) return;
    const target = [...fields.children].find((section) => id(section) === destination.dataset.key);
    const source = [...fields.children].find((section) => id(section) === dragged);
    if (workspace.dataset.storefrontModule && !storefrontSiblings(source).includes(target)) return;
    const bounds = destination.getBoundingClientRect();
    if (event.clientY < bounds.top + bounds.height / 2) target.before(source);
    else target.after(source);
    dragged = null;
    setDirty();
    render();
});

function updateMediaField(field, path, url) {
    const pathInput = field.querySelector('[data-media-path]');
    pathInput.value = path;
    pathInput.dataset.mediaAssetId = path;
    const remove = field.querySelector('[data-media-remove]');
    if (remove) remove.value = path ? '0' : '1';
    const image = field.querySelector('[data-media-preview]');
    const visibleUrl = url || field.dataset.fallbackUrl;
    if (visibleUrl) image.src = visibleUrl;
    else image.removeAttribute('src');
    image.hidden = !visibleUrl;
    field.querySelector('[data-media-clear]').hidden = !url;
    const section = field.closest('[data-section]');
    const pathField = field.querySelector('[data-media-path]');
    if (section && visibleUrl && pathField.name.endsWith('[library_image]')) {
        const node = previewSections().find((entry) => entry.dataset.cmsSection === id(section));
        const storefrontImage = node?.querySelector('.image-canvas img');
        if (storefrontImage) {
            storefrontImage.removeAttribute('srcset');
            storefrontImage.closest('picture')?.querySelector('source')?.removeAttribute('srcset');
            storefrontImage.src = visibleUrl;
        }
    }
    setDirty();
}

function showMediaAssets(assets) {
    mediaResults.replaceChildren();
    for (const asset of assets) {
        const choose = button(asset.title || asset.alt || asset.path.split('/').pop(), 'select-media');
        const image = document.createElement('img');
        image.src = asset.url;
        image.alt = '';
        choose.prepend(image);
        choose.addEventListener('click', () => {
            updateMediaField(activeMedia, asset.path, asset.url);
            media.close();
        });
        mediaResults.append(choose);
    }
}

async function loadMedia() {
    mediaRequest?.abort();
    const request = new AbortController();
    mediaRequest = request;
    const url = new URL(media.dataset.libraryUrl, location.href);
    url.searchParams.set('q', mediaSearch.value);
    url.searchParams.set('page', mediaPage);
    mediaStatus.textContent = 'Loading images…';
    mediaResults.replaceChildren();
    try {
        const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: request.signal });
        if (!response.ok) throw new Error('Media Library could not be loaded.');
        const page = await response.json();
        if (request.signal.aborted) return;
        showMediaAssets(page.data);
        media.querySelector('[data-media-previous]').disabled = !page.prev_page_url;
        media.querySelector('[data-media-next]').disabled = !page.next_page_url;
        mediaStatus.textContent = page.data.length ? `Page ${page.current_page} of ${page.last_page}` : 'No matching images.';
    } catch (error) {
        if (!request.signal.aborted) mediaStatus.textContent = error.message;
    }
}

workspace.addEventListener('click', (event) => {
    const pick = event.target.closest('[data-media-pick]');
    const remove = event.target.closest('[data-media-clear]');
    if (pick) {
        activeMedia = pick.closest('[data-media-field]');
        mediaPage = 1;
        mediaSearch.value = '';
        media.showModal();
        loadMedia();
    } else if (remove) {
        updateMediaField(remove.closest('[data-media-field]'), '', '');
    }
    const viewport = event.target.closest('[data-preview-width]');
    if (viewport && preview) {
        previewWidth = Number(viewport.dataset.previewWidth);
        fitPreview();
        for (const option of workspace.querySelectorAll('[data-preview-width]')) {
            option.setAttribute('aria-pressed', String(option === viewport));
        }
    }
});
let searchTimer;
mediaSearch.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { mediaPage = 1; loadMedia(); }, 180);
});
media.querySelector('[data-media-previous]').addEventListener('click', () => { mediaPage--; loadMedia(); });
media.querySelector('[data-media-next]').addEventListener('click', () => { mediaPage++; loadMedia(); });
media.querySelector('[data-media-upload]').addEventListener('change', async (event) => {
    const input = event.target;
    if (!input.files.length) return;
    const payload = new FormData();
    payload.append('_token', form.elements._token.value);
    for (const file of input.files) payload.append('images[]', file);
    mediaStatus.textContent = 'Uploading images…';
    input.disabled = true;
    try {
        const response = await fetch(media.dataset.uploadUrl, { method: 'POST', headers: { Accept: 'application/json' }, body: payload });
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'Upload failed.');
        if (result.length === 1) {
            updateMediaField(activeMedia, result[0].path, result[0].url);
            media.close();
        } else {
            showMediaAssets(result);
            mediaStatus.textContent = 'Upload complete. Choose an image from the uploads.';
            media.querySelector('[data-media-previous]').disabled = true;
            media.querySelector('[data-media-next]').disabled = true;
        }
    } catch (error) {
        mediaStatus.textContent = error.message;
    } finally {
        input.value = '';
        input.disabled = false;
    }
});

form.addEventListener('input', (event) => {
    if (event.target.closest('dialog')) return;
    setDirty();
    if (event.target.matches('[data-section-title]') || (storefrontModule && event.target.closest('[data-destination]'))) render();
});
form.addEventListener('change', (event) => {
    if (!event.target.closest('dialog')) setDirty();
    if (event.target.matches('[data-storefront-parent], [data-storefront-menu], [data-link-type]')) render();
});
form.addEventListener('invalid', (event) => {
    const dialog = event.target.closest('[data-builder-settings]');
    if (dialog && !dialog.open) dialog.showModal();
    const section = event.target.closest('[data-section]');
    if (!section || event.target !== form.querySelector(':is(input, select, textarea):invalid')) return;
    selected = id(section);
    if (storefrontModule) expandedRows.add(selected);
    setActivePanel('editor');
    render();
    for (let group = event.target.closest('details'); group; group = group.parentElement.closest('details')) {
        group.open = true;
    }
}, true);
form.addEventListener('formdata', (event) => {
    const data = event.formData;
    const sections = new Map();
    const sectionFields = new Set();
    for (const [name, raw] of data) {
        const match = /^sections\[([^\]]+)\]\[([^\]]+)\](?:\[([^\]]*)\])?(?:\[([^\]]+)\])?$/.exec(name);
        if (!match) continue;
        sectionFields.add(name);
        const [, index, key, item, field] = match;
        if (!sections.has(index)) sections.set(index, {});
        const section = sections.get(index);
        const value = raw.trim() || null;
        if (field) {
            section[key] ??= new Map();
            if (!section[key].has(item)) section[key].set(item, {});
            section[key].get(item)[field] = value;
        } else if (key === 'wording' && item) {
            section.wording ??= {};
            section.wording[item] = value;
        } else if (item === '') {
            section[key] ??= [];
            section[key].push(value);
        } else {
            section[key] = value;
        }
    }
    for (const name of sectionFields) data.delete(name);
    for (const section of sections.values()) {
        if (section.category_media) section.category_media = [...section.category_media.values()];
        if (section.cards) section.cards = [...section.cards.values()];
    }
    data.set('builder_sections', JSON.stringify([...sections.values()]));
});
form.addEventListener('submit', () => { dirty = false; });
window.addEventListener('beforeunload', (event) => {
    if (!dirty) return;
    event.preventDefault();
    event.returnValue = '';
});

document.addEventListener('click', (event) => {
    const open = event.target.closest('[data-editor-dialog]');
    if (open) document.querySelector(`[data-builder-${open.dataset.editorDialog}]`)?.showModal();
    const close = event.target.closest('[data-close-editor-dialog]');
    if (close) close.closest('dialog').close();
});
if (form.querySelector('[name="slug"]') && !form.querySelector('[name="slug"]').value) {
    document.querySelector('[data-builder-settings]')?.showModal();
}

function previewSections() {
    try {
        return [...(preview?.contentDocument?.querySelectorAll('[data-cms-section]') ?? [])];
    } catch {
        return [];
    }
}

function focusPreview(scroll = false) {
    if (!previewHighlight) return;
    previewHighlight.textContent = selected
        ? `[data-cms-section="${CSS.escape(selected)}"] { outline: 3px solid #ab315b; outline-offset: -3px; }`
        : '';
    if (!selected || !scroll) return;

    const node = previewSections().find((section) => section.dataset.cmsSection === selected);
    if (!node) return;
    const frame = preview.contentWindow;
    const bounds = node.getBoundingClientRect();
    if (bounds.top < 0 || bounds.bottom > frame.innerHeight) {
        frame.scrollTo({ top: frame.scrollY + bounds.top - 16, behavior: 'smooth' });
    }
}

function connectPreview() {
    const page = preview.contentDocument;
    previewHighlight = null;
    if (!page?.head || !page.body || page.URL === 'about:blank') return;
    const style = page.createElement('style');
    style.textContent = 'html{overflow-x:hidden}body{overflow-x:clip}.home-preview-notice{display:none}[data-cms-section]{cursor:pointer}';
    previewHighlight = page.createElement('style');
    page.head.append(style, previewHighlight);
    focusPreview();
    preview.contentWindow.scrollTo(0, 0);
    page.addEventListener('click', (event) => {
        const node = event.target.closest('[data-cms-section]');
        if (!node) return;
        const item = [...outline.children].find((row) => row.dataset.key === node.dataset.cmsSection);
        if (!item) return;
        event.preventDefault();
        if (selected !== item.dataset.key) item.querySelector('[data-action=select]').click();
        else setActivePanel('editor');
    }, true);
    const isSnapshot = new URL(preview.src).searchParams.has('state');
    const observer = new MutationObserver(syncSelection);
    function syncSelection() {
        const marker = previewSections().find((node) => node.dataset.cmsSection === selected);
        if (marker && marker.getClientRects().length) {
            observer.disconnect();
            focusPreview(isSnapshot);
        }
    }
    observer.observe(page.body, { childList: true, subtree: true });
    syncSelection();
}

if (preview) {
    preview.addEventListener('load', connectPreview);
    if (preview.contentDocument?.readyState === 'complete') connectPreview();
}
let pendingPreview;
let previewTimer;
const initialPreview = preview && new URL(preview.src);

function queuePreview() {
    const endpoint = workspace.dataset.previewEndpoint;
    if (!initialPreview || !endpoint) return;
    clearTimeout(previewTimer);
    pendingPreview?.abort();
    previewTimer = setTimeout(async () => {
        const request = new AbortController();
        pendingPreview = request;
        const notice = workspace.querySelector('[data-preview-status]');
        notice.textContent = 'Updating preview…';
        try {
            const response = await fetch(endpoint, {
                method: 'POST', headers: { Accept: 'application/json' },
                body: new FormData(form), signal: request.signal,
            });
            if (!response.ok) throw new Error('Preview paused. Check incomplete or invalid fields.');
            const { token } = await response.json();
            if (request.signal.aborted) return;
            const url = new URL(initialPreview);
            url.searchParams.set('state', token);
            preview.src = url;
            notice.textContent = 'Showing unsaved changes';
        } catch (error) {
            if (!request.signal.aborted) notice.textContent = error.message;
        }
    }, 850);
}
