<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\Tests\Feature;

use AsimCreative\ActivityTimeline\Models\Activity;
use AsimCreative\ActivityTimeline\Tests\TestCase;
use Illuminate\Support\Carbon;

final class PruneCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-16 12:00:00');

        foreach ([400, 200, 40, 5] as $daysAgo) {
            Carbon::setTestNow(Carbon::parse('2026-12-16 12:00:00')->subDays($daysAgo));
            activity($daysAgo === 200 ? 'billing' : 'default')->log("{$daysAgo} days ago");
        }

        Carbon::setTestNow('2026-12-16 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_uses_the_configured_retention(): void
    {
        $this->artisan('activity:prune')
            ->expectsOutputToContain('Deleted 1 entries older than 2025-12-16')
            ->assertSuccessful();

        $this->assertSame(3, Activity::query()->count());
    }

    public function test_days_option_overrides_config(): void
    {
        $this->artisan('activity:prune', ['--days' => 30])->assertSuccessful();

        $this->assertSame(['5 days ago'], Activity::query()->pluck('description')->all());
    }

    public function test_it_can_limit_pruning_to_logs(): void
    {
        $this->artisan('activity:prune', ['--days' => 30, '--log' => ['billing']])->assertSuccessful();

        $this->assertSame(3, Activity::query()->count());
        $this->assertSame(0, Activity::query()->where('log_name', 'billing')->count());
    }

    public function test_pretend_deletes_nothing(): void
    {
        $this->artisan('activity:prune', ['--days' => 30, '--pretend' => true])
            ->expectsOutputToContain('3 entries older than 2026-11-16 would be deleted')
            ->assertSuccessful();

        $this->assertSame(4, Activity::query()->count());
    }

    public function test_it_deletes_in_chunks(): void
    {
        $this->artisan('activity:prune', ['--days' => 1, '--chunk' => 1])
            ->expectsOutputToContain('Deleted 4 entries')
            ->assertSuccessful();

        $this->assertSame(0, Activity::query()->count());
    }

    public function test_invalid_days_are_rejected(): void
    {
        $this->artisan('activity:prune', ['--days' => 'abc'])->assertFailed();
        $this->artisan('activity:prune', ['--days' => 0])->assertFailed();

        $this->assertSame(4, Activity::query()->count());
    }
}
