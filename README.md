# Laravel Activity Timeline: activity log and audit trail for Eloquent models

Laravel Activity Timeline is a free, open-source activity log and audit trail package for Laravel 12 and 13 that records who created, updated or deleted which Eloquent model (with the changed attributes), lets you log your own events, query the history with a small Timeline API and show it with a ready-made Blade timeline component. It is built by [Muhammad Asim Saleem](https://www.asimsaleem.dev).

[![CI](https://github.com/asimcreative/laravel-activity-timeline/actions/workflows/ci.yml/badge.svg)](https://github.com/asimcreative/laravel-activity-timeline/actions/workflows/ci.yml) [![Latest Version](https://img.shields.io/packagist/v/asimcreative/laravel-activity-timeline.svg)](https://packagist.org/packages/asimcreative/laravel-activity-timeline) [![Total Downloads](https://img.shields.io/packagist/dt/asimcreative/laravel-activity-timeline.svg)](https://packagist.org/packages/asimcreative/laravel-activity-timeline) [![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net) [![Laravel](https://img.shields.io/badge/laravel-12.x%20%7C%2013.x-FF2D20?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com) [![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square)](LICENSE)

```bash
composer require asimcreative/laravel-activity-timeline
```

```php
class Post extends Model
{
    use LogsActivity;
}

$post->update(['status' => 'published']);

Timeline::for($post)->get();          // "Asim updated Post #12", status: draft -> published
activity()->on($post)->event('shared')->log('Shared on WhatsApp');
```

```blade
<x-activity-timeline :subject="$post" />
```

## Features

- `LogsActivity` trait records `created`, `updated`, `deleted` and `restored` model events
- Updates store **only the changed attributes**, with old and new values; no-op saves are skipped
- Global ignore list (timestamps, password, remember token) plus per-model `$activityIgnore` / `$activityOnly`; `$hidden` attributes (and attributes left out of `$visible`) are skipped by default
- The signed-in user is saved as the causer (any guard), or pass one yourself
- Custom events: `$post->logActivity('published')` or the fluent `activity()` helper
- `Timeline` query API: by subject, causer, event, log name, date range; group by day; paginate
- `<x-activity-timeline>` Blade component with a day-grouped list and a before/after table, works in light and dark themes
- `activity:prune` artisan command with a retention period, log filter and `--pretend`
- One table, no queue or extra services; Laravel 12 and 13, PHP 8.2+

## Installation

```bash
composer require asimcreative/laravel-activity-timeline
```

Publish and run the migration:

```bash
php artisan vendor:publish --tag=activity-timeline-migrations
php artisan migrate
```

Optionally publish the config and the Blade view:

```bash
php artisan vendor:publish --tag=activity-timeline-config
php artisan vendor:publish --tag=activity-timeline-views
```

## Configuration

`config/activity-timeline.php`:

```php
return [
    'enabled' => (bool) env('ACTIVITY_TIMELINE_ENABLED', true),
    'connection' => env('ACTIVITY_TIMELINE_CONNECTION'),      // null = default connection
    'table' => env('ACTIVITY_TIMELINE_TABLE', 'activity_timeline'),
    'model' => AsimCreative\ActivityTimeline\Models\Activity::class,
    'default_log' => 'default',

    // Model events the trait records unless a model sets $activityEvents
    'events' => ['created', 'updated', 'deleted', 'restored'],

    // Never logged for any model
    'ignore' => ['created_at', 'updated_at', 'deleted_at', 'password', 'remember_token',
                 'two_factor_secret', 'two_factor_recovery_codes'],
    'ignore_hidden' => true,

    'causer_guard' => null,                                     // null = default guard
    'prune_after_days' => (int) env('ACTIVITY_TIMELINE_PRUNE_DAYS', 365),
];
```

## Usage

### Log model events

```php
use AsimCreative\ActivityTimeline\Concerns\LogsActivity;

class Order extends Model
{
    use LogsActivity;

    // All optional:
    protected array $activityIgnore = ['views', 'last_synced_at']; // never logged
    protected array $activityOnly = ['status', 'total', 'city'];   // log only these
    protected array $activityEvents = ['created', 'updated'];      // skip deleted/restored
    protected string $activityLog = 'orders';                      // log name

    // Optional: how the order appears in sentences ("Asim updated order #PK-1042")
    public function activitySubjectLabel(): string
    {
        return 'order #'.$this->number;
    }

    // Optional: store a fixed description per event (null = build a sentence)
    public function activityDescription(string $event): ?string
    {
        return $event === 'created' ? 'New COD order placed' : null;
    }
}
```

What gets stored:

| event | `properties.attributes` | `properties.old` |
|-------|-------------------------|------------------|
| `created` | every logged attribute | - |
| `updated` | changed attributes, new values | the same attributes, previous values |
| `deleted` | - | every logged attribute at the time of deletion |
| `restored` | - | - |

Binary values, such as a `BINARY(16)` UUID, are stored as a note like `(binary, 16 bytes)`, because JSON cannot hold them.

An update that only touches ignored attributes (for example `updated_at` or `views`) is not recorded at all. Restoring a soft-deleted model is recorded once, as `restored`.

Every property has a matching method you can override instead: `activityIgnoredAttributes()`, `activityOnlyAttributes()`, `activityEvents()` and `activityLogName()`.

### Custom events

```php
$order->logActivity('shipped', 'Handed to TCS', ['tracking' => 'TCS-778812']);

activity('billing')                          // log name, optional
    ->on($invoice)                           // subject, optional
    ->by($user)                              // causer; default is the signed-in user, by(null) = system
    ->event('exported')                      // default: "custom"
    ->withProperties(['format' => 'pdf'])
    ->withChanges(['status' => 'sent'], ['status' => 'draft'])   // optional before/after table
    ->log('Invoice exported as PDF');
```

`log()` returns the saved `Activity`, or `null` while logging is turned off.

### Who did it

Add `CausesActivity` to your user model to read what a user did:

```php
use AsimCreative\ActivityTimeline\Concerns\CausesActivity;

class User extends Authenticatable
{
    use CausesActivity;
}

$user->causedActivities()->count();
$user->causedTimeline()->inLog('billing')->get();
```

The causer's display name comes from an `activityCauserName()` method if the model has one, then its `name`, then its `email`. Entries without a causer read as "System".

### Query the timeline

```php
use AsimCreative\ActivityTimeline\Timeline;

Timeline::for($order)->get();                                // about one model, newest first
Timeline::by($user)->events('updated', 'deleted')->paginate(20);
Timeline::query()->inLog('billing')->since(now()->subWeek())->get();
Timeline::query()->forSubjectType(Order::class)->between('2026-12-01', '2026-12-31')->count();
Timeline::query()->causedBy(null)->latest(50)->get();        // system entries
Timeline::for($order)->oldestFirst()->groupByDate();         // ['2026-12-15' => Collection, ...]
Timeline::for($order)->tap(fn ($q) => $q->where('properties->tracking', '!=', null))->get();

$order->activities;            // MorphMany relation, newest first
$order->timeline()->first();   // shortcut for Timeline::for($order)
```

Both ends of a date range are included. An end date without a time (`until('2026-12-31')`) covers that whole day; with a time or a date object it is that exact moment.

The `subject` and `causer` relations are eager loaded.

Reading one entry:

```php
$activity->event;               // "updated"
$activity->summary();           // description, or "Asim updated order #PK-1042"
$activity->attributeChanges();  // ['status' => ['old' => 'pending', 'new' => 'shipped']]
$activity->newValues();         // ['status' => 'shipped']
$activity->oldValues();         // ['status' => 'pending']
$activity->extraProperties();   // ['tracking' => 'TCS-778812']
$activity->getExtraProperty('tracking');
```

### Blade component

```blade
{{-- Everything about one model --}}
<x-activity-timeline :subject="$order" />

{{-- What a user did, newest 50, only the billing log --}}
<x-activity-timeline :causer="$user" :limit="50" log="billing" />

{{-- Entries you already loaded, no before/after tables, no default CSS --}}
<x-activity-timeline :activities="$activities" :changes="false" :styled="false" class="my-timeline" />
```

| attribute | default | |
|-----------|---------|-|
| `subject` | `null` | Only entries about this model |
| `causer` | `null` | Only entries caused by this model |
| `activities` | `null` | Render these entries instead of querying |
| `limit` | `20` | Newest N entries |
| `log` | `null` | Only this log name |
| `events` | `null` | One event name or an array |
| `changes` | `true` | Show the before/after table |
| `styled` | `true` | Print a small CSS block once per page |
| `date-format` / `time-format` | `j M Y` / `H:i` | PHP date formats |
| `empty` | `No activity yet.` | Text when there is nothing to show |

The markup uses `activity-timeline__*` class names and an `activity-timeline__item--{event}` modifier per entry. The default CSS uses `currentColor` and translucent borders, so it fits light and dark themes. Publish the view (`--tag=activity-timeline-views`) to change the markup.

### Pause logging

```php
use AsimCreative\ActivityTimeline\Facades\ActivityTimeline;

ActivityTimeline::withoutLogging(fn () => Order::factory()->count(500)->create());

ActivityTimeline::disable();   // for the rest of the request
ActivityTimeline::enable();
```

Or set `ACTIVITY_TIMELINE_ENABLED=false`.

### Prune old entries

```bash
php artisan activity:prune                   # older than prune_after_days (365)
php artisan activity:prune --days=90
php artisan activity:prune --days=30 --log=api --log=sync
php artisan activity:prune --days=90 --pretend
```

Schedule it in `routes/console.php`:

```php
Schedule::command('activity:prune')->daily();
```

## FAQ

### Is Laravel Activity Timeline free?

Yes. It is open source under the MIT License and installs from Packagist with `composer require asimcreative/laravel-activity-timeline`.

### Which Laravel and PHP versions are supported?

Laravel 12 and 13 on PHP 8.2 or newer. CI runs the tests on PHP 8.2, 8.3 and 8.4 with Laravel 12, on PHP 8.3 and 8.4 with Laravel 13, and once with the lowest allowed dependency versions.

### How is this different from spatie/laravel-activitylog?

It is deliberately smaller: one trait, one table, one helper, plus a timeline query API and a Blade component out of the box. If you need batch UUIDs, per-attribute logging options and deep customisation, the Spatie package is the better pick.

### Are passwords or tokens ever stored in the activity log?

Not by default: `password`, `remember_token` and the two-factor columns are in the global ignore list, and anything a model hides from `toArray()` is skipped while `ignore_hidden` is on: attributes in `$hidden`, and, for models that use `$visible`, every attribute not listed there.

### Does `Model::query()->update()` get logged?

No. Mass updates and deletes run in the database without loading models, so Eloquent fires no events. The same is true for `saveQuietly()` and `withoutEvents()`.

### Does it work with UUID or ULID primary keys?

Yes. The migration uses `nullableMorphs()`, which follows Laravel's default morph key type. Call `Schema::morphUsingUuids()` (or `morphUsingUlids()`) in a service provider before running the migration, or edit the published migration.

### Can I use my own Activity model?

Yes. Extend `AsimCreative\ActivityTimeline\Models\Activity` and set its class in the `model` config option.

## Testing

```bash
composer install
composer test
```

The suite runs on SQLite in memory with Orchestra Testbench and covers model events, ignore lists, causers, custom events, the Timeline API, the Blade component and the prune command.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

The MIT License (MIT). See [LICENSE](LICENSE).

Built by [Asim Saleem](https://www.asimsaleem.dev).
