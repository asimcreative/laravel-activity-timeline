<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\Concerns;

use AsimCreative\ActivityTimeline\ActivityLogger;
use AsimCreative\ActivityTimeline\Models\Activity;
use AsimCreative\ActivityTimeline\Timeline;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use JsonSerializable;
use Stringable;
use UnitEnum;

/**
 * Record created, updated, deleted and restored events of an Eloquent model.
 *
 * Optional properties on the model:
 *
 *     protected array $activityIgnore = ['views'];        // never log these
 *     protected array $activityOnly = ['title', 'status']; // log only these
 *     protected array $activityEvents = ['created', 'updated'];
 *     protected string $activityLog = 'blog';
 *
 * Each one has a matching method (activityIgnoredAttributes(), and so on)
 * that you can override instead.
 *
 * @mixin Model
 */
trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        foreach (['created', 'updated', 'deleted', 'restored'] as $event) {
            static::registerModelEvent($event, static function (Model $model) use ($event): void {
                /** @var Model&LogsActivity $model */
                $model->recordModelActivity($event);
            });
        }
    }

    /**
     * Every entry about this model, newest first.
     *
     * @return MorphMany<Activity, $this>
     */
    public function activities(): MorphMany
    {
        return $this->morphMany(app(ActivityLogger::class)->modelClass(), 'subject')
            ->latest('created_at')
            ->latest('id');
    }

    /**
     * A timeline query scoped to this model.
     */
    public function timeline(): Timeline
    {
        return Timeline::for($this);
    }

    /**
     * Record a custom event for this model, such as "published" or "exported".
     *
     * @param  array<string, mixed>  $properties
     */
    public function logActivity(string $event, ?string $description = null, array $properties = [], ?Model $causer = null): ?Activity
    {
        $logger = app(ActivityLogger::class);

        return $logger->write(
            event: $event,
            logName: $this->activityLogName(),
            description: $description ?? $this->activityDescription($event),
            subject: $this,
            causer: $causer ?? $logger->resolveCauser(),
            properties: $properties,
        );
    }

    /**
     * Called by the model event listeners.
     */
    public function recordModelActivity(string $event): ?Activity
    {
        $logger = app(ActivityLogger::class);

        if (! $logger->enabled() || ! in_array($event, $this->activityEvents(), true)) {
            return null;
        }

        [$attributes, $old] = match ($event) {
            'created' => [$this->activityValues($this->getAttributes()), []],
            'updated' => $this->activityUpdatedValues(),
            'deleted' => [[], $this->activityValues($this->getAttributes())],
            default => [[], []],
        };

        if ($event === 'updated' && $attributes === []) {
            return null;
        }

        $properties = array_filter(['attributes' => $attributes, 'old' => $old], static fn (array $values): bool => $values !== []);

        return $logger->write(
            event: $event,
            logName: $this->activityLogName(),
            description: $this->activityDescription($event),
            subject: $this,
            causer: $logger->resolveCauser(),
            properties: $properties,
        );
    }

    /**
     * Model events that are recorded.
     *
     * @return array<int, string>
     */
    public function activityEvents(): array
    {
        if (property_exists($this, 'activityEvents') && is_array($this->activityEvents)) {
            return $this->activityEvents;
        }

        return app(ActivityLogger::class)->defaultEvents();
    }

    /**
     * Attributes this model never logs, on top of the global ignore list.
     *
     * @return array<int, string>
     */
    public function activityIgnoredAttributes(): array
    {
        return property_exists($this, 'activityIgnore') && is_array($this->activityIgnore) ? $this->activityIgnore : [];
    }

    /**
     * When not null, only these attributes are logged.
     *
     * @return array<int, string>|null
     */
    public function activityOnlyAttributes(): ?array
    {
        return property_exists($this, 'activityOnly') && is_array($this->activityOnly) ? $this->activityOnly : null;
    }

    public function activityLogName(): string
    {
        if (property_exists($this, 'activityLog') && is_string($this->activityLog) && $this->activityLog !== '') {
            return $this->activityLog;
        }

        return app(ActivityLogger::class)->defaultLog();
    }

    /**
     * Description stored with model events. Return null to let the timeline
     * build a sentence such as "Asim updated Post #3".
     */
    public function activityDescription(string $event): ?string
    {
        return null;
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    protected function activityUpdatedValues(): array
    {
        $changed = $this->activityValues($this->getChanges());

        if ($changed === []) {
            return [[], []];
        }

        // getPrevious() only exists in newer Laravel 12 releases. Inside the
        // "updated" event the raw original still holds the old values.
        $previous = method_exists($this, 'getPrevious') ? $this->getPrevious() : $this->getRawOriginal();
        $old = [];

        foreach (array_keys($changed) as $attribute) {
            $old[$attribute] = $this->activityValue($previous[$attribute] ?? null);
        }

        return [$changed, $old];
    }

    /**
     * Drop ignored attributes and make every value safe for JSON.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function activityValues(array $values): array
    {
        $logger = app(ActivityLogger::class);

        $ignored = [...$logger->globallyIgnored(), ...$this->activityIgnoredAttributes()];

        // Models can hide attributes with $hidden, or by listing the safe
        // ones in $visible (everything else is hidden, as in toArray()).
        $visible = [];

        if ($logger->ignoresHiddenAttributes()) {
            $ignored = [...$ignored, ...$this->getHidden()];
            $visible = $this->getVisible();
        }

        $only = $this->activityOnlyAttributes();
        $result = [];

        foreach ($values as $attribute => $value) {
            if (in_array($attribute, $ignored, true)) {
                continue;
            }

            if ($visible !== [] && ! in_array($attribute, $visible, true)) {
                continue;
            }

            if ($only !== null && ! in_array($attribute, $only, true)) {
                continue;
            }

            $result[$attribute] = $this->activityValue($value);
        }

        return $result;
    }

    protected function activityValue(mixed $value): mixed
    {
        return match (true) {
            // Binary columns (a BINARY(16) UUID, a hash) cannot be stored in
            // the JSON properties; without this the model save would fail.
            is_string($value) && ! mb_check_encoding($value, 'UTF-8') => sprintf('(binary, %d bytes)', strlen($value)),
            $value === null, is_scalar($value), is_array($value) => $value,
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof JsonSerializable => $value->jsonSerialize(),
            $value instanceof Stringable => (string) $value,
            default => get_debug_type($value),
        };
    }
}
