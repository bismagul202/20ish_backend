<?php

namespace Tests\Feature;

use App\Models\BuilderRevision;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorefrontBuilderTest extends TestCase
{
    public function test_storefront_builder_drafts_previews_and_publish_are_isolated(): void
    {
        if (getenv('CMS_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Set CMS_TEST_MYSQL=1 to use a migrated MySQL database with rollback.');
        }

        config(['database.default' => 'mysql', 'database.connections.mysql.database' => getenv('DB_DATABASE')]);
        DB::beginTransaction();
        Storage::fake('public');

        try {
            $base = '/admin/storefront-builder/';
            $this->getJson($base.'header/preview-data')->assertUnauthorized();
            $this->actingAs(User::factory()->create())->getJson($base.'footer/preview-data')->assertForbidden();
            $role = Role::query()->firstOrCreate(['slug' => 'content-manager'], ['name' => 'Content manager']);
            $editor = User::factory()->create();
            $editor->roles()->attach($role);
            $this->actingAs($editor);

            $initial = $this->getJson('/api/storefront')->assertOk()->json();
            $version = fn (string $module): int => (int) BuilderRevision::query()->where('subject', 'storefront:'.$module)->max('id');
            $save = fn (string $module, array $rows, string $intent = 'draft') => $this->postJson($base.$module, [
                'builder_sections' => json_encode($rows, JSON_THROW_ON_ERROR),
                'intent' => $intent,
                'revision' => $version($module),
            ]);

            $header = $this->get($base.'header')->assertOk()->assertSee('Media Library')->viewData('sections');
            $asset = 'cms/'.str_repeat('a', 40).'.webp';
            Storage::disk('public')->put($asset, 'existing-image');
            DB::table('media_details')->insert(['path' => $asset]);
            $mediaCount = DB::table('media_details')->count();
            $header[0]['logo'] = $asset;
            $header[0]['mobile_logo'] = $asset;
            $header[0]['favicon'] = null;
            $header[0]['announcement_title'] = 'Phase C test title';
            $header[0]['wording']['header.search'] = 'Find products';
            $header[0]['button_link_type'] = 'internal';
            $header[0]['button_url'] = '/shop?sort=new';

            $preview = $this->postJson($base.'header/preview-data', ['builder_sections' => json_encode($header)])->assertOk()->json('token');
            $this->getJson($base.'header/preview-data?state='.$preview)->assertOk()
                ->assertJsonPath('0.announcement_title', 'Phase C test title');
            $otherEditor = User::factory()->create();
            $otherEditor->roles()->attach($role);
            $this->actingAs($otherEditor)->getJson($base.'header/preview-data?state='.$preview)->assertNotFound();
            $this->actingAs($editor);

            $stale = $version('header');
            $save('header', $header)->assertRedirect($base.'header');
            $this->getJson('/api/storefront')->assertJsonPath('storefrontBuilders', $initial['storefrontBuilders']);
            $this->postJson($base.'header', ['intent' => 'publish', 'revision' => $stale, 'builder_sections' => json_encode($header)])
                ->assertUnprocessable()->assertJsonValidationErrors('revision');
            $save('header', $header, 'publish')->assertRedirect($base.'header');
            $this->getJson('/api/storefront')->assertJsonPath('storefrontBuilders.header.0.announcement_title', 'Phase C test title')
                ->assertJsonPath('storefrontBuilders.header.0.logo', '/api/media/'.basename($asset))
                ->assertJsonPath('storefrontBuilders.header.0.href', '/shop?sort=new');

            $category = Category::query()->create(['name' => 'Builder test category', 'slug' => 'builder-test-category', 'status' => 'active']);
            $product = Product::query()->create([
                'category_id' => $category->id,
                'name' => 'Builder test product',
                'slug' => 'builder-test-product',
                'sku' => 'BUILDER-TEST-PRODUCT',
                'selling_price' => '5.00',
                'status' => 'active',
            ]);
            $navigation = [
                ['id' => 'desktop-mega', 'type' => 'mega', 'menu' => 'desktop', 'label' => 'Categories', 'enabled' => '1'],
                ['id' => 'group', 'type' => 'group', 'menu' => 'desktop', 'label' => 'Our range', 'parent' => 'desktop-mega', 'enabled' => '1'],
                ['id' => 'category', 'type' => 'link', 'menu' => 'desktop', 'label' => 'Current category', 'parent' => 'group', 'enabled' => '1',
                    'button_link_type' => 'category', 'button_link_ref' => 'category:'.$category->id],
                ['id' => 'mobile-shop', 'type' => 'link', 'menu' => 'mobile', 'label' => 'Shop', 'enabled' => '1',
                    'button_link_type' => 'page', 'button_link_ref' => 'system:shop'],
                ['id' => 'mobile-product', 'type' => 'link', 'menu' => 'mobile', 'label' => 'Current product', 'enabled' => '1',
                    'button_link_type' => 'product', 'button_link_ref' => 'product:'.$product->id],
                ['id' => 'hidden-link', 'type' => 'link', 'menu' => 'mobile', 'label' => 'Hidden', 'enabled' => '0',
                    'button_link_type' => 'page', 'button_link_ref' => 'system:about'],
            ];
            $this->get($base.'navigation')->assertOk()->assertSee('Existing Page');
            $invalid = $navigation;
            $invalid[1]['parent'] = 'group';
            $save('navigation', $invalid)->assertUnprocessable()->assertJsonValidationErrors('builder_sections');
            $save('navigation', $navigation, 'publish')->assertRedirect($base.'navigation');
            $this->getJson('/api/storefront')->assertJsonPath('storefrontBuilders.navigation.0.children.0.children.0.href', '/categories/builder-test-category')
                ->assertJsonPath('storefrontBuilders.navigation.1.menu', 'mobile')
                ->assertJsonPath('storefrontBuilders.navigation.2.href', '/products/builder-test-product')
                ->assertJsonCount(3, 'storefrontBuilders.navigation');
            $category->update(['slug' => 'builder-test-renamed']);
            $this->getJson('/api/storefront')->assertJsonPath('storefrontBuilders.navigation.0.children.0.children.0.href', '/categories/builder-test-renamed');

            $footer = $this->get($base.'footer')->assertOk()->assertSee('Payment image')->viewData('sections');
            $footer[0]['logo'] = $asset;
            $footer[] = ['id' => 'test-column', 'type' => 'column', 'label' => 'Builders', 'enabled' => '1'];
            $footer[] = ['id' => 'test-link', 'type' => 'link', 'parent' => 'test-column', 'label' => 'Our story', 'enabled' => '1',
                'button_link_type' => 'collection', 'button_link_ref' => 'system:our-handmade-story'];
            $save('footer', $footer)->assertRedirect($base.'footer');
            $savedFooter = $version('footer');
            $save('footer', $footer, 'publish')->assertRedirect($base.'footer');
            $this->post($base.'footer/restore/'.$savedFooter, ['revision' => $version('footer')])->assertRedirect($base.'footer');
            array_pop($footer);
            $save('footer', $footer)->assertRedirect($base.'footer');
            $public = $this->getJson('/api/storefront')->assertOk()->json();
            $column = collect($public['storefrontBuilders']['footer'])->firstWhere('id', 'test-column');
            $this->assertSame('/pages/our-handmade-story', $column['children'][0]['href']);
            $this->assertSame($initial['homepageSections'], $public['homepageSections']);
            $this->assertSame($initial['pages'], $public['pages']);
            $this->assertSame($mediaCount, DB::table('media_details')->count());
        } finally {
            DB::rollBack();
        }
    }
}
