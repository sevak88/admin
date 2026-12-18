<?php

namespace WebtopUs\Admin\Fields;

/**
 * How a condition compares another field's value. The frontend's `lib/conditions.ts` must compare the same way.
 */
enum ConditionOperator: string
{
    case Equals = 'equals';
    case NotEquals = 'not_equals';
    case In = 'in';
    case NotIn = 'not_in';
    case Filled = 'filled';
    case Blank = 'blank';
    case GreaterThan = 'greater_than';
    case LessThan = 'less_than';
}
