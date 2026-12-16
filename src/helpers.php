<?php

declare(strict_types=1);

use AsimCreative\ActivityTimeline\ActivityLogger;
use AsimCreative\ActivityTimeline\PendingActivity;

if (! function_exists('activity')) {
    /**
     * Start a manual activity entry, optionally in a named log.
     */
    function activity(?string $logName = null): PendingActivity
    {
        return app(ActivityLogger::class)->newEntry($logName);
    }
}
