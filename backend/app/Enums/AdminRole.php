<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AdminRole: string implements HasLabel
{
    case Admin = 'admin';
    case Validator = 'validator';
    case Sales = 'sales';
    case Support = 'support';

    public function getLabel(): string
    {
        return __("admin.roles.{$this->value}");
    }
}
