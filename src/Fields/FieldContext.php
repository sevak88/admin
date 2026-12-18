<?php

namespace WebtopUs\Admin\Fields;

enum FieldContext: string
{
    case Index = 'index';
    case Detail = 'detail';
    case Create = 'create';
    case Update = 'update';
}
