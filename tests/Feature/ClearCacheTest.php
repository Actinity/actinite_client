<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClearCacheTest extends TestCase
{
    #[DataProvider('nonApiModes')]
    public function test_clear_cache_skips_redis_and_cache_invalidation_outside_api_mode(?string $mode): void
    {
        if ($mode === null) {
            config()->offsetUnset('actinite.mode');
        } else {
            config(['actinite.mode' => $mode]);
        }

        cache()->put('cms:cachekeys', ['cms:response']);
        cache()->put('cms:response', 'cached content');

        $this->artisan('act:clear-cache')->assertSuccessful();

        $this->assertSame(['cms:response'], cache()->get('cms:cachekeys'));
        $this->assertSame('cached content', cache()->get('cms:response'));
    }

    public static function nonApiModes(): array
    {
        return [
            'database' => ['database'],
            'missing mode defaults to database' => [null],
            'other non-API mode' => ['other'],
        ];
    }
}
