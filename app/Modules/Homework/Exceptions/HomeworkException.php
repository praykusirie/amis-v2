<?php

namespace App\Modules\Homework\Exceptions;

use RuntimeException;

/** A refusal the teacher can read: shown as the message of the failed action, never a stack trace. */
class HomeworkException extends RuntimeException {}
