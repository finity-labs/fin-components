<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Enums;

/**
 * Whether permission rows can be read and written right now. Never stored,
 * so string-backed.
 */
enum RowsState: string
{
    /** The database answers and the permission table is there. */
    case Ready = 'ready';

    /** The database answers and the permission table is missing. */
    case NoTables = 'no-tables';

    /** The database does not answer. */
    case NoDatabase = 'no-database';
}
