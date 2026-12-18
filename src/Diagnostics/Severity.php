<?php

namespace WebtopUs\Admin\Diagnostics;

/**
 * How serious a problem admin:doctor found.
 */
enum Severity: string
{
    /** Something is broken: a screen fails, or nobody can get in. */
    case Error = 'error';

    /** Something works, but probably not as intended, or will break later. */
    case Warning = 'warning';
}
