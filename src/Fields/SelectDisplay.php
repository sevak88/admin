<?php

namespace WebtopUs\Admin\Fields;

/**
 * How a Select field's form input looks. Storage and validation are the same for every display.
 */
enum SelectDisplay: string
{
    case Dropdown = 'dropdown';
    case Radio = 'radio';
    case Checkboxes = 'checkboxes';
    case Buttons = 'buttons';
}
