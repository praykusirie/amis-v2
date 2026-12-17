<?php

namespace App\Modules\Assessment\Services;

use DomainException;

/** Entry is closed. Not a validation error: the typed mark is fine, the term or period is not open. */
class EntryLockedException extends DomainException {}
