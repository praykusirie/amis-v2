<?php

namespace App\Modules\Planning\Exceptions;

use RuntimeException;

/** A refusal the teacher can read: shown as the message of the failed action, never a stack trace. */
class LessonPlanException extends RuntimeException {}
