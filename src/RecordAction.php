<?php

namespace Sevak88\Admin;

enum RecordAction: string
{
    case View = 'view';
    case Create = 'create';
    case Update = 'update';
    case Delete = 'delete';
    /** Bring back a soft deleted record. */
    case Restore = 'restore';
    /** Delete a soft deleted record for good. */
    case ForceDelete = 'forceDelete';
}
