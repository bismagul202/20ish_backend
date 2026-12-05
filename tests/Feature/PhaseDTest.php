<?php

namespace Tests\Feature;

use App\Models\BuilderRevision;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhaseDTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('CMS_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Set CMS_TEST_MYSQL=1 to use the migrated MySQL database with rollback.');
        }
        config(['database.default' => 'mysql', 'database.connections.mysql.database' => getenv('DB_DATABASE')]);
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $role = Role::query()->firstOrCreate(['slug' => 'content-manager'], ['name' => 'Content manager']);
        $editor = User::factory()->create();
        $editor->roles()->attach($role);
        $this->actingAs($editor);
    }

    public function test_appearance_preview_and_restore_do_not_publish_changes(): void
    {
        $path = '/admin/website/appearance';
        $initial = $this->getJson('/api/storefront')->assertOk()->json('appearance');
        $version = $this->version('appearance');
        $this->get($path)->assertOk()->assertSee('Primary brand')->assertSee('Tablet');
        $this->postJson($path.'/preview-data', ['values' => ['primary' => 'red;display:none']])
            ->assertUnprocessable();
        $values = ['primary' => '#112233', 'heading_font' => 'system', 'columns_mobile' => 1];
        $token = $this->postJson($path.'/preview-data', ['values' => $values])->assertOk()->json('token');
        $this->getJson($path.'/preview-data?state='.$token)->assertOk()
            ->assertJsonPath('--maroon', '#112233')->assertJsonPath('--display-face', 'system-ui, sans-serif');
        $editor = auth()->user();
        $this->actingAs(User::factory()->create())->getJson($path.'/preview-data?state='.$token)->assertForbidden();

        $this->actingAs($editor);
        $this->post($path, ['revision' => $version, 'intent' => 'draft', 'values' => $values])->assertRedirect($path);
        $draft = $this->version('appearance');
        $this->getJson('/api/storefront')->assertJsonPath('appearance', $initial);
        $this->post($path, ['revision' => $draft, 'intent' => 'publish', 'values' => ['primary' => '#334455']])->assertRedirect($path);
        $this->post($path.'/restore/'.$draft, ['revision' => $this->version('appearance')])->assertRedirect($path);
        $this->getJson($path.'/preview-data')->assertJsonPath('--maroon', '#112233');
        $this->getJson('/api/storefront')->assertJsonPath('appearance.--maroon', '#334455');
    }

    public function test_linked_sections_follow_published_revisions_and_copies_keep_their_content(): void
    {
        Storage::fake('public');
        $asset = 'cms/'.str_repeat('a', 39).'d.webp';
        Storage::disk('public')->put($asset, 'test-image');
        DB::table('media_details')->insertOrIgnore(['path' => $asset]);
        $path = '/admin/reusable-sections/edit';
        $block = ['id' => 'saved-promo', 'type' => 'promotion', 'title' => 'Original promotion', 'enabled' => true, 'library_image' => $asset];
        $this->get($path.'?type=promotion')->assertOk()->assertSee('Media Library');
        $location = $this->postJson($path, [
            'builder_sections' => json_encode([['id' => 'unrelated'], $block], JSON_THROW_ON_ERROR),
            'capture' => 'saved-promo', 'intent' => 'draft', 'revision' => 0,
        ])->assertOk()->json('url');
        $id = basename($location);
        $linked = [...$block, 'id' => 'linked', 'shared_section' => $id];
        $copy = [...$block, 'id' => 'copy'];
        $page = ['slug' => 'phase-d-test', 'title' => 'Phase D test', 'revision' => 0, 'intent' => 'publish', 'sections' => [$linked, $copy]];
        $this->postJson('/admin/page-builder', $page)->assertUnprocessable()->assertJsonValidationErrors('sections');
        $save = fn (string $intent, string $title) => $this->postJson($path.'/'.$id, [
            'sections' => [[...$block, 'title' => $title]], 'intent' => $intent, 'revision' => $this->version('section-'.$id),
        ])->assertOk();
        $save('publish', 'Original promotion');
        $this->postJson('/admin/page-builder', $page)->assertRedirect();
        $this->get('/admin/reusable-sections')->assertOk()->assertSee('Phase D test (Published)');
        $this->get('/admin/page-builder/phase-d-test')->assertOk()->assertSee('Add linked')->assertSee('Add copy');

        $storefront = fn () => collect($this->getJson('/api/storefront')->assertOk()->json('pages'))->firstWhere('slug', 'phase-d-test')['blocks'];
        $duplicate = $this->post('/admin/reusable-sections/'.$id.'/duplicate')->assertRedirect();
        $this->get($duplicate->headers->get('Location'))->assertOk()->assertSee('Original promotion (copy)');
        $save('draft', 'Changed promotion');
        $this->assertSame(['Original promotion', 'Original promotion'], array_column($storefront(), 'title'));
        $save('publish', 'Changed promotion');
        $blocks = $storefront();
        $this->assertSame(['Changed promotion', 'Original promotion'], array_column($blocks, 'title'));
        $this->assertSame('/api/media/'.basename($asset), $blocks[0]['image']);
        $this->assertArrayNotHasKey('shared_section', $blocks[0]);
    }

    public function test_redirect_and_seo_rules_reject_private_and_looping_destinations(): void
    {
        $path = '/admin/website/redirects';
        $rule = ['source' => '/phase-d-old', 'target' => '/about', 'status' => 302, 'active' => true];
        $save = fn (array $override = []) => $this->postJson($path, [...$rule, ...$override, 'revision' => $this->version('redirects')]);
        $save(['target' => '//example.org'])->assertUnprocessable();
        $save(['target' => '/checkout'])->assertUnprocessable();
        $save()->assertRedirect($path);
        $save(['source' => '/about', 'target' => '/about'])->assertUnprocessable();
        $this->getJson('/api/availability?path=/phase-d-old')->assertOk()
            ->assertJsonPath('redirect.target', '/about')->assertJsonPath('redirect.status', 302);

        $this->get('/admin/seo?path=/about')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('data-default-description=', false);
        $seo = ['title' => 'Phase D title', 'description' => 'Phase D description', 'allow_index' => false, 'allow_follow' => true, 'sitemap' => false];
        $this->postJson('/admin/seo', [...$seo, 'path' => '/checkout'])->assertUnprocessable();
        $this->postJson('/admin/seo', [...$seo, 'path' => '/about'])->assertRedirect();
        $this->getJson('/api/storefront')->assertOk()->assertJsonFragment(['title' => 'Phase D title'])->assertJsonFragment(['index' => false, 'sitemap' => false]);
    }

    private function version(string $module): int
    {
        return (int) BuilderRevision::query()->where('subject', 'site:'.$module)->max('id');
    }
}
