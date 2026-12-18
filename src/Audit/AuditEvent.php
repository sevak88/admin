<?php

namespace WebtopUs\Admin\Audit;

/**
 * What an admin did to a record.
 */
enum AuditEvent: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    /** A soft deleted record was brought back. */
    case Restored = 'restored';
    /** A soft deleted record was deleted for good. */
    case ForceDeleted = 'force_deleted';
    /** A custom or bulk action ran on the record. */
    case Action = 'action';
    /** The record was moved to another place in the list's order. */
    case Reordered = 'reordered';
}
