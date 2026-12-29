# Changelog

All notable changes to `asimcreative/laravel-activity-timeline` are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## Unreleased

### Fixed

- `Timeline::count()` ignored `latest($limit)` and returned the total number of matching entries, so `latest(5)->count()` could be larger than the 5 entries `get()` returns. It now stops at the limit.

## 1.0.3 - 2026-12-21

### Security

- With `ignore_hidden` on (the default), attributes left out of a model's `$visible` list are no longer logged. Before, only `$hidden` was respected, so a model that protects its columns with `$visible` instead had every other column, such as API tokens, written to `activity_timeline.properties`.

### Fixed

- `Timeline::until()` and `between()` with an end date without a time, such as `between('2026-12-01', '2026-12-31')`, stopped at midnight at the start of that day, so its entries were missing. The whole end day is now included.
- Creating, updating or deleting a model with a binary column, such as a `BINARY(16)` UUID, threw a `JsonEncodingException` ("Malformed UTF-8 characters") while the entry was written. Such values are now logged as `(binary, 16 bytes)`.

## 1.0.2 - 2026-12-16

### Fixed

- Logging an `updated` event crashed on early Laravel 12 releases (tested on 12.0.1) with "Call to undefined method getPrevious()", because `Model::getPrevious()` only exists in later 12.x releases. The trait now falls back to the raw original values, which still hold the old values while the `updated` event runs. Found by running the suite with `composer update --prefer-lowest` against Laravel 12.0.1, where 8 tests failed before this fix and all 39 pass after it.

## 1.0.1 - 2026-12-16

### Fixed

- `composer test` failed on a fresh clone with "Test directory tests/Unit not found": `phpunit.xml.dist` listed a `tests/Unit` suite, but that folder was empty and so not in the repository. The empty suite is removed.

### Changed

- README: install instructions now add the GitHub repository as a Composer VCS repository first, because the package is not on Packagist yet.
- README: removed the Packagist version and download badges, which showed "not found".

## 1.0.0 - 2026-12-16

### Added

- `activity_timeline` table migration (publishable) with log name, event, description, subject and causer morphs and JSON properties.
- `LogsActivity` trait recording `created`, `updated`, `deleted` and `restored` model events. Updates store only the changed attributes with their old values; updates that change nothing worth logging are skipped.
- Global ignore list, per-model `$activityIgnore`, `$activityOnly`, `$activityEvents` and `$activityLog`, and automatic skipping of `$hidden` attributes.
- Causer taken from the signed-in user of a configurable guard, or set by hand.
- Custom events through `$model->logActivity()` and the fluent `activity()` helper.
- `CausesActivity` trait for user models.
- `Timeline` query API: filter by subject, subject type, causer, event, log name and dates; newest or oldest first; limit, paginate and group by date.
- `<x-activity-timeline>` Blade component with day groups, before/after tables and optional built-in CSS.
- `ActivityTimeline` facade with `enable()`, `disable()` and `withoutLogging()`.
- `activity:prune` command with `--days`, `--log`, `--chunk` and `--pretend`.
- Support for Laravel 12 and 13 on PHP 8.2+.
