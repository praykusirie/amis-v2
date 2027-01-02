<?php

namespace App\Modules\Identity\Support;

/** A refused role change. $field names the form field the message belongs under. */
class RoleRuleViolation extends \InvalidArgumentException
{
    public function __construct(string $message, public readonly string $field = 'permissions')
    {
        parent::__construct($message);
    }
}
