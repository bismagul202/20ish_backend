<?php

namespace Tests\Feature;

use App\Jobs\SendBusinessEmail;
use App\Models\BusinessEmail;
use App\Models\Category;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class CategoryLaunchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('CMS_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Set CMS_TEST_MYSQL=1 to use local MySQL with rollback.');
        }

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => getenv('DB_DATABASE'),
            'business-email.enabled' => false,
            'mail.mailers.hello.transport' => 'array',
            'mail.mailers.hello.password' => 'fixture-only',
        ]);
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
    }

    public function test_category_editor_controls_public_availability_without_changing_relationships(): void
    {
        $root = $this->category('active');
        $child = $this->category('active', ['parent_id' => $root->id]);
        $product = $child->products()->create([
            'name' => 'Category feature item', 'slug' => 'item-'.$child->slug, 'sku' => 'sku-'.$child->slug,
            'status' => 'active', 'selling_price' => '12.50',
        ]);
        $this->getJson('/api/storefront')->assertOk()->assertJsonFragment(['slug' => $product->slug]);
        $url = '/admin/categories/edit/'.$root->id;
        $this->actingAs($this->admin())->get($url)->assertOk()->assertSee('Coming Soon')->assertSee('Visible on storefront');
        $this->get('/admin/categories?q='.$root->name)->assertOk()->assertSee($url);
        $childUrl = '/admin/categories/edit/'.$child->id;
        $this->get('/admin/categories?q='.$child->name)->assertOk()->assertDontSee($childUrl);
        $this->get('/admin/categories?tab=subcategories&q='.$child->name)
            ->assertOk()->assertSee($childUrl)->assertSee($root->name)->assertDontSee($url);
        $this->get('/admin/categories/edit?preset=subcategory')->assertOk()->assertSee('Add subcategory')->assertSee('Select a parent category');
        $this->post('/admin/categories/edit?preset=subcategory', [
            'name' => 'Unassigned subcategory', 'slug' => 'unassigned-subcategory', 'sort_order' => 0, 'status' => 'draft',
        ])->assertSessionHasErrors('parent_id');
        $other = $this->category('active');
        $this->get('/admin/products?category='.$root->id)->assertOk()
            ->assertSee('Filter by subcategory')->assertSee($product->name);
        $this->get('/admin/products?category='.$root->id.'&subcategory='.$child->id)->assertOk()->assertSee($product->name);
        $this->get('/admin/products?category='.$other->id.'&subcategory='.$child->id)->assertOk()->assertDontSee($product->name);
        $data = [
            'name' => $root->name, 'slug' => $root->slug, 'sort_order' => 15, 'status' => 'coming_soon',
            'storefront_visible' => true, 'notify_enabled' => false, 'coming_soon_heading' => 'An upcoming range',
            'coming_soon_description' => 'This range brings together thoughtful items for organising a small desk or setting up a comfortable reading corner.',
            'expected_launch_date' => today()->addMonth()->toDateString(),
        ];
        $this->post($url, $data)->assertRedirect();
        $storefront = $this->getJson('/api/storefront')->assertOk();
        $this->assertNotContains($root->slug, array_column($storefront->json('categories'), 'slug'));
        $storefront->assertJsonMissing(['slug' => $child->slug])->assertJsonMissing(['slug' => $product->slug]);
        $upcoming = collect($storefront->json('upcomingCategories'))->firstWhere('slug', $root->slug);
        $this->assertSame('An upcoming range', $upcoming['heading']);
        $this->assertFalse($upcoming['notifyEnabled']);
        $this->assertTrue($upcoming['indexable']);
        $this->assertSame($data['expected_launch_date'], $upcoming['expectedLaunchDate']);
        $this->assertSame($root->id, $child->fresh()->parent_id);
        $this->assertSame($child->id, $product->fresh()->category_id);

        foreach (['hidden', 'draft'] as $status) {
            $this->post($url, [...$data, 'status' => $status])->assertRedirect();
            $this->getJson('/api/storefront')->assertJsonMissing(['slug' => $root->slug]);
        }
        $this->post($url, [...$data, 'status' => 'active', 'storefront_visible' => false])->assertRedirect();
        $this->getJson('/api/storefront')->assertJsonMissing(['slug' => $product->slug]);
        $this->post($url, [...$data, 'status' => 'active'])->assertRedirect();
        $this->getJson('/api/storefront')->assertJsonFragment(['slug' => $product->slug]);
    }

    public function test_customer_consent_is_category_specific_and_unsubscribe_links_are_revocable(): void
    {
        $category = $this->category('coming_soon');
        $otherCategory = $this->category('coming_soon');
        $url = '/api/categories/'.$category->slug.'/notify';
        $data = ['email' => 'LAUNCH@example.test', 'consent' => '1'];
        $this->postJson($url, ['email' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors(['email', 'consent']);
        $this->postJson($url, [...$data, 'website' => 'spam'])->assertUnprocessable()->assertJsonValidationErrors('website');
        $manageUrl = $this->postJson($url, $data)->assertOk()->assertJsonPath('subscribed', true)->json('manageUrl');
        $this->postJson($url, [...$data, 'email' => 'launch@example.test'])->assertOk()->assertJsonPath('manageUrl', null);
        $this->postJson('/api/categories/'.$otherCategory->slug.'/notify', $data)->assertOk();
        $this->postJson($url, $data)->assertTooManyRequests();

        $subscriber = $category->launchSubscriptions()->sole();
        $this->assertSame('launch@example.test', $subscriber->email);
        $this->assertNotNull($subscriber->consented_at);
        $this->assertSame(1, $otherCategory->launchSubscriptions()->count());
        $this->assertFalse(BusinessEmail::query()->where('recipient', $subscriber->email)->where('template', 'category-launch')->exists());
        $this->get($manageUrl)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertNull($subscriber->fresh()->unsubscribed_at);
        $this->post($manageUrl)->assertRedirect($manageUrl);
        $this->get($manageUrl)->assertOk()->assertSee('You’re unsubscribed');
        $this->assertNotNull($subscriber->fresh()->unsubscribed_at);
        $this->assertNull($otherCategory->launchSubscriptions()->sole()->unsubscribed_at);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1']);
        $nextLink = $this->postJson($url, $data)->assertOk()->json('manageUrl');
        $this->assertNotSame($manageUrl, $nextLink);
        $this->get($manageUrl)->assertNotFound();
        $this->actingAs($this->admin())->get('/admin/category-launch?category='.$category->id)->assertOk()->assertSee('1 subscribed');
        $csv = $this->get('/admin/category-launch/export?category='.$category->id)->assertOk()->streamedContent();
        $this->assertStringContainsString('launch@example.test', $csv);
        $this->assertStringNotContainsString($otherCategory->name, $csv);
    }

    public function test_approved_launch_uses_hello_and_rechecks_consent_before_sending(): void
    {
        $category = $this->category('coming_soon');
        $first = $category->launchSubscriptions()->create(['email' => 'first@example.test', 'token' => str_repeat('b', 64), 'consented_at' => now()]);
        $second = $category->launchSubscriptions()->create(['email' => 'second@example.test', 'token' => str_repeat('c', 64), 'consented_at' => now()]);
        $approvalUrl = '/admin/email/category-launch/'.$category->id;
        $this->actingAs(User::factory()->create())->postJson($approvalUrl, ['confirm' => '1'])->assertForbidden();
        $this->actingAs($this->admin())->postJson($approvalUrl, ['confirm' => '1'])->assertConflict();
        $category->update(['status' => 'active']);
        $this->postJson($approvalUrl)->assertUnprocessable();
        $this->post($approvalUrl, ['confirm' => '1'])->assertRedirect();
        $this->post($approvalUrl, ['confirm' => '1'])->assertRedirect();

        $emails = BusinessEmail::query()->where('reference', 'CAT-'.$category->id)->get()->keyBy('recipient');
        $this->assertCount(2, $emails);
        $this->assertSame('hello@20ish.store', $emails[$first->email]->sender);
        $this->assertSame('pending', $emails[$first->email]->status);
        $this->assertNotEmpty($emails[$first->email]->content['unsubscribe_url']);

        $this->delete('/admin/category-launch/'.$second->id)->assertRedirect();
        config(['business-email.enabled' => true]);
        foreach ($emails as $email) {
            $email->update(['status' => 'queued']);
            (new SendBusinessEmail($email->id))->handle();
        }
        $this->assertSame('accepted', $emails[$first->email]->fresh()->status);
        $this->assertSame('cancelled', $emails[$second->email]->fresh()->status);
        $mail = Mail::mailer('hello')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame('hello@20ish.store', $mail->getFrom()[0]->getAddress());
        $this->assertSame($first->email, $mail->getTo()[0]->getAddress());
        $this->assertStringContainsString('/api/category-launch/unsubscribe/', $mail->getHtmlBody());
    }

    private function category(string $status, array $attributes = []): Category
    {
        $suffix = Str::lower(Str::random(12));

        return Category::query()->create(['name' => 'Test Range '.$suffix, 'slug' => 'range-'.$suffix, 'status' => $status, ...$attributes]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']));

        return $user;
    }
}
