<?php
namespace Actinity\ActiniteClient\Commands;

use Illuminate\Support\Facades\Redis;

class ClearCache extends \Illuminate\Console\Command
{
    protected $signature = 'act:clear-cache';
    protected $description = 'Clear AC cache';

    public function handle()
    {
        if (config('actinite.mode', 'database') !== 'api') {
            return self::SUCCESS;
        }

        while($key = Redis::lpop('cms:cachekeys')) {
            cache()->forget($key);
        }

        cache()->forget('cms:cachekeys');
    }
}
