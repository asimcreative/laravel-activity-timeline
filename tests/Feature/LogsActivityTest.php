<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\Tests\Feature;

use AsimCreative\ActivityTimeline\Facades\ActivityTimeline;
use AsimCreative\ActivityTimeline\Models\Activity;
use AsimCreative\ActivityTimeline\Tests\Fixtures\Comment;
use AsimCreative\ActivityTimeline\Tests\Fixtures\Post;
use AsimCreative\ActivityTimeline\Tests\Fixtures\Profile;
use AsimCreative\ActivityTimeline\Tests\Fixtures\User;
use AsimCreative\ActivityTimeline\Tests\TestCase;

final class LogsActivityTest extends TestCase
{
    public function test_it_records_created_with_the_new_attributes(): void
    {
        $post = Post::create(['title' => 'Hello', 'status' => 'draft']);

        $activity = Activity::query()->sole();

        $this->assertSame('created', $activity->event);
        $this->assertSame('default', $activity->log_name);
        $this->assertSame($post->getMorphClass(), $activity->subject_type);
        $this->assertEquals($post->getKey(), $activity->subject_id);
        $this->assertSame('Hello', $activity->newValues()['title']);
        $this->assertSame('draft', $activity->newValues()['status']);
        $this->assertSame([], $activity->oldValues());
    }

    public function test_updates_store_only_changed_attributes_with_old_values(): void
    {
        $post = Post::create(['title' => 'Hello', 'status' => 'draft']);
        $post->update(['title' => 'Hello world', 'status' => 'published']);

        $activity = $post->activities()->first();

        $this->assertSame('updated', $activity->event);
        $this->assertSame(['title' => 'Hello world', 'status' => 'published'], $activity->newValues());
        $this->assertSame(['title' => 'Hello', 'status' => 'draft'], $activity->oldValues());
        $this->assertSame([
            'title' => ['old' => 'Hello', 'new' => 'Hello world'],
            'status' => ['old' => 'draft', 'new' => 'published'],
        ], $activity->attributeChanges());
    }

    public function test_ignored_timestamps_hidden_and_model_ignore_list_are_not_stored(): void
    {
        $post = Post::create(['title' => 'Hello', 'secret' => 'hunter2', 'views' => 3]);

        $values = $post->activities()->first()->newValues();

        $this->assertArrayNotHasKey('secret', $values);
        $this->assertArrayNotHasKey('views', $values);
        $this->assertArrayNotHasKey('created_at', $values);
        $this->assertArrayNotHasKey('updated_at', $values);
    }

    public function test_attributes_outside_visible_are_not_stored(): void
    {
        $profile = Profile::create(['title' => 'Hello', 'secret' => 'hunter2', 'views' => 3]);
        $profile->update(['secret' => 'changed']);
        $profile->update(['title' => 'Hello world', 'secret' => 'changed again']);

        $activities = $profile->activities()->get();

        $this->assertSame(['updated', 'created'], $activities->pluck('event')->all());
        $this->assertSame(['title' => 'Hello world'], $activities[0]->newValues());
        $this->assertSame(['title' => 'Hello'], $activities[0]->oldValues());
        $this->assertArrayHasKey('title', $activities[1]->newValues());
        $this->assertArrayNotHasKey('secret', $activities[1]->newValues());
        $this->assertArrayNotHasKey('views', $activities[1]->newValues());
    }

    public function test_visible_is_ignored_when_ignore_hidden_is_off(): void
    {
        config(['activity-timeline.ignore_hidden' => false]);

        Profile::create(['title' => 'Hello', 'secret' => 'hunter2']);

        $this->assertSame('hunter2', Activity::query()->sole()->newValues()['secret']);
    }

    public function test_an_update_touching_only_ignored_attributes_is_not_recorded(): void
    {
        $post = Post::create(['title' => 'Hello']);
        $post->update(['views' => 10]);
        $post->update(['secret' => 'changed']);

        $this->assertSame(['created'], $post->activities()->pluck('event')->all());
    }

    public function test_saving_without_changes_is_not_recorded(): void
    {
        $post = Post::create(['title' => 'Hello']);
        $post->save();
        $post->update(['title' => 'Hello']);

        $this->assertSame(1, $post->activities()->count());
    }

