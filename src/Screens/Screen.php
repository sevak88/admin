<?php

namespace WebtopUs\Admin\Screens;

/**
 * A resource's screens, as Resource::views() names them.
 */
enum Screen: string
{
    case Index = 'index';
    case Create = 'create';
    case Show = 'show';
    case Edit = 'edit';
    case History = 'history';
}
