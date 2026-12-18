<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    |
    | Turn recording off everywhere, for example while seeding. You can also
    | pause it in code with ActivityTimeline::withoutLogging(fn () => ...).
    |
    */

    'enabled' => (bool) env('ACTIVITY_TIMELINE_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    */

    'connection' => env('ACTIVITY_TIMELINE_CONNECTION'),

    'table' => env('ACTIVITY_TIMELINE_TABLE', 'activity_timeline'),

    // Swap in your own model (it must extend the package model).
    'model' => AsimCreative\ActivityTimeline\Models\Activity::class,

    // Log name used when a model or a manual entry does not set one.
    'default_log' => 'default',

    /*
    |--------------------------------------------------------------------------
    | Model events
    |--------------------------------------------------------------------------
    |
    | Events the LogsActivity trait records unless a model overrides them with
    | a $activityEvents property. "restored" only fires on SoftDeletes models.
    |
    */

    'events' => ['created', 'updated', 'deleted', 'restored'],

    /*
    |--------------------------------------------------------------------------
    | Ignored attributes
    |--------------------------------------------------------------------------
    |
    | Attributes that are never written to the log for any model. An update
    | that only touches ignored attributes is not recorded at all. Models can
    | add their own list with a $activityIgnore property.
    |
    */

    'ignore' => [
        'created_at',
        'updated_at',
        'deleted_at',
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ],

    // Also skip attributes a model hides from toArray(): those in $hidden,
    // and, when the model uses $visible, every attribute not listed there.
    'ignore_hidden' => true,

    /*
    |--------------------------------------------------------------------------
    | Causer
    |--------------------------------------------------------------------------
    |
    | The authenticated user of this guard is stored as the causer of every
    | entry. null uses the default guard.
    |
    */

    'causer_guard' => null,

    /*
    |--------------------------------------------------------------------------
    | Pruning
    |--------------------------------------------------------------------------
    |
    | php artisan activity:prune deletes entries older than this many days.
    |
    */

    'prune_after_days' => (int) env('ACTIVITY_TIMELINE_PRUNE_DAYS', 365),

];
