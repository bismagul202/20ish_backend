<fieldset class="product-option-row" data-option-row data-index="{{ $index }}">
    <legend>Product option</legend>
    <div class="fields">
        <label data-axis="design">Design <input name="new_variants[{{ $index }}][design]" maxlength="80" value="{{ $row['design'] ?? '' }}"></label>
        <label data-axis="color">Colour name <input name="new_variants[{{ $index }}][color]" maxlength="80" value="{{ $row['color'] ?? '' }}"></label>
        <label data-axis="color">Colour swatch <input name="new_variants[{{ $index }}][color_hex]" type="color" value="{{ $row['color_hex'] ?? '#800020' }}"></label>
        <label data-axis="size">Size <input name="new_variants[{{ $index }}][size]" maxlength="80" value="{{ $row['size'] ?? '' }}"></label>
        <label>Option name <input name="new_variants[{{ $index }}][name]" maxlength="255" value="{{ $row['name'] ?? '' }}"><small>Optional when the name can be built from design, colour or size.</small></label>
        <label>Option SKU <input name="new_variants[{{ $index }}][sku]" maxlength="255" value="{{ $row['sku'] ?? '' }}"><small>Leave blank to generate a unique SKU.</small></label>
        <label>Price override (GBP) <input name="new_variants[{{ $index }}][price]" type="number" min="0.01" max="19.99" step="0.01" value="{{ $row['price'] ?? '' }}"></label>
        <label>Available stock <input name="new_variants[{{ $index }}][stock]" type="number" min="0" max="1000000" value="{{ $row['stock'] ?? '' }}"><small>Leave blank if you don’t track stock for this option.</small></label>
    </div>
    <button type="button" class="quiet" data-remove-option>Remove option</button>
</fieldset>
