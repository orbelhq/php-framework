<?php

declare(strict_types=1);

namespace Relay\Calls\Application;

enum BodyKind: string
{
    case None = 'none';
    case Json = 'json';
    case Form = 'form';
    case File = 'file';
    case Text = 'text';
    case JsonAndForm = 'json_and_form';
}
