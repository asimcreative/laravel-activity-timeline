<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\Tests\Feature;

use AsimCreative\ActivityTimeline\Facades\ActivityTimeline;
use AsimCreative\ActivityTimeline\Models\Activity;
use AsimCreative\ActivityTimeline\Tests\Fixtures\Post;
use AsimCreative\ActivityTimeline\Tests\Fixtures\User;
use AsimCreative\ActivityTimeline\Tests\TestCase;
use InvalidArgumentException;

final class CustomEventsTest extends TestCase
{
    public function test_models_can_log_custom_events_with_properties(): void
    {
        $post = Post::create(['title' => 'Hello']);

        $activity = $post->logActivity('published', 'Post went live', ['channel' => 'web']);

        $this->assertSame('published', $activity->event);
        $this->assertSame('Post went live', $activity->summary());
        $this->assertSame('web', $activity->getExtraProperty('channel'));
        $this->assertSame(['channel' => 'web'], $activity->extraProperties());
        $this->assertSame(['published', 'created'], $post->activities()->pluck('event')->all());
    }

    public function test_helper_builds_a_full_entry(): void
    {
        $user = User::create(['name' => 'Asim', 'email' => 'asim@example.com']);
        $post = Post::create(['title' => 'Invoice 42']);

        $activity = activity('billing')
            ->on($post)
            ->by($user)
            ->event('exported')
            ->withProperties(['format' => 'pdf'])
            ->withProperty('pages', 3)
            ->withChanges(['status' => 'sent'], ['status' => 'draft'])
            ->log();

        $activity = Activity::query()->findOrFail($activity->id);

        $this->assertSame('billing', $activity->log_name);
        $this->assertSame('exported', $activity->event);
        $this->assertTrue($activity->subject->is($post));
        $this->assertTrue($activity->causer->is($user));
        $this->assertSame(['format' => 'pdf', 'pages' => 3], $activity->extraProperties());
        $this->assertSame(['status' => ['old' => 'draft', 'new' => 'sent']], $activity->attributeChanges());
        $this->assertSame('Asim exported post "Invoice 42"', $activity->summary());
    }

    public function test_helper_defaults_to_custom_event_default_log_and_signed_in_user(): void
    {
        $user = User::create(['name' => 'Sara', 'email' => 'sara@example.com']);
        $this->actingAs($user);

        $activity = activity()->log('Cleared the cache');

        $this->assertSame('custom', $activity->event);
        $this->assertSame('default', $activity->log_name);
        $this->assertTrue($activity->causer->is($user));
        $this->assertNull($activity->subject_type);
        $this->assertNull($activity->properties);
    }

    public function test_by_null_records_a_system_entry_even_when_signed_in(): void
    {
        $this->actingAs(User::create(['name' => 'Sara', 'email' => 'sara@example.com']));

        $activity = activity()->by(null)->event('nightly-sync')->log();

        $this->assertNull($activity->causer_id);
        $this->assertSame('System nightly sync', $activity->summary());
    }

    public function test_helper_returns_null_while_disabled(): void
    {
        ActivityTimeline::disable();

        $this->assertNull(activity()->log('Nothing'));
        $this->assertSame(0, Activity::query()->count());
    }

    public function test_summary_falls_back_to_class_name_when_subject_is_gone(): void
    {
        $post = Post::create(['title' => 'Gone']);
        $id = $post->id;
        $post->forceDelete();

        $activity = Activity::query()->where('event', 'deleted')->sole();

        $this->assertSame('System deleted Post #'.$id, $activity->summary());
    }

    public function test_causer_name_prefers_a_custom_method_then_email(): void
    {
        $user = User::create(['name' => '', 'email' => 'nameless@example.com']);

        $activity = activity()->by($user)->log();

        $this->assertSame('nameless@example.com', $activity->causerName());
    }

    public function test_a_custom_model_class_must_extend_the_package_model(): void
    {
        config()->set('activity-timeline.model', Post::class);

        $this->expectException(InvalidArgumentException::class);

        activity()->log('x');
    }

    public function test_a_custom_table_name_is_used(): void
    {
        $this->assertSame('activity_timeline', (new Activity)->getTable());

        config()->set('activity-timeline.table', 'audit_log');

        $this->assertSame('audit_log', (new Activity)->getTable());
    }
}
