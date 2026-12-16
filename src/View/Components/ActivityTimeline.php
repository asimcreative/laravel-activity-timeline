<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\View\Components;

use AsimCreative\ActivityTimeline\Models\Activity;
use AsimCreative\ActivityTimeline\Timeline;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use JsonException;

/**
 * <x-activity-timeline :subject="$post" />
 * <x-activity-timeline :causer="auth()->user()" :limit="50" log="billing" />
 * <x-activity-timeline :activities="$activities" :changes="false" />
 */
final class ActivityTimeline extends Component
{
    /** @var Collection<string, Collection<int, Activity>> */
    public Collection $groups;

    /**
     * @param  iterable<int, Activity>|null  $activities  Already loaded entries; skips the query
     * @param  string|array<int, string>|null  $events
     */
    public function __construct(
        public ?Model $subject = null,
        public ?Model $causer = null,
        public ?iterable $activities = null,
        public int $limit = 20,
        public ?string $log = null,
        public string|array|null $events = null,
        public bool $changes = true,
        public bool $styled = true,
        public string $dateFormat = 'j M Y',
        public string $timeFormat = 'H:i',
        public string $empty = 'No activity yet.',
    ) {
        $this->groups = Timeline::group($activities ?? $this->query()->get());
    }

    public function render(): View
    {
        return view('activity-timeline::components.activity-timeline');
    }

    public function formatDate(string $date): string
    {
        return $date === '' ? '' : Carbon::parse($date)->format($this->dateFormat);
    }

    /**
     * Display form of a logged value.
     */
    public function formatValue(mixed $value): string
    {
        return match (true) {
            $value === null => '(empty)',
            $value === true => 'true',
            $value === false => 'false',
            is_array($value) => $this->json($value),
            default => (string) $value,
        };
    }

    private function query(): Timeline
    {
        $timeline = Timeline::query();

        if ($this->subject !== null) {
            $timeline->forSubject($this->subject);
        }

        if ($this->causer !== null) {
            $timeline->causedBy($this->causer);
        }

        if ($this->log !== null && $this->log !== '') {
            $timeline->inLog($this->log);
        }

        if ($this->events !== null && $this->events !== []) {
            $timeline->events(...(array) $this->events);
        }

        return $timeline->latest(max(1, $this->limit));
    }

    /**
     * @param  array<mixed>  $value
     */
    private function json(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException) {
            return '[array]';
        }
    }
}
