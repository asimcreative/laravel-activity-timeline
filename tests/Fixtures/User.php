<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\Tests\Fixtures;

use AsimCreative\ActivityTimeline\Concerns\CausesActivity;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use CausesActivity;

    protected $guarded = [];

    protected $hidden = ['password'];
}
