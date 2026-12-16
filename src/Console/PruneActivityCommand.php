<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\Console;

use AsimCreative\ActivityTimeline\ActivityLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;

final class PruneActivityCommand extends Command
{
    protected $signature = 'activity:prune
        {--days= : Delete entries older than this many days (default: activity-timeline.prune_after_days)}
        {--log=* : Only prune these log names}
        {--chunk=1000 : Rows deleted per query}
        {--pretend : Show how many entries would be deleted without deleting them}';

    protected $description = 'Delete old activity timeline entries';

    public function handle(ActivityLogger $logger): int
    {
        $days = $this->option('days') ?? config('activity-timeline.prune_after_days', 365);

        if (! is_numeric($days) || (int) $days < 1) {
            $this->components->error('The number of days must be a positive whole number.');

            return self::INVALID;
        }

        $chunk = max(1, (int) $this->option('chunk'));
        $cutoff = Date::now()->subDays((int) $days);
        $logs = array_filter((array) $this->option('log'));

        $query = $logger->query()->where('created_at', '<', $cutoff);

        if ($logs !== []) {
            $query->inLog($logs);
        }

        if ($this->option('pretend')) {
            $this->components->info(sprintf('%d entries older than %s would be deleted.', $query->count(), $cutoff->toDateString()));

            return self::SUCCESS;
        }

        $deleted = 0;

        do {
            $ids = (clone $query)->orderBy('id')->limit($chunk)->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $deleted += $logger->query()->whereIn('id', $ids)->delete();
        } while ($ids->count() === $chunk);

        $this->components->info(sprintf('Deleted %d entries older than %s.', $deleted, $cutoff->toDateString()));

        return self::SUCCESS;
    }
}
