<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline;

use AsimCreative\ActivityTimeline\Console\PruneActivityCommand;
use AsimCreative\ActivityTimeline\View\Components\ActivityTimeline as ActivityTimelineComponent;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;

final class ActivityTimelineServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/activity-timeline.php', 'activity-timeline');

        $this->app->singleton(ActivityLogger::class, static fn (Application $app): ActivityLogger => new ActivityLogger(
            $app,
            $app->make('config'),
        ));

        $this->app->alias(ActivityLogger::class, 'activity-timeline');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'activity-timeline');

        $this->callAfterResolving('blade.compiler', static function (BladeCompiler $blade): void {
            $blade->component('activity-timeline', ActivityTimelineComponent::class);
        });

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/activity-timeline.php' => $this->app->configPath('activity-timeline.php'),
        ], 'activity-timeline-config');

        $this->publishesMigrations([
            __DIR__.'/../database/migrations/create_activity_timeline_table.php' => $this->app->databasePath('migrations/create_activity_timeline_table.php'),
        ], 'activity-timeline-migrations');

        $this->publishes([
            __DIR__.'/../resources/views' => $this->app->resourcePath('views/vendor/activity-timeline'),
        ], 'activity-timeline-views');

        $this->commands([
            PruneActivityCommand::class,
        ]);
    }
}
