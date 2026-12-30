<?php

namespace App\Modules\Planning\Exceptions;

use RuntimeException;

/** A refusal of an uploaded scheme file. The message is plain text a teacher can act on. */
class SchemeImportException extends RuntimeException {}
