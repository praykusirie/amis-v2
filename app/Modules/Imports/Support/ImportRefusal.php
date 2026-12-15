<?php

namespace App\Modules\Imports\Support;

use RuntimeException;

/** An import row we refuse on purpose. The message is written for the person importing and is safe to show. */
class ImportRefusal extends RuntimeException {}
