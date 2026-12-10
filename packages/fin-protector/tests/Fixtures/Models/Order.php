<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

final class Order extends Model
{
    protected $table = 'orders';

    protected $guarded = [];
}
