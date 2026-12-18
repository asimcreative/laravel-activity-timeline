<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\Tests\Fixtures;

use AsimCreative\ActivityTimeline\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/**
 * A model that controls serialization with $visible instead of $hidden.
 */
class Profile extends Model
{
    use LogsActivity;

    protected $table = 'posts';

    protected $guarded = [];

    protected $visible = ['id', 'title', 'status'];
}
