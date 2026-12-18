<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * Names an ability made only of blanks in every field that takes one, and
 * gives one ability a key made only of blanks.
 */
#[Permissions(add: [' ', 'publish'], only: ["\t", 'viewAny'], keys: ['  ' => 'thing.blank', 'viewAny' => ' '])]
class BlankAbilities extends Resource
{
    protected static ?string $model = Thing::class;
}
