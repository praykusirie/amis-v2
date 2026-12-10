<?php

/**
 * Teaching-load subject-name aliases.
 *
 * Key: lowercase alias as it may appear in a CSV cell.
 * Value: exact subject name as stored in v2 subjects table (case-sensitive).
 *
 * Add a row whenever an imported file uses a shorthand that does not
 * match the v2 subject name exactly.  If two CSV names could both map to
 * different v2 subjects (e.g. "Economics" vs "Business Economics"), stop
 * and add both entries rather than guessing.
 */
return [
    'maths' => 'Mathematics',
    'math' => 'Mathematics',
];
