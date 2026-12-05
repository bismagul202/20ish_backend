<form method="post" action="{{ route('cms.variant', [$product, $option?->id]) }}">
    @csrf
    <div class="fields">
        <label>Variant name <input name="variant_name" maxlength="255" required value="{{ $option?->name }}"></label>
        <label>Variant SKU <input name="variant_sku" maxlength="255" required value="{{ $option?->sku }}"></label>
        <label>Price override (GBP) <input name="variant_price" type="number" min="0.01" max="19.99" step="0.01" value="{{ $option?->selling_price }}"></label>
        <label>Size <input name="variant_size" maxlength="80" value="{{ $option?->options['size'] ?? '' }}"></label>
        <label>Colour <input name="variant_color" maxlength="80" value="{{ $option?->options['color'] ?? '' }}"></label>
        <label>Colour swatch <input name="variant_color_hex" type="color" value="{{ $option?->options['color_hex'] ?? '#800020' }}"></label>
        <label>Design <input name="variant_design" maxlength="80" value="{{ $option?->options['design'] ?? '' }}"></label>
        <label>Material <input name="variant_material" maxlength="80" value="{{ $option?->options['material'] ?? '' }}"></label>
        <input type="hidden" name="variant_stock_original" value="{{ $option?->inventory?->available_quantity }}">
        <label>Available stock <input name="variant_stock" type="number" min="0" max="1000000" value="{{ $option?->inventory?->available_quantity }}"></label>
        <label>Reorder level <input name="variant_reorder" type="number" min="0" max="1000000" value="{{ $option?->inventory?->reorder_level }}"></label>
        <div class="checks">
            <label><input name="variant_active" type="checkbox" value="1" @checked($option?->is_active)> Published</label>
            <label><input name="variant_default" type="checkbox" value="1" @checked($option?->is_default)> Default</label>
        </div>
    </div>
    <button class="save">{{ $option ? 'Save variant' : 'Add variant' }}</button>
</form>
