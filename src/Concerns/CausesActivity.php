<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\Concerns;

use AsimCreative\ActivityTimeline\ActivityLogger;
use AsimCreative\ActivityTimeline\Models\Activity;
use AsimCreative\ActivityTimeline\Timeline;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Add to your User model to read what a user did.
 *
 * @mixin Model
 */
trait CausesActivity
{
    /**
     * Entries caused by this model, newest first.
     *
     * @return MorphMany<Activity, $this>
     */
    public function causedActivities(): MorphMany
    {
        return $this->morphMany(app(ActivityLogger::class)->modelClass(), 'causer')
            ->latest('created_at')
            ->latest('id');
    }

    /**
     * A timeline query of everything this model caused.
     */
    public function causedTimeline(): Timeline
    {
        return Timeline::by($this);
    }
}
