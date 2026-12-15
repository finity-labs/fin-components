<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Models;

use Spatie\Permission\Models\Permission;

/**
 * A host's permission model whose primary key is text, as one with UUIDs or
 * with keys of the host's own making is.
 */
class TextKeyPermission extends Permission
{
    public $incrementing = false;

    protected $keyType = 'string';
}
