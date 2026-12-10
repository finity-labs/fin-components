<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Acme\Models;

use Illuminate\Database\Eloquent\Model;

final class Media extends Model
{
    protected $table = 'media';

    protected $guarded = [];
}
