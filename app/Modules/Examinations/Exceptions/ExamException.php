<?php

namespace App\Modules\Examinations\Exceptions;

use RuntimeException;

/** A refusal the person can act on; the message goes under the named field. */
class ExamException extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'form')
    {
        parent::__construct($message);
    }
}
