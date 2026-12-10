<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

final class Post extends Model
{
    use SoftDeletes;

    protected $table = 'posts';

    protected $guarded = [];
}
