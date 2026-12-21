<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * One entry in the activity timeline.
 *
 * @property int $id
 * @property string|null $log_name
 * @property string $event
 * @property string|null $description
 * @property string|null $subject_type
 * @property int|string|null $subject_id
 * @property string|null $causer_type
 * @property int|string|null $causer_id
 * @property array<string, mixed>|null $properties
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property-read Model|null $subject
 * @property-read Model|null $causer
 */
class Activity extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function getTable(): string
    {
        return (string) config('activity-timeline.table', 'activity_timeline');
    }

    public function getConnectionName(): ?string
    {
        return config('activity-timeline.connection') ?: parent::getConnectionName();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'properties' => 'array',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function causer(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeForSubject(Builder $query, Model $subject): void
    {
        $query->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey());
    }

    /**
     * @param  Builder<static>  $query
     * @param  class-string<Model>|string  $type  Class name or morph alias
     */
    public function scopeForSubjectType(Builder $query, string $type): void
    {
        $query->where('subject_type', self::morphAlias($type));
    }

    /**
     * Entries caused by a model, or with no causer at all when null is given.
     *
     * @param  Builder<static>  $query
     */
    public function scopeCausedBy(Builder $query, ?Model $causer): void
    {
        if ($causer === null) {
            $query->whereNull('causer_id');

            return;
        }

        $query->where('causer_type', $causer->getMorphClass())
            ->where('causer_id', $causer->getKey());
    }

    /**
     * @param  Builder<static>  $query
     * @param  string|array<int, string>  $events
     */
    public function scopeForEvent(Builder $query, string|array $events): void
    {
        $query->whereIn('event', (array) $events);
    }

    /**
     * @param  Builder<static>  $query
     * @param  string|array<int, string>  $logs
     */
    public function scopeInLog(Builder $query, string|array $logs): void
    {
        $query->whereIn('log_name', (array) $logs);
    }

    /**
     * Both ends are included. An end date without a time ("2026-12-31")
     * covers that whole day, not only its first second.
     *
     * @param  Builder<static>  $query
     */
    public function scopeBetween(Builder $query, DateTimeInterface|string|null $from, DateTimeInterface|string|null $until = null): void
    {
        if ($from !== null) {
            $query->where('created_at', '>=', $from);
        }

        if (is_string($until) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) === 1) {
            $query->where('created_at', '<', Date::parse($until)->addDay());
        } elseif ($until !== null) {
            $query->where('created_at', '<=', $until);
        }
    }

    /**
     * New values of the attributes that changed.
     *
     * @return array<string, mixed>
     */
    public function newValues(): array
    {
        return (array) Arr::get($this->properties ?? [], 'attributes', []);
    }

    /**
     * Previous values of the attributes that changed.
     *
     * @return array<string, mixed>
     */
    public function oldValues(): array
    {
        return (array) Arr::get($this->properties ?? [], 'old', []);
    }

    /**
     * Every changed attribute with its old and new value.
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function attributeChanges(): array
    {
        $old = $this->oldValues();
        $new = $this->newValues();
        $changes = [];

        foreach (array_unique([...array_keys($new), ...array_keys($old)]) as $attribute) {
            $changes[$attribute] = [
                'old' => $old[$attribute] ?? null,
                'new' => $new[$attribute] ?? null,
            ];
        }

        return $changes;
    }

    /**
     * Custom properties stored with the entry (everything except the
     * recorded attribute values).
     *
     * @return array<string, mixed>
     */
    public function extraProperties(): array
    {
        return Arr::except($this->properties ?? [], ['attributes', 'old']);
    }

    public function getExtraProperty(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->extraProperties(), $key, $default);
    }

    /**
     * Human readable name of the causer: its activityCauserName() method,
     * name or email attribute, or "System" when nobody caused it.
     */
    public function causerName(): string
    {
        $causer = $this->causer;

        if ($causer === null) {
            return $this->causer_id === null ? 'System' : $this->labelFor($this->causer_type, $this->causer_id);
        }

        if (method_exists($causer, 'activityCauserName')) {
            return (string) $causer->activityCauserName();
        }

        foreach (['name', 'email'] as $attribute) {
            $value = $causer->getAttribute($attribute);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return $this->labelFor($this->causer_type, $this->causer_id);
    }

    /**
     * Human readable name of the subject: its activitySubjectLabel() method
     * when it still exists, otherwise "Post #12".
     */
    public function subjectLabel(): ?string
    {
        if ($this->subject_type === null) {
            return null;
        }

        $subject = $this->subject;

        if ($subject !== null && method_exists($subject, 'activitySubjectLabel')) {
            return (string) $subject->activitySubjectLabel();
        }

        return $this->labelFor($this->subject_type, $this->subject_id);
    }

    /**
     * The stored description, or a sentence such as
     * "Asim updated Post #12".
     */
    public function summary(): string
    {
        if (is_string($this->description) && $this->description !== '') {
            return $this->description;
        }

        $subject = $this->subjectLabel();

        return trim(sprintf('%s %s %s', $this->causerName(), Str::lower(Str::headline($this->event)), $subject ?? ''));
    }

    private function labelFor(?string $type, int|string|null $id): string
    {
        $class = Relation::getMorphedModel((string) $type) ?? (string) $type;

        return trim(Str::headline(class_basename($class)).' #'.$id);
    }

    private static function morphAlias(string $type): string
    {
        if (class_exists($type) && is_subclass_of($type, Model::class)) {
            return (new $type)->getMorphClass();
        }

        return $type;
    }
}
