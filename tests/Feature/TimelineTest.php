<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\Tests\Feature;

use AsimCreative\ActivityTimeline\Facades\ActivityTimeline;
use AsimCreative\ActivityTimeline\Models\Activity;
use AsimCreative\ActivityTimeline\Tests\Fixtures\Comment;
use AsimCreative\ActivityTimeline\Tests\Fixtures\Post;
use AsimCreative\ActivityTimeline\Tests\Fixtures\User;
use AsimCreative\ActivityTimeline\Tests\TestCase;
use AsimCreative\ActivityTimeline\Timeline;
use Illuminate\Support\Carbon;

final class TimelineTest extends TestCase
{
    private User $asim;

    private User $sara;

    protected function setUp(): void
    {
        parent::setUp();

        $this->asim = User::create(['name' => 'Asim', 'email' => 'asim@example.com']);
        $this->sara = User::create(['name' => 'Sara', 'email' => 'sara@example.com']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_for_subject_returns_newest_first(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $post = Post::create(['title' => 'A']);
        Carbon::setTestNow('2026-12-02 09:00:00');
        $post->update(['title' => 'B']);
        Post::create(['title' => 'Other']);

        $events = Timeline::for($post)->get()->pluck('event')->all();

        $this->assertSame(['updated', 'created'], $events);
        $this->assertSame(['created', 'updated'], Timeline::for($post)->oldestFirst()->get()->pluck('event')->all());
        $this->assertSame(2, $post->timeline()->count());
    }

    public function test_an_end_date_without_a_time_includes_that_whole_day(): void
    {
        foreach (['2026-11-30 23:59:59', '2026-12-01 00:00:00', '2026-12-31 18:30:00', '2027-01-01 00:00:00'] as $time) {
            Carbon::setTestNow($time);
            activity()->event('note')->log($time);
        }

        $descriptions = static fn (Timeline $timeline): array => $timeline->oldestFirst()->get()->pluck('description')->all();

        $this->assertSame(['2026-12-01 00:00:00', '2026-12-31 18:30:00'], $descriptions(Timeline::query()->between('2026-12-01', '2026-12-31')));
        $this->assertSame(['2026-11-30 23:59:59'], $descriptions(Timeline::query()->until('2026-11-30')));

        // With a time, or a date object, the end is that exact moment.
        $this->assertCount(2, $descriptions(Timeline::query()->until('2026-12-31 18:29:59')));
        $this->assertCount(2, $descriptions(Timeline::query()->until(Carbon::parse('2026-12-31'))));
    }

    public function test_filters_by_causer_event_and_log(): void
    {
        $this->actingAs($this->asim);
        $post = Post::create(['title' => 'A']);
        $post->update(['title' => 'B']);

        $this->actingAs($this->sara);
        $post->update(['title' => 'C']);
        Comment::create(['body' => 'Hi']);

        $this->assertSame(2, Timeline::by($this->asim)->count());
        $this->assertSame(2, $this->sara->causedTimeline()->count());
        $this->assertSame(2, Timeline::query()->events('updated')->count());
        $this->assertSame(1, Timeline::by($this->sara)->events('updated')->count());
        $this->assertSame(1, Timeline::query()->inLog('comments')->count());
        $this->assertSame(3, Timeline::query()->inLog('default')->count());
        $this->assertSame(1, Timeline::query()->forSubjectType(Comment::class)->count());
    }

    public function test_caused_by_null_returns_system_entries(): void
    {
        Post::create(['title' => 'By system']);
        $this->actingAs($this->asim);
        Post::create(['title' => 'By Asim']);

        $this->assertSame(1, Timeline::query()->causedBy(null)->count());
    }

    public function test_date_filters_and_grouping(): void
    {
        Carbon::setTestNow('2026-11-30 23:00:00');
        $post = Post::create(['title' => 'A']);
        Carbon::setTestNow('2026-12-01 10:00:00');
        $post->update(['title' => 'B']);
        Carbon::setTestNow('2026-12-01 11:00:00');
        $post->update(['title' => 'C']);
        Carbon::setTestNow('2026-12-03 08:00:00');
        $post->update(['title' => 'D']);

        $this->assertSame(3, Timeline::for($post)->since('2026-12-01 00:00:00')->count());
        $this->assertSame(2, Timeline::for($post)->until('2026-12-01 10:30:00')->count());
        $this->assertSame(2, Timeline::for($post)->between('2026-12-01 00:00:00', '2026-12-02 00:00:00')->count());

        $groups = Timeline::for($post)->groupByDate();

        $this->assertSame(['2026-12-03', '2026-12-01', '2026-11-30'], $groups->keys()->all());
        $this->assertCount(2, $groups['2026-12-01']);

        $this->assertSame(['2026-11', '2026-12'], Timeline::for($post)->oldestFirst()->groupByDate('Y-m')->keys()->all());
    }

    public function test_latest_limit_paginate_first_and_tap(): void
    {
        $post = Post::create(['title' => 'A']);

        foreach (['B', 'C', 'D', 'E'] as $title) {
            $post->update(['title' => $title]);
        }

        $this->assertCount(2, Timeline::for($post)->latest(2)->get());

        $page = Timeline::for($post)->paginate(2, page: 2);
        $this->assertSame(5, $page->total());
        $this->assertCount(2, $page->items());

        $this->assertSame('E', Timeline::for($post)->first()->newValues()['title']);
        $this->assertSame(1, Timeline::for($post)->tap(fn ($query) => $query->where('event', 'created'))->count());
    }

    public function test_count_respects_latest_limit(): void
    {
        $post = Post::create(['title' => 'A']);

        foreach (['B', 'C', 'D'] as $title) {
            $post->update(['title' => $title]);
        }

        $this->assertSame(4, Timeline::for($post)->count());
        $this->assertSame(2, Timeline::for($post)->latest(2)->count());
        $this->assertSame(4, Timeline::for($post)->latest(10)->count());
        $this->assertSame(2, Timeline::for($post)->latest(2)->get()->count());
    }

    public function test_subject_and_causer_are_eager_loaded(): void
    {
        $this->actingAs($this->asim);
        Post::create(['title' => 'A']);
        Post::create(['title' => 'B']);

        $activities = ActivityTimeline::timeline()->get();

        $this->assertTrue($activities->every(fn (Activity $a): bool => $a->relationLoaded('subject') && $a->relationLoaded('causer')));
    }
}
