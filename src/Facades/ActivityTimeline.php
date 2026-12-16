<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\Facades;

use AsimCreative\ActivityTimeline\ActivityLogger;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \AsimCreative\ActivityTimeline\PendingActivity newEntry(?string $logName = null)
 * @method static bool enabled()
 * @method static void enable()
 * @method static void disable()
 * @method static mixed withoutLogging(callable $callback)
 * @method static \AsimCreative\ActivityTimeline\Timeline timeline()
 * @method static \Illuminate\Database\Eloquent\Builder query()
 * @method static \Illuminate\Database\Eloquent\Model|null resolveCauser()
 *
 * @see ActivityLogger
 */
final class ActivityTimeline extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ActivityLogger::class;
    }
}
