<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

final class Thing extends Model
{
    protected $table = 'things';

    protected $guarded = [];
}
