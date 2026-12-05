<div data-types="native-body faq">
    @if (($page?->slug ?? null) === 'faq' || ! isset($page))
        <p class="muted">The storefront uses the shared FAQs when this section has no authored override.</p>
        <div class="photo-actions">
            <a href="{{ route('cms.editorial.index', 'faqs') }}" target="_blank" rel="noopener">Manage shared FAQs</a>
            <a href="{{ route('cms.editorial.edit', 'faqs') }}" target="_blank" rel="noopener">Add shared FAQ</a>
        </div>
    @endif
</div>
<div data-types="testimonials">
    <a href="{{ route('cms.editorial.index', 'testimonials') }}" target="_blank" rel="noopener">Manage shared testimonials</a>
</div>
<div data-types="categories category-grid native-catalogue {{ implode(' ', \App\Http\Controllers\BuilderSections::PRODUCT_TYPES) }}">
    @can('manage-cms-products')
        <div class="photo-actions">
            <a href="{{ route('cms.section', 'categories') }}" target="_blank" rel="noopener">Manage categories</a>
            <a href="{{ route('cms.section', 'products') }}" target="_blank" rel="noopener">Manage products</a>
        </div>
    @endcan
    @if (in_array($page?->slug ?? null, ['our-handmade-story', 'personalisation', 'wedding-nikah']))
        <a href="{{ route('cms.pages') }}" target="_blank" rel="noopener">Manage collection pages</a>
    @endif
</div>
<div data-types="native-contact-help">
    <a href="{{ route('cms.website.edit') }}" target="_blank" rel="noopener">Manage shared business details</a>
    <a href="{{ route('cms.copy', ['group' => 'contact']) }}" target="_blank" rel="noopener">Manage shared contact wording and WhatsApp number</a>
</div>
<div data-types="native-checkout-content">
    <a href="{{ route('cms.copy', ['group' => 'checkout']) }}" target="_blank" rel="noopener">Manage shared checkout labels and messages</a>
</div>
