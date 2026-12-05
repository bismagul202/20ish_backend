<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'parent_id',
    'name',
    'slug',
    'description',
    'meta_title',
    'meta_description',
    'image_path',
    'banner_path',
    'status',
    'sort_order',
    'storefront_visible',
    'coming_soon_heading',
    'coming_soon_description',
    'coming_soon_banner_path',
    'expected_launch_date',
    'notify_enabled',
])]
class Category extends Model
{
    use SoftDeletes;

    public const STATUSES = ['active' => 'Active', 'coming_soon' => 'Coming Soon', 'draft' => 'Draft', 'hidden' => 'Hidden'];

    public static function visibleCategories(bool $lock = false): Collection
    {
        $query = static::query()->where('status', 'active')->where('storefront_visible', true)->orderBy('sort_order')->orderBy('name');
        $activeCategories = ($lock ? $query->sharedLock() : $query)->get();
        $children = $activeCategories->groupBy('parent_id');
        $visibleCategories = $children->get('', new Collection)->values();
        for ($index = 0; $index < $visibleCategories->count(); $index++) {
            foreach ($children->get($visibleCategories[$index]->id, []) as $child) {
                $visibleCategories->push($child);
            }
        }

        return $visibleCategories;
    }

    public static function upcomingCategories(Collection $active): Collection
    {
        return static::query()->where('status', 'coming_soon')->where('storefront_visible', true)
            ->where(fn ($query) => $query->whereNull('parent_id')->orWhereIn('parent_id', $active->modelKeys()))
            ->orderBy('sort_order')->orderBy('name')->get();
    }

    public function hasLaunchEditorial(): bool
    {
        return max(mb_strlen(trim($this->coming_soon_description ?? '')), mb_strlen(trim($this->description ?? ''))) >= 80;
    }

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'storefront_visible' => 'boolean', 'notify_enabled' => 'boolean', 'expected_launch_date' => 'date'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function launchSubscriptions(): HasMany
    {
        return $this->hasMany(CategoryLaunchSubscription::class);
    }
}
