<?php

return [
    'header' => [
        'fields' => [
            'name' => 'Brand name',
            'announcement_title' => 'Announcement title',
            'announcement_text' => 'Announcement text',
            'announcement_color' => 'Announcement background',
            'header_logo_width' => 'Logo width (px)',
            'desktop_menu' => 'Desktop menu assignment',
            'mobile_menu' => 'Mobile menu assignment',
            'search_icon' => 'Search icon',
            'account_icon' => 'Account icon',
            'wishlist_icon' => 'Wishlist icon',
            'cart_icon' => 'Cart icon',
        ],
        'images' => ['logo' => 'Header logo', 'mobile_logo' => 'Mobile drawer logo', 'favicon' => 'Browser tab icon'],
        'wording' => [
            'header.the-twentyfinds-edit', 'header.everyday-favourites-always-under-20',
            'header.search-products', 'header.what-are-you-looking-for', 'header.search',
            'header.account', 'header.wishlist-wishlistcount-saved', 'header.shopping-cart-cartcount-items',
            'header.your-account', 'header.accounts-preview', 'header.account-contact',
            'header.open-menu', 'header.close-menu', 'header.close-search', 'header.close-popover',
            'header.main-navigation', 'header.mobile-navigation', 'header.twentyfinds-home', 'header.twentyfinds',
        ],
    ],
    'footer' => [
        'fields' => [
            'name' => 'Brand name', 'tagline' => 'Tagline', 'note' => 'Brand description',
            'phone' => 'Phone', 'address' => 'Address', 'hours' => 'Opening hours',
            'footer_logo_width' => 'Logo width (px)', 'footer_background' => 'Background colour', 'footer_color' => 'Text colour',
        ],
        'images' => ['logo' => 'Footer logo'],
        'wording' => [
            'footer.brand-home', 'footer.twentyfinds', 'footer.a-little-note-from-us',
            'footer.good-finds-delivered-to-your-inbox', 'footer.no-spam-just-the-occasional-lovely-thing',
            'footer.2026-twentyfinds-storefront-preview', 'footer.prices-shown-in-gbp',
            'footer.policies', 'footer.payment-methods', 'newsletter.email-address',
            'newsletter.your-email-address', 'newsletter.count-me-in', 'newsletter.sending',
            'newsletter.success', 'newsletter.invalid-email', 'newsletter.unavailable',
        ],
    ],
    'departments' => [
        'home-lifestyle' => ['Home & Lifestyle', [['home-living'], ['kitchen-dining', 'kitchen'], ['stationery-office', 'stationery'], ['travel-lifestyle']]],
        'style-beauty' => ['Style & Beauty', [['fashion-clothing', 'fashion'], ['modest-fashion'], ['beauty-accessories', 'beauty']]],
        'gifting' => ['Gifting', [['handmade-crochet', 'handmade'], ['personalise', 'personalised-gifts'], ['gifts-occasions', 'gifts-and-occasions', 'gifts'], ['wedding-nikah', 'wedding-and-nikah']]],
    ],
];
