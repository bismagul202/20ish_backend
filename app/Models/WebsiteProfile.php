<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebsiteProfile extends Model
{
    public static function assertStorefrontAvailable(): void
    {
        $settings = self::query()->find(1)?->published;
        abort_if($settings['maintenance'] ?? false, 503, $settings['maintenance_message'] ?? 'The storefront is temporarily unavailable.', [
            'Retry-After' => '300',
            'Cache-Control' => 'no-store',
        ]);
    }

    protected function casts(): array
    {
        return ['draft' => 'array', 'published' => 'array'];
    }
}
