<?php

namespace Tests\Feature;

use App\Http\Controllers\PageBuilderController;
use App\Models\BuilderRevision;
use App\Models\Category;
use App\Models\HomepageLayout;
use App\Models\Page;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\StorefrontContentSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CmsTest extends TestCase
{
    public function test_dashboard_requires_sign_in(): void
    {
        $this->get('/admin/products')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertSee('Owner sign in');
        $this->getJson('/admin/overview-data')->assertUnauthorized();
    }

    public function test_owner_uploads_and_publishes_storefront_content(): void
    {
        if (getenv('CMS_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Set CMS_TEST_MYSQL=1 to run against a migrated MySQL database with rollback.');
        }

        $database = getenv('DB_DATABASE');
        $this->assertNotEmpty($database, 'Set DB_DATABASE to the migrated MySQL database for this integration test.');
        config(['database.default' => 'mysql', 'database.connections.mysql.database' => $database]);
        DB::beginTransaction();
        Storage::fake('public');

        try {
            $suffix = Str::lower(Str::random(12));
            $customer = User::factory()->create();
            $this->actingAs($customer)->get('/admin')->assertForbidden();
            $this->getJson('/admin/overview-data')->assertForbidden();

            $owner = User::factory()->create(['password' => 'Test-only-password-2026']);
            $owner->roles()->attach(Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']));
            $this->post('/admin/login', ['email' => $owner->email, 'password' => 'Test-only-password-2026'])
                ->assertSessionHasNoErrors()->assertRedirect('/admin');
            $this->assertAuthenticatedAs($owner);
            $this->get('/admin/pages')->assertOk()->assertSee('/shop')->assertSee('/privacy')->assertSee('Edit wording');
            $this->get('/admin/pages/edit?preset=about')->assertOk()->assertSee('value="about"', false);
            $this->get('/admin')->assertOk()->assertViewIs('cms.dashboard')->assertSee('Quick actions');
            $this->getJson('/admin/overview-data')->assertOk()
                ->assertJsonStructure(['sections' => ['products', 'categories', 'banners', 'pages'], 'recent']);
            $this->get('/admin/products/edit')->assertOk()->assertSee('Add product photos')
                ->assertSee('New Arrivals')->assertSee('Trending Finds');

            $initialHomepage = $this->getJson('/api/storefront')->assertOk()->json('homepageSections');
            $builder = $this->get('/admin/homepage')->assertOk()->assertSee('Save and preview');
            $revision = $builder->viewData('layout')->revision;
            $layout = [
                'revision' => $revision,
                'sections' => [
                    ['id' => 'test-promo', 'type' => 'promotion', 'enabled' => '1', 'title' => 'New promotion',
                        'button_label' => 'Browse', 'button_url' => '/shop'],
                    ['id' => 'hero', 'type' => 'hero', 'enabled' => '0'],
                ],
            ];
            $this->post('/admin/homepage', [...$layout, 'intent' => 'preview'])
                ->assertSessionHasNoErrors()->assertRedirect('/?preview=homepage');
            $this->getJson('/admin/homepage/preview-data')->assertOk()
                ->assertJsonPath('0.title', 'New promotion')
                ->assertJsonPath('1.enabled', false);
            $this->getJson('/api/storefront')->assertJsonPath('homepageSections', $initialHomepage);
            $this->post('/admin/homepage', [...$layout, 'intent' => 'publish'])->assertSessionHasErrors('revision');
            $this->post('/admin/homepage', [...$layout, 'revision' => $revision + 1, 'intent' => 'publish'])
                ->assertSessionHasNoErrors()->assertRedirect('/admin/homepage');
            $this->getJson('/api/storefront')->assertJsonPath('homepageSections.0.id', 'test-promo')
                ->assertJsonPath('homepageSections.1.enabled', false);
            $this->assertDatabaseHas('activity_logs', ['event' => 'published', 'user_id' => $owner->id]);

            $this->post('/admin/homepage', [
                ...$layout, 'revision' => $revision + 2, 'intent' => 'schedule',
                'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
                'sections' => [['id' => 'future-promo', 'type' => 'promotion', 'enabled' => '1']],
            ])->assertSessionHasNoErrors()->assertRedirect('/admin/homepage');
            $this->getJson('/api/storefront')->assertJsonPath('homepageSections.0.id', 'test-promo');
            $this->travel(2)->days();
            $this->getJson('/api/storefront')->assertJsonPath('homepageSections.0.id', 'future-promo');
            $this->travelBack();

            $profile = $this->get('/admin/website')->assertOk()->assertSee('Desktop navigation')->viewData('profile');
            $settings = [
                'announcement_visible' => '0', 'custom_header' => '1',
                'header_links' => [['label' => 'New shop link', 'href' => '/shop', 'group' => 'Collections']],
            ];
            $this->post('/admin/website', ['intent' => 'draft', 'revision' => $profile->revision, 'settings' => $settings])
                ->assertSessionHasNoErrors()->assertRedirect('/admin/website');
            $this->getJson('/api/storefront')->assertJsonPath('websiteSettings', $profile->published);
            $this->getJson('/admin/website/preview-data')->assertOk()->assertJsonPath('header_links.0.label', 'New shop link');
            $this->getJson('/api/availability')->assertExactJson([
                'maintenance' => false, 'title' => 'We’ll be back soon',
                'message' => '20ISH is temporarily unavailable while we make updates.',
            ]);
            $this->post('/admin/website', ['intent' => 'publish', 'revision' => $profile->revision + 1, 'settings' => $settings])
                ->assertSessionHasNoErrors()->assertRedirect('/admin/website');
            $this->getJson('/api/storefront')->assertJsonPath('websiteSettings.header_links.0.label', 'New shop link')
                ->assertJsonPath('websiteSettings.announcement_visible', false);

            $this->post('/admin/editorial/faqs/edit', [
                'category' => 'Shopping', 'question' => 'Can I track this order?', 'answer' => 'Contact our support team.',
                'sort_order' => 0, 'is_active' => '1',
            ])->assertSessionHasNoErrors()->assertRedirect();
            $this->post('/admin/editorial/testimonials/edit', [
                'name' => 'Test customer', 'rating' => 5, 'content' => 'Good service.',
                'sort_order' => 0, 'is_active' => '0',
            ])->assertSessionHasNoErrors()->assertRedirect();
            $this->getJson('/api/storefront')->assertJsonFragment(['question' => 'Can I track this order?'])
                ->assertJsonMissing(['name' => 'Test customer']);

            $this->post('/admin/seo', [
                'path' => '/about', 'title' => 'About the shop', 'canonical' => '/about',
                'allow_index' => '0', 'allow_follow' => '1', 'sitemap' => '0',
            ])->assertSessionHasNoErrors()->assertRedirect();
            $this->getJson('/api/storefront')->assertJsonPath('pageMetadata./about.title', 'About the shop')
                ->assertJsonPath('pageMetadata./about.sitemap', false);

            $this->postJson('/api/newsletter', ['email' => 'Reader-'.$suffix.'@example.test'])->assertOk()->assertExactJson(['subscribed' => true]);
            $this->postJson('/api/newsletter', ['email' => 'reader-'.$suffix.'@example.test'])->assertOk();
            $this->assertDatabaseHas('newsletter_subscribers', ['email' => 'reader-'.$suffix.'@example.test', 'status' => 'subscribed']);
            $this->get('/admin/newsletter?q='.$suffix)->assertOk()->assertSee('reader-'.$suffix.'@example.test');
            $this->get('/admin/newsletter/export?q='.$suffix)->assertOk()->assertDownload('20ish-newsletter.csv');
            $this->post('/admin/website', [
                'intent' => 'publish', 'revision' => $profile->revision + 2,
                'settings' => [...$settings, 'maintenance' => '1', 'maintenance_message' => 'Back shortly.'],
            ])->assertSessionHasNoErrors();
            $this->getJson('/api/availability')->assertJsonPath('maintenance', true);
            $this->postJson('/api/newsletter', ['email' => 'maintenance-'.$suffix.'@example.test'])
                ->assertServiceUnavailable()->assertHeader('Retry-After', '300');
            $this->assertDatabaseMissing('newsletter_subscribers', ['email' => 'maintenance-'.$suffix.'@example.test']);
            $this->post('/admin/website', [
                'intent' => 'publish', 'revision' => $profile->revision + 3,
                'settings' => [...$settings, 'maintenance' => '0'],
            ])->assertSessionHasNoErrors();
            $this->post('/admin/storefront-copy', [
                'group' => 'links', 'copy' => ['links.home-delivery' => 'https://example.test/delivery'],
            ])->assertSessionHasNoErrors();
            $this->getJson('/api/storefront')->assertJsonFragment(['links.home-delivery' => 'https://example.test/delivery']);
            $this->post('/admin/storefront-copy', [
                'group' => 'links', 'copy' => ['links.home-delivery' => '//example.test/redirect'],
            ])->assertSessionHasErrors('copy');

            $role = Role::query()->firstOrCreate(['slug' => 'content-manager'], ['name' => 'Content Manager']);
            $staff = User::factory()->create();
            $staff->roles()->attach($role);
            $this->actingAs($staff)->get('/admin')->assertRedirect('/admin/homepage');
            $this->get('/admin/homepage')->assertOk();
            $this->get('/admin/products')->assertForbidden();
            $this->get('/admin/orders')->assertForbidden();
            $this->get('/admin/staff')->assertForbidden();
            $this->getJson('/admin/overview-data')->assertForbidden();
            $this->actingAs($owner);

            $this->get('/admin/storefront-copy?group=homepage')->assertOk()->assertSee('Good taste.');
            $this->post('/admin/storefront-copy', [
                'group' => 'homepage', 'copy' => ['homepage.good-taste' => 'A new storefront headline'],
            ])->assertSessionHasNoErrors()->assertRedirect();
            $this->getJson('/api/storefront')->assertOk()->assertJsonFragment([
                'homepage.good-taste' => 'A new storefront headline',
            ]);
            $this->post('/admin/storefront-copy', [
                'group' => 'homepage', 'copy' => ['footer.link-faq' => 'Other section'],
            ])->assertSessionHasErrors('copy');
            $this->post('/admin/storefront-copy', [
                'group' => 'header', 'copy' => ['header.wishlist-wishlistcount-saved' => 'Removed the count'],
            ])->assertSessionHasErrors('copy');
            $this->post('/admin/storefront-copy', [
                'group' => 'homepage', 'copy' => ['homepage.good-taste' => ''],
            ])->assertSessionHasNoErrors()->assertRedirect();
            $this->getJson('/api/storefront')->assertJsonMissing(['homepage.good-taste' => 'A new storefront headline']);

            $this->post('/admin/categories/edit', [
                'name' => 'CMS category', 'slug' => $categorySlug = 'cms-category-'.$suffix,
                'status' => 'active', 'sort_order' => 0,
            ])->assertSessionHasNoErrors()->assertRedirect();
            $category = Category::query()->where('slug', $categorySlug)->sole();

            $product = [
                'name' => 'CMS find', 'slug' => $productSlug = 'cms-find-'.$suffix, 'sku' => 'CMS-'.$suffix,
                'status' => 'draft', 'category_id' => $category->id,
                'selling_price' => '20.00', 'description' => 'Uploaded from the owner dashboard',
            ];
            $this->post('/admin/products/edit', $product)->assertSessionHasErrors('selling_price');
            $product['selling_price'] = '12.50';
            $product['compare_at_price'] = '17.99';
            $this->post('/admin/products/edit', $product + ['images' => [$this->photo()]])
                ->assertSessionHasNoErrors()->assertRedirect();
            $record = $category->products()->where('slug', $productSlug)->sole();
            $this->get('/admin/products/edit/'.$record->id)->assertOk()->assertSee('Set primary');
            $this->getJson('/api/storefront')->assertJsonMissing(['slug' => $productSlug]);

            $this->seed(StorefrontContentSeeder::class);
            $imported = Category::withTrashed()->where('slug', 'home-living')->firstOrFail();
            $imported->update(['name' => 'Home edit', 'status' => 'draft']);
            $this->seed(StorefrontContentSeeder::class);
            $this->assertDatabaseHas('categories', ['id' => $imported->id, 'name' => 'Home edit', 'status' => 'draft']);
            $this->getJson('/api/storefront')->assertOk()
                ->assertJsonMissing(['slug' => 'home-living'])
                ->assertJsonFragment(['homepage.good-taste' => 'Good taste.']);

            $product['status'] = 'active';
            $this->post('/admin/products/edit/'.$record->id, $product)->assertSessionHasNoErrors();
            $collections = fn (): array => collect($this->getJson('/api/storefront')->assertOk()->json('products'))
                ->firstWhere('slug', $productSlug)['collections'];
            $this->assertSame([], $collections());

            $this->post('/admin/products/edit/'.$record->id, $product + ['is_new_arrival' => 1, 'is_featured' => 0])
                ->assertSessionHasNoErrors();
            $this->assertSame(['new'], $collections());

            $this->post('/admin/products/edit/'.$record->id, $product + ['is_new_arrival' => 0, 'is_featured' => 1])
                ->assertSessionHasNoErrors();
            $this->assertSame(['trending'], $collections());

            $this->post('/admin/products/'.$record->id.'/variants', [
                'variant_name' => 'Burgundy', 'variant_sku' => 'VAR-'.$suffix,
                'variant_price' => '13.50', 'variant_active' => 1, 'variant_default' => 1,
            ])->assertSessionHasNoErrors()->assertRedirect();
            $this->getJson('/admin/overview-data')->assertOk()->assertJsonFragment([
                'title' => 'CMS find',
                'href' => '/admin/products/edit/'.$record->id,
            ]);
            $image = $record->images()->sole();
            Storage::disk('public')->assertExists($image->image_path);
            $this->get('/api/media/'.basename($image->image_path))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->getJson('/admin/media?q='.rawurlencode($image->image_path))->assertOk()->assertJsonPath('data.0.path', $image->image_path);
            $this->post('/admin/media/details', ['path' => $image->image_path, 'alt' => 'Test photo', 'replacement' => $this->photo()])
                ->assertSessionHasNoErrors()->assertRedirect('/admin/media');
            $updatedPath = $image->fresh()->image_path;
            $this->assertNotSame($image->image_path, $updatedPath);
            $this->getJson('/api/storefront')->assertJsonFragment(['alt' => 'Test photo']);
            $this->delete('/admin/media', ['path' => $updatedPath])->assertSessionHasErrors('path');

            $this->post('/admin/pages/edit', [
                'title' => 'CMS information', 'slug' => $pageSlug = 'cms-info-'.$suffix,
                'status' => 'published', 'content' => 'Published information',
                'layout' => 'wide', 'edit_blocks' => '1',
                'blocks' => [['id' => 'extra', 'title' => 'See more', 'body' => 'Structured section', 'image' => $this->photo()]],
            ])->assertSessionHasNoErrors()->assertRedirect();

            $this->post('/admin/banners/edit', [
                'title' => $bannerTitle = 'CMS campaign '.$suffix, 'placement' => 'homepage',
                'status' => 'active', 'sort_order' => 0, 'image' => $this->photo(),
                'target_url' => '/shop?sort=new',
            ])->assertSessionHasNoErrors()->assertRedirect();

            $this->getJson('/api/storefront')->assertOk()->assertJsonFragment([
                'slug' => $productSlug, 'price' => 12.5, 'compareAt' => 17.99,
            ])->assertJsonFragment([
                'name' => 'Burgundy', 'price' => 13.5,
            ])->assertJsonFragment([
                'slug' => $pageSlug, 'content' => 'Published information',
            ])->assertJsonFragment([
                'title' => $bannerTitle, 'href' => '/shop?sort=new',
            ])->assertJsonMissingPath('products.0.purchase_cost');

            $this->get('/admin/pages?q='.$productSlug.'&type=Product&status=Published')
                ->assertOk()->assertSee('/products/'.$productSlug)->assertDontSee('/categories/'.$categorySlug);
            $this->get('/admin/pages?q='.$pageSlug)->assertOk()->assertSee('/pages/'.$pageSlug);
            $this->getJson('/admin/pages/preview-data/'.$pageSlug)->assertOk()->assertJsonPath('blocks.0.title', 'See more');
            $this->getJson('/api/storefront')->assertJsonFragment(['body' => 'Structured section', 'title' => 'See more']);
            $pageId = Page::query()->where('slug', $pageSlug)->sole()->id;
            $this->delete('/admin/pages/'.$pageId)->assertRedirect('/admin/pages');
            $this->getJson('/api/storefront')->assertJsonMissing(['slug' => $pageSlug]);
            $this->post('/admin/products/bulk', ['operation' => 'draft', 'ids' => [$record->id]])
                ->assertSessionHasNoErrors()->assertRedirect('/admin/products');
            $this->getJson('/api/storefront')->assertJsonMissing(['slug' => $productSlug]);
            $this->post('/admin/products/bulk', ['operation' => 'active', 'ids' => [$record->id]])
                ->assertSessionHasNoErrors()->assertRedirect('/admin/products');

            $category->update(['status' => 'draft']);
            $this->get('/admin/pages?q='.$productSlug.'&status=Hidden')->assertOk()->assertSee('/products/'.$productSlug);
            $this->getJson('/api/storefront')->assertJsonMissing(['slug' => $productSlug]);

            $category->update(['status' => 'active']);
            $this->get('/admin/products?q='.urlencode($record->name))->assertOk()
                ->assertSee('Actions for '.$record->name)->assertSee('Duplicate')->assertSee('SEO')->assertSee('Delete '.$record->name);
            $this->get('/admin/products/'.$record->id.'/seo')->assertOk()->assertSee('Search title');
            $this->patch('/admin/products/'.$record->id.'/seo', [
                'meta_title' => 'Product search title', 'meta_description' => 'Product search description',
            ])->assertSessionHasNoErrors()->assertRedirect();
            $this->patch('/admin/categories/'.$category->id.'/seo', [
                'meta_title' => 'Category search title', 'meta_description' => 'Category search description',
            ])->assertSessionHasNoErrors()->assertRedirect();
            $this->getJson('/api/storefront')->assertOk()
                ->assertJsonFragment(['slug' => $productSlug, 'metaTitle' => 'Product search title'])
                ->assertJsonFragment(['slug' => $categorySlug, 'metaDescription' => 'Category search description']);

            $this->post('/admin/products/'.$record->id.'/duplicate')->assertRedirect();
            $copy = $category->products()->where('slug', 'like', $productSlug.'-copy-%')->sole();
            $this->assertSame('draft', $copy->status);
            $this->assertNotSame($record->sku, $copy->sku);
            $this->assertSame($record->images()->sole()->image_path, $copy->images()->sole()->image_path);
            $this->assertNotSame($record->variants()->sole()->sku, $copy->variants()->sole()->sku);
            $this->getJson('/api/storefront')->assertJsonMissing(['slug' => $copy->slug]);
            $this->delete('/admin/products/'.$copy->id)->assertRedirect('/admin/products');
            $this->post('/admin/categories/'.$category->id.'/duplicate')->assertRedirect();
            $categoryCopy = Category::query()->where('slug', 'like', $categorySlug.'-copy-%')->sole();
            $this->assertSame('draft', $categoryCopy->status);
            $this->assertSame(0, $categoryCopy->products()->count());
            $this->get('/admin/products/'.$record->id.'/delete')->assertOk()->assertSee($record->name);
            $this->delete('/admin/categories/'.$category->id)->assertSessionHasErrors('category');
            $this->delete('/admin/products/'.$record->id)->assertRedirect('/admin/products');
            $this->assertSoftDeleted($record);
            $this->get('/admin/products/edit/'.$record->id)->assertNotFound();
            $this->getJson('/api/storefront')->assertJsonMissing(['slug' => $productSlug]);
            $this->delete('/admin/categories/'.$category->id)->assertRedirect('/admin/categories');
            $this->assertSoftDeleted($category);
            $this->getJson('/api/storefront')->assertJsonMissing(['slug' => $categorySlug]);
        } finally {
            DB::rollBack();
        }
    }

    public function test_page_builder_isolates_drafts_and_restores_revisions(): void
    {
        if (getenv('CMS_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Set CMS_TEST_MYSQL=1 to run against a migrated MySQL database with rollback.');
        }

        config(['database.default' => 'mysql', 'database.connections.mysql.database' => getenv('DB_DATABASE')]);
        DB::beginTransaction();
        Storage::fake('public');
        try {
            $owner = User::factory()->create();
            $owner->roles()->attach(Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']));
            $slug = 'phase-b-'.Str::lower(Str::random(12));
            $live = $this->getJson('/api/storefront')->assertOk()->json('homepageSections');
            $this->getJson('/admin/page-builder/preview/about')->assertUnauthorized();
            $this->actingAs($owner);

            $this->get('/admin/pages')->assertOk()->assertSee('Create page')->assertSee('Preview');
            $this->get('/admin/page-builder/about')->assertOk()->assertSee('native-hero')->assertSee('native-body');
            $this->get('/admin/homepage')->assertOk()->assertSee('Section library')->assertSee('Saved draft storefront preview');

            $image = $this->postJson('/admin/media', ['images' => [$this->photo()]])->assertCreated()->json('0.path');
            $this->post('/admin/media/details', ['path' => $image, 'title' => 'Campaign image', 'alt' => 'Campaign alt'])
                ->assertSessionHasNoErrors();
            $this->getJson('/admin/media?q=Campaign')->assertOk()->assertJsonPath('data.0.title', 'Campaign image');

            $layout = HomepageLayout::query()->findOrFail(1);
            $home = [
                'sections' => [
                    ['id' => 'phase-b-cta', 'type' => 'cta', 'enabled' => true, 'title' => 'Shop the edit', 'button_url' => '/shop', 'button_label' => 'Shop now'],
                    ['id' => 'hero', 'type' => 'hero', 'enabled' => true, 'title' => 'Builder hero draft', 'library_image' => $image],
                    ['id' => 'categories', 'type' => 'categories', 'enabled' => false],
                ],
                'revision' => $layout->revision,
            ];
            $this->post('/admin/homepage', [...$home, 'intent' => 'draft'])->assertSessionHasNoErrors();
            $this->getJson('/admin/homepage/preview-data')->assertOk()
                ->assertJsonPath('0.id', 'phase-b-cta')->assertJsonPath('1.title', 'Builder hero draft')
                ->assertJsonPath('1.alt', 'Campaign alt')->assertJsonPath('2.enabled', false);
            $this->getJson('/api/storefront')->assertJsonPath('homepageSections', $live);

            $homeDraft = BuilderRevision::query()->where('subject', 'homepage')->latest('id')->firstOrFail();
            $this->post('/admin/homepage', [...$home, 'revision' => $layout->revision + 1, 'intent' => 'publish'])->assertSessionHasNoErrors();
            $this->getJson('/api/storefront')->assertJsonPath('homepageSections.1.title', 'Builder hero draft');
            $this->delete('/admin/media', ['path' => $image])->assertSessionHasErrors('path');
            $this->post('/admin/homepage/restore/'.$homeDraft->id, ['revision' => $layout->revision + 2])->assertSessionHasNoErrors();
            $this->getJson('/api/storefront')->assertJsonPath('homepageSections.0.id', 'phase-b-cta');

            $page = [
                'slug' => $slug, 'title' => 'Builder draft', 'content' => 'Introduction', 'layout' => 'wide',
                'sections' => [['id' => 'rich-text', 'type' => 'rich-text', 'enabled' => true, 'description' => 'Draft copy']],
                'revision' => 0,
            ];
            $this->post('/admin/page-builder', [...$page, 'intent' => 'draft'])
                ->assertSessionHasNoErrors()->assertRedirect('/admin/page-builder/'.$slug);
            $this->getJson('/api/storefront')->assertJsonMissing(['slug' => $slug]);
            $this->getJson('/admin/page-builder/preview/'.$slug)->assertOk()->assertJsonPath('blocks.0.description', 'Draft copy');
            $record = Page::query()->where('slug', $slug)->sole();
            $history = BuilderRevision::query()->where('subject', 'page:'.$record->id);
            $first = (clone $history)->latest('id')->firstOrFail();

            $this->post('/admin/page-builder/'.$slug, [...$page, 'title' => 'Builder published', 'revision' => $first->id, 'intent' => 'publish'])
                ->assertSessionHasNoErrors()->assertRedirect('/admin/page-builder/'.$slug);
            $this->getJson('/api/storefront')->assertJsonFragment(['slug' => $slug, 'title' => 'Builder published']);
            $published = (clone $history)->latest('id')->firstOrFail();
            $this->post('/admin/page-builder/'.$slug, [...$page, 'revision' => $first->id, 'intent' => 'draft'])
                ->assertSessionHasErrors('revision');

            $this->post('/admin/page-builder/'.$slug.'/restore/'.$first->id, ['revision' => $published->id])->assertSessionHasNoErrors();
            $this->getJson('/admin/page-builder/preview/'.$slug)->assertJsonPath('title', 'Builder draft');
            $this->getJson('/api/storefront')->assertJsonFragment(['slug' => $slug, 'title' => 'Builder published']);
            $this->get('/admin/page-builder/'.$slug)->assertOk()->assertSee('Revision history')->assertSee('Restore to draft');

            $this->post('/admin/page-builder/'.$slug.'/duplicate')->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame('draft', Page::query()->where('slug', 'like', $slug.'-copy-%')->sole()->status);
            $this->delete('/admin/pages/'.$record->id)->assertRedirect('/admin/pages');
            $this->getJson('/api/storefront')->assertJsonMissing(['slug' => $slug]);

            $legacy = Page::query()->create([
                'slug' => $slug.'-legacy', 'title' => 'Existing page', 'content' => 'Existing introduction',
                'status' => 'published', 'published_at' => now(), 'meta_title' => 'Existing SEO title',
                'blocks' => [['id' => 'previous-block', 'title' => 'Previous section', 'body' => 'Previous text']],
            ]);
            $this->get('/admin/page-builder/'.$legacy->slug)
                ->assertOk()->assertSee('Previous section')->assertSee('Previous text');
            $this->post('/admin/page-builder/'.$legacy->slug, [
                'title' => $legacy->title, 'content' => $legacy->content, 'revision' => 0, 'intent' => 'draft',
                'builder_sections' => json_encode([
                    ['id' => 'previous-block', 'type' => 'legacy', 'enabled' => '1', 'title' => 'Updated section', 'description' => 'Updated text'],
                ], JSON_THROW_ON_ERROR),
            ])->assertSessionHasNoErrors();
            $this->getJson('/admin/page-builder/preview/'.$legacy->slug)
                ->assertJsonPath('blocks.0.description', 'Updated text')->assertJsonPath('metaTitle', 'Existing SEO title');
            $this->assertSame('Previous text', $legacy->fresh()->blocks[0]['body']);

            $system = Page::query()->firstOrCreate(['slug' => 'about'], ['title' => 'About', 'status' => 'draft']);
            $this->delete('/admin/pages/'.$system->id)->assertForbidden();
        } finally {
            DB::rollBack();
        }
    }

    public function test_storefront_media_import_copies_bytes_and_reuses_duplicate_sources(): void
    {
        if (getenv('CMS_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Set CMS_TEST_MYSQL=1 to run against a migrated MySQL database with rollback.');
        }

        config(['database.default' => 'mysql', 'database.connections.mysql.database' => getenv('DB_DATABASE')]);
        DB::beginTransaction();
        $disk = Storage::fake('public');
        Http::preventStrayRequests();
        $bytes = file_get_contents(base_path('../twentyfinds-frontend/public/20ish-category-kitchen.webp'));
        Http::fake(['https://images.unsplash.com/*' => Http::response($bytes, 200, ['Content-Type' => 'image/webp'])]);

        try {
            $published = $this->getJson('/api/storefront')->assertOk()->json();
            $this->assertSame(0, Artisan::call('cms:import-storefront-media', ['--json' => true]));
            $first = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
            $this->assertGreaterThan(0, $first['duplicates']);
            $this->assertSame([], $first['failed']);
            $path = DB::table('media_sources')->where('source', '/20ish-category-kitchen.webp')->value('asset_path');
            $this->assertSame($bytes, $disk->get($path));
            $this->assertSame(hash('sha256', $bytes), DB::table('media_details')->where('path', $path)->value('sha256'));
            $this->assertGreaterThan(1, DB::table('media_sources')->where('asset_path', $path)->count());
            $this->get('/api/media/'.basename($path))->assertOk();

            $this->assertSame(0, Artisan::call('cms:import-storefront-media', ['--json' => true]));
            $second = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(0, $second['imported']);
            $this->assertSame(0, $second['drafts_updated']);
            $this->assertSame($first['library_records'], $second['library_records']);
            $this->assertSame($published, $this->getJson('/api/storefront')->assertOk()->json());
        } finally {
            DB::rollBack();
        }
    }

    public function test_new_in_editorial_import_preserves_drafts_and_publication(): void
    {
        if (getenv('CMS_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Set CMS_TEST_MYSQL=1 to run against a migrated MySQL database with rollback.');
        }

        config(['database.default' => 'mysql', 'database.connections.mysql.database' => getenv('DB_DATABASE')]);
        DB::beginTransaction();
        try {
            $owner = User::factory()->create();
            $owner->roles()->attach(Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']));
            $this->actingAs($owner);
            $publicPages = $this->getJson('/api/storefront')->assertOk()->json('pages');
            $importer = app(PageBuilderController::class);
            $importer->importBaseline('new-in');
            $this->assertFalse($importer->importBaseline('new-in'));
            $edit = $this->get('/admin/page-builder/new-in')->assertOk()
                ->assertSee('/shop?sort=new&amp;preview=builder&amp;frame=1', false)
                ->assertSee('Manage products');
            $sections = $edit->viewData('sections');
            $this->assertNotEmpty($sections[0]['title']);
            $sections[0]['title'] = 'A new editorial campaign';
            $sections[1]['wording']['shop.new-in-empty'] = 'An authored empty-state heading';
            $sections = array_map(fn (array $section): array => array_diff_key(
                $section,
                array_flip(['image_path', 'mobile_image_path']),
            ), $sections);
            $payload = [
                'title' => 'New In',
                'revision' => $edit->viewData('latest')->id,
                'builder_sections' => json_encode($sections, JSON_THROW_ON_ERROR),
            ];
            $this->post('/admin/page-builder/new-in', [...$payload, 'intent' => 'preview'])
                ->assertSessionHasNoErrors()->assertRedirect('/shop?sort=new&preview=builder');
            $preview = $this->getJson('/admin/page-builder/preview/new-in')->assertOk()
                ->assertJsonPath('blocks.0.title', 'A new editorial campaign');
            $this->assertSame('An authored empty-state heading', $preview->json('blocks.1.wording')['shop.new-in-empty']);
            $this->assertFalse($importer->importBaseline('new-in'));
            $this->getJson('/api/storefront')->assertJsonPath('pages', $publicPages);
            $payload['revision'] = $this->get('/admin/page-builder/new-in')->viewData('latest')->id;
            $this->post('/admin/page-builder/new-in', [...$payload, 'intent' => 'publish'])
                ->assertSessionHasNoErrors();
            $published = collect($this->getJson('/api/storefront')->assertOk()->json('pages'))->firstWhere('slug', 'new-in');
            $this->assertSame('A new editorial campaign', $published['blocks'][0]['title']);
            $this->assertSame('An authored empty-state heading', $published['blocks'][1]['wording']['shop.new-in-empty']);
        } finally {
            DB::rollBack();
        }
    }

    public function test_builder_preview_state_is_private_and_preserves_card_order_without_publishing(): void
    {
        if (getenv('CMS_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Set CMS_TEST_MYSQL=1 to run against a migrated MySQL database with rollback.');
        }

        config(['database.default' => 'mysql', 'database.connections.mysql.database' => getenv('DB_DATABASE')]);
        DB::beginTransaction();
        try {
            $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
            $owner = User::factory()->create();
            $owner->roles()->attach($role);
            $other = User::factory()->create();
            $other->roles()->attach($role);
            $live = $this->getJson('/api/storefront')->assertOk()->json('pages');
            $this->actingAs($owner);
            $sections = [[
                'id' => 'native-guides', 'type' => 'native-guides', 'enabled' => true, 'cards_present' => true,
                'cards' => [
                    ['id' => 'second', 'title' => 'Second guide', 'enabled' => true, 'button_link_type' => 'collection', 'button_link_ref' => 'system:wedding-nikah'],
                    ['id' => 'first', 'title' => 'First guide', 'enabled' => false],
                ],
            ]];
            $token = $this->postJson('/admin/page-builder/preview/about', [
                'title' => 'Private composition', 'sections' => $sections,
            ])->assertOk()->json('token');

            $this->getJson('/admin/page-builder/preview/about?state='.$token)->assertOk()
                ->assertJsonPath('blocks.0.cards.0.title', 'Second guide')
                ->assertJsonPath('blocks.0.cards.0.button_url', '/pages/wedding-nikah')
                ->assertJsonPath('blocks.0.cards.1.enabled', false);
            $this->actingAs($other)->getJson('/admin/page-builder/preview/about?state='.$token)->assertNotFound();
            $this->getJson('/api/storefront')->assertJsonPath('pages', $live);
        } finally {
            DB::rollBack();
        }
    }

    public function test_advanced_product_upload_generates_slugs_and_saves_options_with_six_photos(): void
    {
        if (getenv('CMS_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Set CMS_TEST_MYSQL=1 for local MySQL integration tests.');
        }
        config(['database.default' => 'mysql', 'database.connections.mysql.database' => getenv('DB_DATABASE')]);
        Storage::fake('public');
        DB::beginTransaction();
        try {
            $suffix = Str::lower(Str::random(10));
            $owner = User::factory()->create();
            $owner->roles()->attach(Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']));
            $category = Category::query()->create(['name' => 'Upload test', 'slug' => 'upload-'.$suffix, 'status' => 'active']);
            $subcategory = $category->children()->create(['name' => 'Upload subcategory', 'slug' => 'upload-child-'.$suffix, 'status' => 'active']);
            $data = [
                'name' => 'Little Charms '.$suffix, 'sku' => 'CHARM-'.$suffix, 'category_id' => $category->id,
                'subcategory_id' => $subcategory->id,
                'status' => 'active', 'selling_price' => '9.50', 'option_style' => 'design_colour',
                'short_description' => 'Handmade crochet charms.', 'description' => "Made by hand.\nChoose your design and colour.",
                'details' => ['material' => 'Cotton', 'highlights' => "Handmade\nLightweight"],
                'new_variants' => [
                    ['design' => 'Flower', 'color' => 'Burgundy', 'color_hex' => '#800020', 'stock' => 4],
                    ['design' => 'Flower', 'color' => 'Ivory', 'color_hex' => '#FAF7F2', 'price' => '11.00', 'stock' => 0],
                    ['design' => 'Star', 'color' => 'Gold'],
                ],
            ];
            $this->actingAs($owner)->get('/admin/products/edit')->assertOk()->assertSee('Design selection and colour palette')->assertSee('cms-product-editor.js')
                ->assertSee('name="subcategory_id"', false)->assertSee('<label>Price <input', false)->assertDontSee('Previous price');
            $this->post('/admin/products/edit', [...$data, 'subcategory_id' => $category->id])->assertSessionHasErrors('subcategory_id');
            $this->post('/admin/products/edit', [...$data, 'new_variants' => [['design' => 'Flower', 'stock' => 4]]])
                ->assertSessionHasErrors('new_variants.0.color');
            $this->post('/admin/products/edit', [...$data, 'images' => array_map(fn () => $this->photo(), range(1, 6))])
                ->assertSessionHasNoErrors()->assertRedirect();
            $product = $subcategory->products()->where('sku', $data['sku'])->sole();
            $this->get('/admin/products/edit/'.$product->id)->assertOk()->assertSee('value="'.$subcategory->id.'" selected', false);
            $this->assertSame('little-charms-'.$suffix, $product->slug);
            $this->assertCount(6, $product->images);
            Storage::disk('public')->assertExists($product->images->pluck('image_path')->all());
            $payload = collect($this->getJson('/api/storefront')->assertOk()->json('products'))->firstWhere('slug', $product->slug);
            $this->assertSame('design_colour', $payload['optionStyle']);
            $this->assertSame('Cotton', $payload['details']['material']);
            $this->assertSame('#800020', $payload['variants'][0]['options']['color_hex']);
            $this->assertTrue($payload['variants'][0]['inStock']);
            $this->assertFalse($payload['variants'][1]['inStock']);
            $this->assertNull($product->variants()->where('name', 'Star / Gold')->sole()->inventory);
            $this->assertTrue($payload['variants'][2]['inStock']);

            unset($data['new_variants']);
            $this->post('/admin/products/edit', [...$data, 'sku' => 'COPY-'.$suffix, 'option_style' => 'simple', 'initial_stock' => 0])
                ->assertSessionHasNoErrors();
            $copy = $subcategory->products()->where('sku', 'COPY-'.$suffix)->sole();
            $this->assertSame($product->slug.'-2', $copy->slug);
            $this->assertSame(0, $copy->variants()->sole()->inventory->available_quantity);
            $this->post('/admin/products/edit/'.$product->id, [...$data, 'name' => 'Updated title'])
                ->assertSessionHasNoErrors();
            $this->assertSame($product->slug, $product->fresh()->slug);
            $this->assertSame(3, $product->variants()->count());
            $this->post('/admin/products/edit', [
                'name' => 'Minimal Product '.$suffix, 'category_id' => $category->id,
                'status' => 'draft', 'selling_price' => '5.00',
            ])->assertSessionHasNoErrors();
            $minimal = $category->products()->where('slug', 'minimal-product-'.$suffix)->sole();
            $this->assertStringStartsWith('PROD-', $minimal->sku);
        } finally {
            DB::rollBack();
        }
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('test.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jHrkAAAAASUVORK5CYII=',
        ));
    }
}
