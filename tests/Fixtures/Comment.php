<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\Tests\Fixtures;

use AsimCreative\ActivityTimeline\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Comment extends Model
{
    use LogsActivity;

    protected $guarded = [];

    /** @var array<int, string> */
    protected array $activityOnly = ['body'];

    /** @var array<int, string> */
    protected array $activityEvents = ['created', 'deleted'];

    protected string $activityLog = 'comments';

    public function activityDescription(string $event): ?string
    {
        return $event === 'created' ? 'New comment' : null;
    }
}
