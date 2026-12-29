<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline;

use AsimCreative\ActivityTimeline\Models\Activity;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as BaseCollection;

/**
 * Readable query API over the activity table.
 *
 *     Timeline::for($post)->events('updated')->since(now()->subWeek())->get();
 *     Timeline::by($user)->inLog('billing')->paginate(20);
 *     Timeline::query()->latest(50)->groupByDate();
 */
final class Timeline
{
    private bool $newestFirst = true;

    /**
     * @param  Builder<Activity>  $query
     */
    private function __construct(private Builder $query) {}

    public static function query(): self
    {
        return new self(app(ActivityLogger::class)->query()->with(['subject', 'causer']));
    }

    /**
     * Entries about one model.
     */
    public static function for(Model $subject): self
    {
        return self::query()->forSubject($subject);
    }

    /**
     * Entries caused by one model, usually a user.
     */
    public static function by(Model $causer): self
    {
        return self::query()->causedBy($causer);
    }

    public function forSubject(Model $subject): self
    {
        $this->query->forSubject($subject);

        return $this;
    }

    /**
     * Entries about any model of a class (or morph alias).
     *
     * @param  class-string<Model>|string  $type
     */
    public function forSubjectType(string $type): self
    {
        $this->query->forSubjectType($type);

        return $this;
    }

    /**
     * Entries caused by a model, or system entries (no causer) when null.
     */
    public function causedBy(?Model $causer): self
    {
        $this->query->causedBy($causer);

        return $this;
    }

    public function events(string ...$events): self
    {
        $this->query->forEvent($events);

        return $this;
    }

    public function inLog(string ...$logs): self
    {
        $this->query->inLog($logs);

        return $this;
    }

    public function since(DateTimeInterface|string $from): self
    {
        $this->query->between($from);

        return $this;
    }

    public function until(DateTimeInterface|string $until): self
    {
        $this->query->between(null, $until);

        return $this;
    }

    public function between(DateTimeInterface|string $from, DateTimeInterface|string $until): self
    {
        $this->query->between($from, $until);

        return $this;
    }

    public function oldestFirst(): self
    {
        $this->newestFirst = false;

        return $this;
    }

    public function newestFirst(): self
    {
        $this->newestFirst = true;

        return $this;
    }

    /**
     * Limit to the newest (or oldest, after oldestFirst()) entries.
     */
    public function latest(int $limit): self
    {
        $this->query->limit($limit);

        return $this;
    }

    /**
     * Apply anything else to the underlying Eloquent query.
     *
     * @param  callable(Builder<Activity>): mixed  $callback
     */
    public function tap(callable $callback): self
    {
        $callback($this->query);

        return $this;
    }

    /**
     * @return Collection<int, Activity>
     */
    public function get(): Collection
    {
        return $this->toQuery()->get();
    }

    public function first(): ?Activity
    {
        return $this->toQuery()->first();
    }

    public function count(): int
    {
        $total = (clone $this->query)->count();
        $limit = $this->query->getQuery()->limit;

        // A SQL COUNT ignores LIMIT, so apply latest() by hand to match get().
        return $limit === null ? $total : min($total, max(0, $limit));
    }

    public function paginate(int $perPage = 20, string $pageName = 'page', ?int $page = null): LengthAwarePaginator
    {
        return $this->toQuery()->paginate($perPage, ['*'], $pageName, $page);
    }

    /**
     * Entries grouped by day (or any date format), in timeline order.
     *
     * @return BaseCollection<string, Collection<int, Activity>>
     */
    public function groupByDate(string $format = 'Y-m-d'): BaseCollection
    {
        return self::group($this->get(), $format);
    }

    /**
     * Group already loaded entries by date.
     *
     * @param  iterable<int, Activity>  $activities
     * @return BaseCollection<string, Collection<int, Activity>>
     */
    public static function group(iterable $activities, string $format = 'Y-m-d'): BaseCollection
    {
        $groups = [];

        foreach ($activities as $activity) {
            $key = $activity->created_at?->format($format) ?? '';
            $groups[$key] ??= new Collection;
            $groups[$key]->push($activity);
        }

        return new BaseCollection($groups);
    }

    /**
     * The ordered Eloquent query.
     *
     * @return Builder<Activity>
     */
    public function toQuery(): Builder
    {
        $direction = $this->newestFirst ? 'desc' : 'asc';

        return (clone $this->query)
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction);
    }
}
