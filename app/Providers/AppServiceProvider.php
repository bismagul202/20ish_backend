<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $publicUrl = config('app.url');
        $publicScheme = is_string($publicUrl) ? parse_url($publicUrl, PHP_URL_SCHEME) : null;

        if (in_array($publicScheme, ['http', 'https'], true)) {
            URL::useOrigin($publicUrl);
            URL::forceScheme($publicScheme);
        }

        $roles = [
            'manage-cms-content' => 'content-manager',
            'manage-cms-products' => 'product-manager',
            'manage-cms-orders' => 'order-manager',
        ];
        $hasRole = fn (User $user, array $slugs): bool => $user->loadMissing('roles')->roles
            ->contains(fn ($role): bool => in_array($role->slug, $slugs, true));

        Gate::define('manage-cms-staff', fn (User $user): bool => $hasRole($user, ['admin']));
        Gate::define('manage-cms', fn (User $user): bool => $hasRole($user, ['admin', ...array_values($roles)]));
        foreach ($roles as $ability => $slug) {
            Gate::define($ability, fn (User $user): bool => $hasRole($user, ['admin', $slug]));
        }
        Gate::define('manage-cms-section', fn (User $user, string $section): bool => match ($section) {
            'products', 'categories' => $user->can('manage-cms-products'),
            'pages', 'banners' => $user->can('manage-cms-content'),
            default => false,
        });
    }
}
