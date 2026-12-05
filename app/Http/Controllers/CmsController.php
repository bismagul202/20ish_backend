<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Banner;
use App\Models\BuilderRevision;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\Page;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class CmsController extends Controller
{
    public const BANNER_PLACEMENTS = [
        'homepage' => 'Homepage hero',
        'site-logo' => 'Website logo',
        'footer-logo' => 'Footer logo',
        'footer-payment-1' => 'Footer payment icon 1',
        'footer-payment-2' => 'Footer payment icon 2',
        'footer-payment-3' => 'Footer payment icon 3',
        'footer-payment-4' => 'Footer payment icon 4',
        'site-icon' => 'Browser tab icon',
        'promotion' => 'Promotion',
        'seasonal' => 'Seasonal edit',
        'seasonal-secondary' => 'Seasonal secondary image',
        'budget-5' => 'Under GBP 5 tile',
        'budget-10' => 'Under GBP 10 tile',
        'budget-20' => 'Under GBP 20 tile',
        'shop' => 'Shop All hero',
        'new-in' => 'New In hero',
        'about' => 'About hero',
        'about-fashion' => 'About fashion image',
        'about-stationery' => 'About stationery image',
        'contact' => 'Contact hero',
        'studio-handmade' => 'Homepage Handmade Studio',
        'studio-personalise' => 'Homepage Personalisation Studio',
        'studio-wedding-nikah' => 'Homepage Wedding & Nikah',
        'our-handmade-story' => 'Handmade story hero',
        'personalisation' => 'Personalisation guide hero',
        'wedding-nikah' => 'Wedding & Nikah guide hero',
    ];

    public const SECTIONS = [
        'products' => Product::class,
        'categories' => Category::class,
        'banners' => Banner::class,
        'pages' => Page::class,
    ];

    public function dashboard(Request $request): View|RedirectResponse
    {
        if (! $request->user()) {
            return view('cms.login');
        }

        Gate::authorize('manage-cms');
        if (! $request->user()->can('manage-cms-staff')) {
            return match (true) {
                $request->user()->can('manage-cms-content') => to_route('cms.homepage.edit'),
                $request->user()->can('manage-cms-products') => to_route('cms.section', 'products'),
                default => to_route('cms.orders.index'),
            };
        }

        $days = $request->integer('days', 30);
        $days = in_array($days, [7, 30, 90], true) ? $days : 30;
        $today = now()->startOfDay();
        $start = $today->copy()->subDays($days - 1);
        $orders = Order::query()->where('created_at', '>=', $start);
        $dailyPayments = Payment::query()->where('status', 'paid')->where('currency', 'GBP')
            ->where('paid_at', '>=', $start)
            ->selectRaw('DATE(paid_at) as payment_date, SUM(amount) as total')
            ->groupByRaw('DATE(paid_at)')->pluck('total', 'payment_date');
        $trend = collect(range(0, $days - 1))->mapWithKeys(function (int $offset) use ($start, $dailyPayments): array {
            $date = $start->copy()->addDays($offset)->toDateString();

            return [$date => (float) $dailyPayments->get($date, 0)];
        });
        $productCounts = Product::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('cms.dashboard', [
            'sections' => array_keys(self::SECTIONS),
            'recentOrders' => (clone $orders)->latest('id')->limit(5)->get(),
            'recentActivities' => ActivityLog::query()->where('created_at', '>=', $start)->with('actor')->latest('id')->limit(5)->get(),
            'lowStock' => Product::query()->where('status', 'active')
                ->whereHas('inventory', fn ($query) => $query->whereColumn('available_quantity', '<=', 'reorder_level')
                    ->where('product_variants.is_active', true))->withSum('inventory', 'available_quantity')
                ->orderBy('inventory_sum_available_quantity')->orderBy('id')->limit(8)->get(),
            'metrics' => [
                'Total products' => $productCounts->sum(),
                'Active products' => (int) $productCounts->get('active', 0),
                'Draft products' => (int) $productCounts->get('draft', 0),
                'Total categories' => Category::query()->count(),
                'Total orders' => (clone $orders)->count(),
                'Pending orders' => (clone $orders)->whereIn('status', ['pending', 'confirmed'])->count(),
                'Customers' => (clone $orders)->whereNotNull('customer_email')->distinct()->count('customer_email'),
                'Newsletter subscribers' => NewsletterSubscriber::query()->where('status', 'subscribed')->count(),
                'Paid revenue' => '£'.number_format($dailyPayments->sum(), 2),
            ],
            'days' => $days,
            'trend' => $trend,
        ]);
    }

    public function overview(): JsonResponse
    {
        $sections = collect(self::SECTIONS)->map(function (string $model, string $section): array {
            $published = $section === 'pages' ? 'published' : 'active';
            $counts = $model::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

            return [
                'total' => (int) $counts->sum(),
                'published' => (int) $counts->get($published, 0),
                'drafts' => (int) $counts->get('draft', 0),
            ];
        });

        $recent = collect(self::SECTIONS)->flatMap(function (string $model, string $section) {
            $label = in_array($section, ['products', 'categories'], true) ? 'name' : 'title';

            return $model::query()->latest('updated_at')->latest('id')->limit(6)
                ->get(['id', $label, 'status', 'updated_at'])
                ->map(fn (Model $item): array => [
                    'section' => $section,
                    'href' => route('cms.edit', [$section, $item->getKey()], absolute: false),
                    'title' => $item->$label,
                    'status' => $item->status,
                    'updated' => $item->updated_at,
                ]);
        })->sortByDesc('updated')->take(6)->values()->map(fn (array $item): array => [
            ...$item,
            'updated' => $item['updated']?->diffForHumans(),
        ]);

        return response()->json(compact('sections', 'recent'))->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request, string $section = 'products'): View
    {
        $search = $request->string('q')->trim()->limit(100)->toString();
        $title = in_array($section, ['products', 'categories'], true) ? 'name' : 'title';
        $placement = $section === 'banners' ? $request->string('placement')->toString() : '';
        $subcategoryTab = $section === 'categories' && $request->query('tab') === 'subcategories';
        $categories = $section === 'products' ? Category::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'parent_id']) : collect();
        $mainCategories = $categories->whereNull('parent_id');
        $children = $categories->groupBy('parent_id');
        $category = $mainCategories->firstWhere('id', $request->integer('category'));
        $branch = $category ? $this->categoryBranchIds($children, $category->id) : [];
        $subcategories = $categories->whereIn('id', array_slice($branch, 1));
        $subcategory = $subcategories->firstWhere('id', $request->integer('subcategory'));
        $categoryIds = $subcategory ? $this->categoryBranchIds($children, $subcategory->id) : $branch;
        $items = $this->model($section)->newQuery()
            ->when($section === 'categories', fn ($query) => $subcategoryTab
                ? $query->whereNotNull('parent_id')->with('parent:id,name')
                : $query->whereNull('parent_id'))
            ->when($placement !== '', fn ($query) => $query->whereIn('placement', $placement === 'homepage' ? ['homepage', 'hero'] : [$placement]))
            ->when($section === 'products', fn ($query) => $query->with([
                'images' => fn ($images) => $images->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id')->limit(1),
            ]))
            ->when($categoryIds !== [], fn ($query) => $query->whereIn('category_id', $categoryIds))
            ->when($search !== '', fn ($query) => $query->whereLike($title, '%'.$search.'%'))
            ->latest('id')->paginate(25)->withQueryString();

        return view('cms.index', compact('section', 'items', 'title', 'search', 'placement', 'mainCategories', 'subcategories', 'category', 'subcategory', 'subcategoryTab'));
    }

    private function categoryBranchIds(Collection $children, int $id): array
    {
        $ids = [$id];
        for ($index = 0; $index < count($ids); $index++) {
            foreach ($children->get($ids[$index], []) as $child) {
                $ids[] = $child->id;
            }
        }

        return $ids;
    }

    public function edit(Request $request, string $section, ?int $id = null): View
    {
        $item = $this->item($section, $id);
        $preset = $request->string('preset')->toString();
        if ($section === 'pages' && $id === null && isset(CmsPageIndexController::BUILT_IN[$preset]) && ! in_array($preset, ['shop', 'checkout'], true)) {
            $existing = Page::query()->where('slug', $preset)->first();
            $item = $existing ?? $item->fill([
                'slug' => $preset, 'title' => CmsPageIndexController::BUILT_IN[$preset][0], 'status' => 'draft',
            ]);
        }
        if ($section === 'banners' && $id === null && isset(self::BANNER_PLACEMENTS[$preset])) {
            $item->fill(['placement' => $preset, 'title' => self::BANNER_PLACEMENTS[$preset], 'status' => 'active']);
        }

        $categories = in_array($section, ['categories', 'products'], true)
            ? Category::query()->with('parent:id,name')->orderBy('name')->get(['id', 'name', 'parent_id'])
            : collect();

        $categoryRoots = [];
        if ($item instanceof Product) {
            $children = $categories->groupBy('parent_id');
            foreach ($categories->whereNull('parent_id') as $root) {
                foreach ($this->categoryBranchIds($children, $root->id) as $categoryId) {
                    $categoryRoots[$categoryId] = $root->id;
                }
            }
        }

        return view('cms.edit', compact('section', 'item', 'categories', 'categoryRoots'));
    }

    public function save(Request $request, string $section, ?int $id = null): RedirectResponse
    {
        $item = $this->item($section, $id);
        if ($item instanceof Page && $item->exists && BuilderRevision::query()->where('subject', 'page:'.$item->id)->exists()) {
            return to_route('cms.builder.edit', $item->slug)->withErrors(['page' => 'Use the page builder to update this page.']);
        }
        $data = $request->validate($this->rules($section, $item));
        if ($item instanceof Category && ! $item->exists && $request->query('preset') === 'subcategory') {
            $request->validate(['parent_id' => ['required']]);
        }
        if ($item instanceof Page && $item->exists && PageBuilderController::protected($item->slug) && $data['slug'] !== $item->slug) {
            throw ValidationException::withMessages(['slug' => 'System pages cannot be renamed.']);
        }
        $uploads = [];

        try {
            DB::transaction(function () use ($request, $item, $data, &$uploads): void {
                $variantData = $data['new_variants'] ?? [];
                $initialStock = $data['initial_stock'] ?? null;
                $subcategory = $data['subcategory_id'] ?? null;
                $libraryImage = isset($data['library_image']) && ! $request->hasFile('image')
                    ? CmsMediaController::libraryImage($data['library_image']) : null;
                $data = collect($data)->except(['image', 'images', 'library_image', 'mobile_image', 'category_banner', 'remove_mobile_image', 'remove_category_banner', 'coming_soon_banner', 'coming_soon_banner_library', 'remove_coming_soon_banner', 'new_variants', 'initial_stock', 'subcategory_id'])->all();
                $categoryField = $item instanceof Product ? 'category_id' : 'parent_id';
                if (isset($data[$categoryField]) && ! Category::query()->lockForUpdate()->find($data[$categoryField])) {
                    throw ValidationException::withMessages([$categoryField => 'This category is no longer available.']);
                }
                if ($item instanceof Category) {
                    $this->validateParent($item, $data['parent_id'] ?? null);
                    if ($request->hasFile('coming_soon_banner')) {
                        $data['coming_soon_banner_path'] = $uploads[] = $this->storeImage($request->file('coming_soon_banner'));
                    } elseif ($request->filled('coming_soon_banner_library')) {
                        $data['coming_soon_banner_path'] = CmsMediaController::libraryImage($request->string('coming_soon_banner_library')->toString());
                    } elseif ($request->boolean('remove_coming_soon_banner')) {
                        $data['coming_soon_banner_path'] = null;
                    }
                }
                if ($item instanceof Product) {
                    if ($subcategory !== null) {
                        $this->validateProductSubcategory((int) $data['category_id'], (int) $subcategory);
                        $data['category_id'] = $subcategory;
                    }
                    if (! empty($data['details'])) {
                        $data['details'] = array_filter($data['details'], fn ($value) => filled($value));
                    }
                    $data['slug'] = $data['slug'] ?? $item->slug ?? $this->availableProductSlug($data['name']);
                    $data['sku'] = $data['sku'] ?? $item->sku ?? 'PROD-'.Str::uuid();
                    if ($item->exists) {
                        Product::query()->lockForUpdate()->findOrFail($item->id);
                    }
                    if (array_key_exists('tags', $data)) {
                        $data['tags'] = collect(explode(',', $data['tags'] ?? ''))->map(trim(...))->filter()->unique()->values()->all();
                    }
                    $data['is_featured'] = $request->boolean('is_featured');
                    $data['is_bestseller'] = $request->boolean('is_bestseller');
                }
                if ($item instanceof Page) {
                    $data['published_at'] = $data['status'] === 'published' ? ($item->published_at ?? now()) : null;
                    if ($request->boolean('edit_blocks')) {
                        $previous = array_column($item->blocks ?? [], null, 'id');
                        $data['blocks'] = array_values(array_map(function (array $block) use ($previous, &$uploads): array {
                            $path = ($block['remove_image'] ?? false) ? null : ($previous[$block['id']]['image_path'] ?? null);
                            if (isset($block['image'])) {
                                $path = $uploads[] = $this->storeImage($block['image']);
                            }
                            unset($block['image'], $block['remove_image']);

                            return [...$block, 'image_path' => $path];
                        }, $data['blocks'] ?? []));
                    }
                    unset($data['edit_blocks']);
                }
                if ($request->hasFile('image')) {
                    $data['image_path'] = $uploads[] = $this->storeImage($request->file('image'));
                } elseif ($libraryImage !== null) {
                    $data['image_path'] = $libraryImage;
                }
                $secondaryImage = match (true) {
                    $item instanceof Banner => ['mobile_image', 'mobile_image_path'],
                    $item instanceof Category => ['category_banner', 'banner_path'],
                    default => null,
                };
                if ($secondaryImage) {
                    [$field, $column] = $secondaryImage;
                    if ($request->hasFile($field)) {
                        $data[$column] = $uploads[] = $this->storeImage($request->file($field));
                    } elseif ($request->boolean('remove_'.$field)) {
                        $data[$column] = null;
                    }
                }
                $item->fill($data)->save();
                if ($item instanceof Product) {
                    $this->addProductOptions($item, $variantData, $initialStock === null ? null : (int) $initialStock);
                    if ($item->status === 'active' && $item->requiresOptions() && ! $item->variants()->where('is_active', true)->exists()) {
                        throw ValidationException::withMessages(['new_variants' => 'Add at least one published option before publishing this product.']);
                    }
                }
                if ($item instanceof Product && $request->hasFile('images')) {
                    $nextOrder = (int) $item->images()->max('sort_order');
                    foreach ($request->file('images') as $image) {
                        $item->images()->create([
                            'image_path' => $uploads[] = $this->storeImage($image),
                            'sort_order' => ++$nextOrder,
                        ]);
                    }
                }
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($uploads);
            throw $exception;
        }

        return to_route('cms.edit', [$section, $item->getKey()])->with('notice', 'Changes saved.');
    }

    public function confirmDelete(string $section, int $id): View
    {
        $item = $this->item($section, $id);

        return view('cms.delete', compact('section', 'item'));
    }

    public function duplicate(string $section, int $id): RedirectResponse
    {
        $copy = DB::transaction(function () use ($section, $id): Model {
            $item = $this->model($section)->newQuery()->lockForUpdate()->findOrFail($id);
            $suffix = '-copy-'.Str::lower(Str::random(10));
            $copy = $item->replicate();
            $copy->name = Str::limit($item->name, 248, '').' (copy)';
            $copy->slug = rtrim(Str::limit($item->slug, 255 - strlen($suffix), ''), '-').$suffix;
            $copy->status = 'draft';
            if ($copy instanceof Product) {
                $copy->sku = Str::limit($item->sku, 255 - strlen($suffix), '').$suffix;
            }
            $copy->save();

            if ($item instanceof Product) {
                foreach ($item->images as $image) {
                    $copy->images()->save($image->replicate());
                }
                foreach ($item->variants as $variant) {
                    $variantCopy = $variant->replicate();
                    $variantCopy->sku = Str::limit($variant->sku, 245, '').'-'.Str::lower(Str::random(9));
                    $copy->variants()->save($variantCopy);
                }
            }

            return $copy;
        });

        return to_route('cms.edit', [$section, $copy->id])->with('notice', 'Draft copy created.');
    }

    public function seo(string $section, int $id): View
    {
        $item = $this->item($section, $id);

        return view('cms.seo', compact('section', 'item'));
    }

    public function saveSeo(Request $request, string $section, int $id): RedirectResponse
    {
        $data = $request->validate([
            'meta_title' => ['nullable', 'string', 'max:150'],
            'meta_description' => ['nullable', 'string', 'max:255'],
        ]);
        $this->item($section, $id)->update($data);

        return to_route('cms.seo', [$section, $id])->with('notice', 'SEO settings saved.');
    }

    public function destroy(string $section, int $id): RedirectResponse
    {
        DB::transaction(function () use ($section, $id): void {
            $item = $this->model($section)->newQuery()->lockForUpdate()->findOrFail($id);
            if ($item instanceof Category && ($item->children()->exists() || $item->products()->exists())) {
                throw ValidationException::withMessages([
                    'category' => 'Move or delete this category’s products and subcategories before deleting it.',
                ])->redirectTo(route('cms.confirm-delete', [$section, $id]));
            }
            if ($item instanceof Page && PageBuilderController::protected($item->slug)) {
                abort(403, 'System pages cannot be deleted.');
            }
            $item->delete();
        });

        return ($section === 'pages' ? to_route('cms.pages') : to_route('cms.section', $section))
            ->with('notice', 'Item deleted.');
    }

    public function bulkProducts(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'operation' => ['required', Rule::in(['active', 'draft', 'archived', 'delete'])],
            'ids' => ['required', 'array', 'min:1', 'max:25'],
            'ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);

        DB::transaction(function () use ($request, $data): void {
            $products = Product::query()->whereKey($data['ids'])->orderBy('id')->lockForUpdate()->get();
            if ($products->count() !== count($data['ids'])) {
                throw ValidationException::withMessages(['ids' => 'Some selected products are no longer available. Refresh and try again.']);
            }
            foreach ($products as $product) {
                if ($data['operation'] === 'delete') {
                    $product->delete();
                } else {
                    $product->update(['status' => $data['operation']]);
                }
            }
            ActivityLog::query()->create([
                'user_id' => $request->user()->id,
                'event' => 'bulk-update',
                'description' => 'Updated '.$products->count().' products',
                'properties' => ['operation' => $data['operation'], 'ids' => $data['ids']],
            ]);
        });

        return to_route('cms.section', 'products')->with('notice', count($data['ids']).' selected products updated.');
    }

    public function image(Product $product, int $image, string $action): RedirectResponse
    {
        DB::transaction(function () use ($product, $image, $action): void {
            Product::query()->lockForUpdate()->findOrFail($product->id);
            $photo = $product->images()->findOrFail($image);
            if ($action === 'remove') {
                $photo->delete();

                return;
            }

            $product->images()->update(['is_primary' => false]);
            $photo->update(['is_primary' => true]);
        });

        return to_route('cms.edit', ['products', $product->id])->with('notice', 'Product images updated.');
    }

    public function variant(Request $request, Product $product, ?int $variant = null): RedirectResponse
    {
        $option = $variant === null ? new ProductVariant : $product->variants()->findOrFail($variant);
        $data = $request->validate([
            'variant_name' => ['required', 'string', 'max:255'],
            'variant_sku' => ['required', 'string', 'max:255', Rule::unique('product_variants', 'sku')->ignore($option)],
            'variant_price' => ['nullable', 'numeric', 'decimal:0,2', 'between:0.01,19.99'],
            'variant_active' => ['sometimes', 'boolean'],
            'variant_default' => ['sometimes', 'boolean'],
            'variant_size' => ['nullable', 'string', 'max:80'],
            'variant_design' => ['nullable', 'string', 'max:80'],
            'variant_color' => ['nullable', 'string', 'max:80'],
            'variant_color_hex' => ['nullable', 'regex:/^#[0-9a-f]{6}$/iD'],
            'variant_material' => ['nullable', 'string', 'max:80'],
            'variant_stock_original' => ['nullable', 'integer', 'between:0,1000000'],
            'variant_stock' => ['nullable', 'integer', 'between:0,1000000'],
            'variant_reorder' => ['nullable', 'integer', 'between:0,1000000'],
        ]);

        DB::transaction(function () use ($product, $option, $data, $request): void {
            Product::query()->lockForUpdate()->findOrFail($product->id);
            $active = $request->boolean('variant_active');
            $default = $active && $request->boolean('variant_default');
            if ($default) {
                $product->variants()->update(['is_default' => false]);
            }
            $option->fill([
                'name' => $data['variant_name'],
                'sku' => $data['variant_sku'],
                'selling_price' => $data['variant_price'] ?? null,
                'is_active' => $active,
                'is_default' => $default,
            ]);
            $options = $option->options ?? [];
            foreach (['design', 'size', 'color', 'color_hex', 'material'] as $key) {
                if (array_key_exists('variant_'.$key, $data)) {
                    $options[$key] = $data['variant_'.$key];
                }
            }
            if (blank($options['color'] ?? null)) {
                unset($options['color_hex']);
            }
            $option->options = array_filter($options, fn ($value) => $value !== null);
            $product->variants()->save($option);
            if (isset($data['variant_stock']) || isset($data['variant_reorder'])) {
                $inventory = Inventory::query()->where('product_variant_id', $option->id)->lockForUpdate()->first();
                $inventory ??= new Inventory(['product_variant_id' => $option->id]);
                $original = $data['variant_stock_original'] ?? null;
                $stock = isset($data['variant_stock']) ? (int) $data['variant_stock'] : null;
                if ($stock !== null && ($original === null || $stock !== (int) $original)) {
                    if ($original !== null && $inventory->available_quantity !== (int) $original) {
                        throw ValidationException::withMessages(['variant_stock' => 'Stock changed since you opened this product. Reload and check the quantity before trying again.']);
                    }
                    $inventory->available_quantity = $stock;
                }
                $inventory->available_quantity ??= 0;
                $inventory->reorder_level = $data['variant_reorder'] ?? $inventory->reorder_level ?? 0;
                $inventory->save();
            }
        });

        return to_route('cms.edit', ['products', $product->id])->with('notice', 'Product variant saved.');
    }

    private function validateProductSubcategory(int $categoryId, int $subcategoryId): void
    {
        $subcategory = Category::query()->lockForUpdate()->find($subcategoryId);
        $root = $subcategory;
        while ($root?->parent_id !== null) {
            $root = Category::query()->lockForUpdate()->find($root->parent_id);
        }

        if ($root?->id !== $categoryId || $subcategoryId === $categoryId) {
            throw ValidationException::withMessages(['subcategory_id' => 'Select a subcategory within the chosen category.']);
        }
    }

    private function availableProductSlug(string $name): string
    {
        $base = rtrim(Str::limit(Str::slug($name), 138, ''), '-') ?: 'product';
        $slug = $base;
        for ($suffix = 2; Product::withTrashed()->where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }

    private function addProductOptions(Product $product, array $rows, ?int $initialStock): void
    {
        if ($initialStock !== null) {
            if ($product->requiresOptions() || $rows || $product->variants()->exists()) {
                throw ValidationException::withMessages(['initial_stock' => 'Use the variant stock controls for this product.']);
            }
            $rows = [['name' => 'Standard', 'stock' => $initialStock]];
        } elseif ($rows && $product->option_style === 'simple') {
            throw ValidationException::withMessages(['new_variants' => 'Choose a product option style before adding variants.']);
        }

        $fields = Product::OPTION_STYLES[$product->option_style][1] ?? [];
        foreach ($rows as $index => $row) {
            $options = array_filter(array_intersect_key($row, array_flip(['design', 'color', 'color_hex', 'size', 'material'])), fn ($value) => filled($value));
            foreach ($fields as $field) {
                if (! isset($options[$field])) {
                    throw ValidationException::withMessages(["new_variants.$index.$field" => 'Complete this field for the selected option style.']);
                }
            }
            if (! isset($options['color'])) {
                unset($options['color_hex']);
            }
            $name = $row['name'] ?? implode(' / ', array_map(fn ($field) => $options[$field], $fields));
            if ($name === '') {
                throw ValidationException::withMessages(["new_variants.$index.name" => 'Enter a name for this option.']);
            }
            $variant = $product->variants()->create([
                'name' => $name,
                'sku' => $row['sku'] ?? 'OPT-'.Str::uuid(),
                'options' => $options,
                'selling_price' => $row['price'] ?? null,
                'is_active' => true,
            ]);
            if (isset($row['stock'])) {
                $variant->inventory()->create(['available_quantity' => $row['stock']]);
            }
        }
    }

    private function model(string $section): Model
    {
        return new (self::SECTIONS[$section]);
    }

    private function item(string $section, ?int $id): Model
    {
        $model = $this->model($section);

        return $id === null ? $model : $model->newQuery()->findOrFail($id);
    }

    private function rules(string $section, Model $item): array
    {
        $status = ['required', Rule::in(['draft', 'active'])];
        $name = ['required', 'string', 'max:255'];
        $slug = ['required', 'alpha_dash:ascii', 'lowercase', 'max:150', Rule::unique($item->getTable(), 'slug')->ignore($item)];
        $copy = ['nullable', 'string', 'max:30000'];
        $order = ['required', 'integer', 'min:0', 'max:65535'];
        $image = ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000'];

        return match ($section) {
            'products' => [
                'name' => $name, 'slug' => ['nullable', ...array_slice($slug, 1)], 'status' => ['required', Rule::in(['draft', 'active', 'archived'])],
                'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
                'subcategory_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
                'sku' => ['nullable', 'string', 'max:255', Rule::unique('products', 'sku')->ignore($item)],
                'description' => $copy,
                'short_description' => ['nullable', 'string', 'max:500'],
                'details' => ['sometimes', 'array:'.implode(',', array_keys(Product::DETAIL_FIELDS))],
                'details.*' => ['nullable', 'string', 'max:3000'],
                'meta_title' => ['nullable', 'string', 'max:150'],
                'meta_description' => ['nullable', 'string', 'max:255'],
                'option_style' => ['sometimes', 'required', Rule::in(array_keys(Product::OPTION_STYLES))],
                'initial_stock' => ['nullable', 'integer', 'between:0,1000000'],
                'new_variants' => ['sometimes', 'array', 'max:24'],
                'new_variants.*' => ['array:name,sku,design,color,color_hex,size,material,price,stock'],
                'new_variants.*.name' => ['nullable', 'string', 'max:255'],
                'new_variants.*.sku' => ['nullable', 'string', 'max:255', 'distinct:ignore_case', Rule::unique('product_variants', 'sku')],
                'new_variants.*.design' => ['nullable', 'string', 'max:80'],
                'new_variants.*.color' => ['nullable', 'string', 'max:80'],
                'new_variants.*.color_hex' => ['nullable', 'regex:/^#[0-9a-f]{6}$/iD'],
                'new_variants.*.size' => ['nullable', 'string', 'max:80'],
                'new_variants.*.material' => ['nullable', 'string', 'max:80'],
                'new_variants.*.price' => ['nullable', 'numeric', 'decimal:0,2', 'between:0.01,19.99'],
                'new_variants.*.stock' => ['nullable', 'integer', 'between:0,1000000'],
                'selling_price' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,19.99'],
                'compare_at_price' => ['nullable', 'numeric', 'decimal:0,2', 'gt:selling_price', 'max:99999999.99'],
                'tags' => ['nullable', 'string', 'max:500'],
                'is_featured' => ['sometimes', 'boolean'],
                'is_new_arrival' => ['sometimes', 'boolean'],
                'is_bestseller' => ['sometimes', 'boolean'],
                'images' => ['sometimes', 'bail', 'array', 'max:8', function (string $attribute, array $files, \Closure $fail): void {
                    $total = collect($files)->sum(fn ($file): int => $file instanceof UploadedFile ? (int) $file->getSize() : 0);
                    if ($total > 7 * 1024 * 1024) {
                        $fail('Upload up to 7 MB of photos per save.');
                    }
                }],
                'images.*' => $image,
            ],
            'categories' => [
                'name' => $name, 'slug' => $slug, 'status' => ['required', Rule::in(array_keys(Category::STATUSES))],
                'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
                'description' => $copy, 'sort_order' => $order,
                'storefront_visible' => ['sometimes', 'boolean'],
                'notify_enabled' => ['sometimes', 'boolean'],
                'coming_soon_heading' => ['nullable', 'string', 'max:150'],
                'coming_soon_description' => ['nullable', 'string', 'max:6000'],
                'expected_launch_date' => ['nullable', 'date_format:Y-m-d'],
                'coming_soon_banner' => ['nullable', ...$image],
                'coming_soon_banner_library' => ['nullable', 'string', 'regex:'.CmsMediaController::PATH_PATTERN],
                'remove_coming_soon_banner' => ['sometimes', 'boolean'],
                'category_banner' => ['nullable', ...$image],
                'remove_category_banner' => ['sometimes', 'boolean'],
                'image' => ['nullable', ...$image],
                'library_image' => ['nullable', 'string', 'regex:'.CmsMediaController::PATH_PATTERN],
            ],
            'banners' => [
                'title' => $name, 'status' => $status, 'sort_order' => $order,
                'description' => ['nullable', 'string', 'max:4000'],
                'button_label' => ['nullable', 'string', 'max:100'],
                'mobile_image' => ['nullable', ...$image],
                'remove_mobile_image' => ['sometimes', 'boolean'],
                'placement' => ['required', Rule::in(array_keys(self::BANNER_PLACEMENTS))],
                'target_url' => ['nullable', 'string', 'max:255', 'regex:~^/(?![/\\\\])[^\\\\\s]*$~'],
                'starts_at' => ['nullable', 'date'],
                'ends_at' => ['nullable', 'date', 'after:starts_at'],
                'image' => [$item->image_path ? 'nullable' : 'required_without:library_image', ...$image],
                'library_image' => ['nullable', 'string', 'regex:'.CmsMediaController::PATH_PATTERN],
            ],
            'pages' => [
                'title' => $name, 'slug' => $slug, 'content' => $copy,
                'status' => ['required', Rule::in(['draft', 'published'])],
                'layout' => ['nullable', Rule::in(['standard', 'wide'])],
                'edit_blocks' => ['sometimes', 'boolean'],
                'blocks' => ['exclude_unless:edit_blocks,1', 'sometimes', 'array', 'max:18'],
                'blocks.*' => ['array:id,title,body,image,alt,remove_image,button_label,button_url'],
                'blocks.*.id' => ['required', 'distinct', 'regex:/^[a-z0-9-]{1,50}$/D'],
                'blocks.*.title' => ['nullable', 'string', 'max:150'],
                'blocks.*.body' => ['nullable', 'string', 'max:8000'],
                'blocks.*.image' => ['nullable', ...$image],
                'blocks.*.alt' => ['nullable', 'string', 'max:250'],
                'blocks.*.remove_image' => ['sometimes', 'boolean'],
                'blocks.*.button_label' => ['nullable', 'string', 'max:100', 'required_with:blocks.*.button_url'],
                'blocks.*.button_url' => ['nullable', 'string', 'max:255', 'regex:~^/(?![/\\\\])[^\\\\\s]*$~D'],
                'meta_title' => ['nullable', 'string', 'max:150'],
                'meta_description' => ['nullable', 'string', 'max:255'],
            ],
        };
    }

    private function validateParent(Category $item, ?int $parentId): void
    {
        if ($parentId === null) {
            return;
        }

        $parents = Category::query()->orderBy('id')->lockForUpdate()->pluck('parent_id', 'id');
        $visited = [];
        while ($parentId !== null) {
            if ($parentId === $item->id || isset($visited[$parentId])) {
                throw ValidationException::withMessages(['parent_id' => 'Choose a parent outside this category tree.']);
            }
            $visited[$parentId] = true;
            $parentId = $parents->get($parentId);
        }
    }

    private function storeImage(UploadedFile $image): string
    {
        $path = $image->store('cms', 'public');
        if ($path === false) {
            throw new RuntimeException('The image could not be saved.');
        }

        return $path;
    }

    public static function imageUrl(?string $path): string
    {
        if (! $path) {
            return '';
        }

        if ($path === 'storefront/storefront-favicon.ico') {
            return '/storefront-favicon.ico';
        }

        if (preg_match('~^storefront/([a-z0-9-]+\.webp)$~', $path, $match)) {
            return '/'.$match[1];
        }

        if (preg_match('~^cms/([A-Za-z0-9]{40}\.(?:jpe?g|png|webp|ico))$~i', $path, $match)) {
            return route('cms.media', ['file' => $match[1]], false);
        }

        return str_starts_with($path, 'https://') ? $path : Storage::disk('public')->url($path);
    }
}
