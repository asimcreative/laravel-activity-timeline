<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline\Tests\Fixtures;

use AsimCreative\ActivityTimeline\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Post extends Model
{
    use LogsActivity;
    use SoftDeletes;

    protected $guarded = [];

    protected $hidden = ['secret'];

    /** @var array<int, string> */
    protected array $activityIgnore = ['views'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public function activitySubjectLabel(): string
    {
        return 'post "'.$this->title.'"';
    }
}
