<?php

namespace WebtopUs\Admin\TwoFactor;

/**
 * How an admin gets the code for the second login step.
 */
enum TwoFactorMethod: string
{
    /** A code from an app such as Google Authenticator, changing every 30 seconds. */
    case Authenticator = 'authenticator';
    /** A code sent to the admin's email address at each login. */
    case Email = 'email';
}
