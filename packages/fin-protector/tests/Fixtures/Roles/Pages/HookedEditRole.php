<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Pages;

use Closure;
use FinityLabs\FinProtector\Resources\Roles\Pages\EditRole;
use Illuminate\Database\Eloquent\Model;

/**
 * A host's edit page whose hooks a test fills in.
 */
class HookedEditRole extends EditRole
{
    public static ?Closure $onUpdate = null;

    public static ?Closure $onAfterSave = null;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (static::$onUpdate !== null) {
            (static::$onUpdate)($record, $data);
        }

        return parent::handleRecordUpdate($record, $data);
    }

    protected function afterSave(): void
    {
        if (static::$onAfterSave !== null) {
            (static::$onAfterSave)($this->getRecord());
        }
    }
}