    public function test_deleted_keeps_the_last_attribute_values(): void
    {
        $comment = Comment::create(['body' => 'Nice post', 'author' => 'Ali']);
        $comment->delete();

        $activity = Activity::query()->where('event', 'deleted')->sole();

        $this->assertSame(['body' => 'Nice post'], $activity->oldValues());
        $this->assertSame([], $activity->newValues());
    }

    public function test_soft_delete_and_restore_are_recorded_once_each(): void
    {
        $post = Post::create(['title' => 'Hello']);
        $post->delete();
        $post->restore();

        $this->assertSame(['restored', 'deleted', 'created'], $post->activities()->pluck('event')->all());
    }

    public function test_model_settings_for_events_only_and_log_name(): void
    {
        $comment = Comment::create(['body' => 'First', 'author' => 'Sara']);
        $comment->update(['body' => 'Edited']);

        $activity = $comment->activities()->sole();

        $this->assertSame('comments', $activity->log_name);
        $this->assertSame('created', $activity->event);
        $this->assertSame(['body' => 'First'], $activity->newValues());
        $this->assertSame('New comment', $activity->description);
    }

    public function test_global_ignore_list_and_events_come_from_config(): void
    {
        config()->set('activity-timeline.ignore', ['status']);
        config()->set('activity-timeline.events', ['created']);

        $post = Post::create(['title' => 'Hello', 'status' => 'draft']);
        $post->update(['title' => 'Changed']);

        $activity = $post->activities()->sole();

        $this->assertArrayNotHasKey('status', $activity->newValues());
        $this->assertArrayHasKey('created_at', $activity->newValues());
    }

    public function test_array_casts_are_stored_as_json_values(): void
    {
        $post = Post::create(['title' => 'Hello', 'meta' => ['tags' => ['laravel']]]);
        $post->update(['meta' => ['tags' => ['laravel', 'php']]]);

        $activity = $post->activities()->first();

        $this->assertSame('{"tags":["laravel","php"]}', $activity->newValues()['meta']);
        $this->assertSame('{"tags":["laravel"]}', $activity->oldValues()['meta']);
    }

    public function test_signed_in_user_is_the_causer(): void
    {
        $user = User::create(['name' => 'Asim', 'email' => 'asim@example.com']);
        $this->actingAs($user);

        $post = Post::create(['title' => 'Hello']);

        $activity = $post->activities()->first();

        $this->assertTrue($activity->causer->is($user));
        $this->assertSame('Asim', $activity->causerName());
        $this->assertSame(1, $user->causedActivities()->count());
    }

    public function test_a_binary_value_does_not_stop_the_model_from_saving(): void
    {
        $post = Post::create(['title' => 'Hello', 'status' => hex2bin('ff00c3288a91')]);
        $post->update(['status' => 'draft']);

        $this->assertSame('draft', $post->fresh()->status);

        [$created, $updated] = Activity::query()->oldest('id')->get()->all();
        $this->assertSame('(binary, 6 bytes)', $created->newValues()['status']);
        $this->assertSame(['old' => '(binary, 6 bytes)', 'new' => 'draft'], $updated->attributeChanges()['status']);
    }

    public function test_without_a_user_the_causer_is_empty(): void
    {
        $post = Post::create(['title' => 'Hello']);

        $activity = $post->activities()->first();

        $this->assertNull($activity->causer_id);
        $this->assertSame('System', $activity->causerName());
    }

    public function test_logging_can_be_paused_and_disabled(): void
    {
        ActivityTimeline::withoutLogging(fn () => Post::create(['title' => 'Quiet']));
        $this->assertSame(0, Activity::query()->count());

        ActivityTimeline::disable();
        Post::create(['title' => 'Also quiet']);
        $this->assertSame(0, Activity::query()->count());

        ActivityTimeline::enable();
        Post::create(['title' => 'Loud']);
        $this->assertSame(1, Activity::query()->count());
    }

    public function test_paused_state_is_restored_when_the_callback_throws(): void
    {
        try {
            ActivityTimeline::withoutLogging(function (): void {
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException) {
        }

        $this->assertTrue(ActivityTimeline::enabled());
    }
}
