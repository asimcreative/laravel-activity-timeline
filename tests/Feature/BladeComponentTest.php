<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\Tests\Feature;

use AsimCreative\ActivityTimeline\Tests\Fixtures\Comment;
use AsimCreative\ActivityTimeline\Tests\Fixtures\Post;
use AsimCreative\ActivityTimeline\Tests\Fixtures\User;
use AsimCreative\ActivityTimeline\Tests\TestCase;
use AsimCreative\ActivityTimeline\Timeline;
use Illuminate\Support\Carbon;

final class BladeComponentTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_renders_a_subject_timeline_grouped_by_day_with_changes(): void
    {
        $this->actingAs(User::create(['name' => 'Asim', 'email' => 'asim@example.com']));

        Carbon::setTestNow('2026-12-01 09:15:00');
        $post = Post::create(['title' => 'Draft <b>one</b>', 'status' => 'draft']);
        Carbon::setTestNow('2026-12-02 14:30:00');
        $post->update(['status' => 'published']);

        $html = (string) $this->blade('<x-activity-timeline :subject="$post" class="mt-4" />', ['post' => $post]);

        $this->assertStringContainsString('class="activity-timeline mt-4"', $html);
        $this->assertStringContainsString('<time datetime="2026-12-02">2 Dec 2026</time>', $html);
        $this->assertStringContainsString('<time datetime="2026-12-01">1 Dec 2026</time>', $html);
        $this->assertStringContainsString('Asim updated post &quot;Draft &lt;b&gt;one&lt;/b&gt;&quot;', $html);
        $this->assertStringNotContainsString('<b>one</b>', $html);
        $this->assertStringContainsString('activity-timeline__item--updated', $html);
        $this->assertStringContainsString('>14:30</time>', $html);
        $this->assertStringContainsString('<th scope="row">Status</th>', $html);
        $this->assertStringContainsString('<td class="activity-timeline__old">draft</td>', $html);
        $this->assertStringContainsString('<td class="activity-timeline__new">published</td>', $html);
        $this->assertStringContainsString('<style>', $html);

        // Newest day first.
        $this->assertLessThan(strpos($html, '2026-12-01"'), strpos($html, '2026-12-02"'));
    }

    public function test_it_shows_the_empty_text(): void
    {
        $html = (string) $this->blade('<x-activity-timeline empty="Nothing here" />');

        $this->assertStringContainsString('<p class="activity-timeline__empty">Nothing here</p>', $html);
    }

    public function test_options_turn_off_changes_and_styles_and_filter_entries(): void
    {
        $post = Post::create(['title' => 'A']);
        $post->update(['title' => 'B']);
        Comment::create(['body' => 'Hi']);

        $html = (string) $this->blade('<x-activity-timeline log="comments" :changes="false" :styled="false" />');

        $this->assertStringContainsString('New comment', $html);
        $this->assertStringNotContainsString('post', strtolower(strip_tags($html)));
        $this->assertStringNotContainsString('<table', $html);
        $this->assertStringNotContainsString('<style>', $html);

        $html = (string) $this->blade('<x-activity-timeline events="created" :limit="1" :styled="false" />');

        $this->assertSame(1, substr_count($html, '<li '));
    }

    public function test_it_accepts_preloaded_activities_and_formats_values(): void
    {
        $post = Post::create(['title' => 'A', 'meta' => ['a' => 1]]);
        $activities = Timeline::for($post)->get();

        $html = (string) $this->blade('<x-activity-timeline :activities="$activities" date-format="Y/m/d" />', ['activities' => $activities]);

        $this->assertStringContainsString('{&quot;a&quot;:1}', $html);
        $this->assertStringContainsString('(empty)', $html);
        $this->assertMatchesRegularExpression('#<time datetime="\d{4}-\d{2}-\d{2}">\d{4}/\d{2}/\d{2}</time>#', $html);
    }
}
