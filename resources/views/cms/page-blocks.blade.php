<div class="full" id="page-block-editor">
    <h2>Content sections</h2>
    <input type="hidden" name="edit_blocks" value="1">
    <label>Layout
        <select name="layout">
            <option value="standard" @selected(old('layout', $item->layout) === 'standard')>Standard</option>
            <option value="wide" @selected(old('layout', $item->layout) === 'wide')>Wide</option>
        </select>
    </label>
    <div data-rows>
        @php($images = array_column($item->blocks ?? [], 'image_path', 'id'))
        @foreach (old('blocks', $item->blocks ?? []) as $index => $block)
            @include('cms.page-block-fields', ['imagePath' => $images[$block['id']] ?? null])
        @endforeach
    </div>
    <template>@include('cms.page-block-fields', ['index' => 'NEW', 'block' => [], 'imagePath' => null])</template>
    <button type="button" class="quiet" data-add>Add content section</button>
    <p role="status" class="muted" data-status></p>
</div>
<script type="module">
    const editor = document.getElementById('page-block-editor');
    const rows = editor.querySelector('[data-rows]');
    const add = editor.querySelector('[data-add]');
    const status = editor.querySelector('[data-status]');
    let index = Date.now();
    add.addEventListener('click', () => {
        if (rows.children.length >= 18) {
            status.textContent = 'This page can contain up to 18 content sections.';
            return;
        }
        const template = document.createElement('template');
        template.innerHTML = editor.querySelector('template').innerHTML.replaceAll('[NEW]', `[${index++}]`);
        template.content.querySelector('[data-id]').value = crypto.randomUUID();
        rows.append(template.content);
        rows.lastElementChild.querySelector('input:not([type=hidden])').focus();
        status.textContent = 'Content section added.';
    });
    rows.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-move]');
        if (!button) return;
        const row = button.closest('[data-row]');
        if (button.dataset.move === 'remove') {
            row.remove();
            add.focus();
            status.textContent = 'Content section removed.';
        } else if (button.dataset.move === 'up' && row.previousElementSibling) {
            row.previousElementSibling.before(row);
            button.focus();
        } else if (button.dataset.move === 'down' && row.nextElementSibling) {
            row.nextElementSibling.after(row);
            button.focus();
        }
    });
</script>
