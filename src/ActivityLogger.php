<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline;

use AsimCreative\ActivityTimeline\Models\Activity;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Entry point for writing and reading activity entries.
 */
final class ActivityLogger
{
    private int $pausedDepth = 0;

    public function __construct(
        private readonly Container $container,
        private readonly Config $config,
    ) {}

    /**
     * Start a manual entry: activity('billing')->on($invoice)->log('Sent').
     */
    public function newEntry(?string $logName = null): PendingActivity
    {
        return new PendingActivity($this, $logName ?? $this->defaultLog());
    }

    /**
     * Whether entries are being recorded right now.
     */
    public function enabled(): bool
    {
        return $this->pausedDepth === 0 && (bool) $this->config->get('activity-timeline.enabled', true);
    }

    public function enable(): void
    {
        $this->config->set('activity-timeline.enabled', true);
    }

    public function disable(): void
    {
        $this->config->set('activity-timeline.enabled', false);
    }

    /**
     * Run a callback without recording anything.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function withoutLogging(callable $callback): mixed
    {
        $this->pausedDepth++;

        try {
            return $callback();
        } finally {
            $this->pausedDepth--;
        }
    }

    /**
     * Start a timeline query.
     */
    public function timeline(): Timeline
    {
        return Timeline::query();
    }

    /**
     * @return class-string<Activity>
     */
    public function modelClass(): string
    {
        $class = $this->config->get('activity-timeline.model', Activity::class);

        if (! is_string($class) || ! is_a($class, Activity::class, true)) {
            throw new InvalidArgumentException('The activity-timeline.model option must be a class that extends '.Activity::class.'.');
        }

        return $class;
    }

    /**
     * @return Builder<Activity>
     */
    public function query(): Builder
    {
        return $this->modelClass()::query();
    }

    public function defaultLog(): string
    {
        return (string) $this->config->get('activity-timeline.default_log', 'default');
    }

    /**
     * The signed-in user of the configured guard, if any.
     */
    public function resolveCauser(): ?Model
    {
        if (! $this->container->bound('auth')) {
            return null;
        }

        /** @var AuthFactory $auth */
        $auth = $this->container->make('auth');
        $user = $auth->guard($this->config->get('activity-timeline.causer_guard'))->user();

        return $user instanceof Model ? $user : null;
    }

    /**
     * Attributes that are never stored for any model.
     *
     * @return array<int, string>
     */
    public function globallyIgnored(): array
    {
        return array_values((array) $this->config->get('activity-timeline.ignore', []));
    }

    public function ignoresHiddenAttributes(): bool
    {
        return (bool) $this->config->get('activity-timeline.ignore_hidden', true);
    }

    /**
     * @return array<int, string>
     */
    public function defaultEvents(): array
    {
        return array_values((array) $this->config->get('activity-timeline.events', ['created', 'updated', 'deleted', 'restored']));
    }

    /**
     * Write an entry straight to the table.
     *
     * @param  array<string, mixed>  $properties
     */
    public function write(
        string $event,
        ?string $logName = null,
        ?string $description = null,
        ?Model $subject = null,
        ?Model $causer = null,
        array $properties = [],
    ): ?Activity {
        if (! $this->enabled()) {
            return null;
        }

        $class = $this->modelClass();

        /** @var Activity $activity */
        $activity = new $class;
        $activity->forceFill([
            'log_name' => $logName ?? $this->defaultLog(),
            'event' => $event,
            'description' => $description,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'causer_type' => $causer?->getMorphClass(),
            'causer_id' => $causer?->getKey(),
            'properties' => $properties === [] ? null : $properties,
        ]);
        $activity->save();

        if ($subject !== null) {
            $activity->setRelation('subject', $subject);
        }

        if ($causer !== null) {
            $activity->setRelation('causer', $causer);
        }

        return $activity;
    }
}
