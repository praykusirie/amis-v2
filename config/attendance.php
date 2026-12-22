<?php

/** Attendance dashboard constants (task 5.2). Bound values only; nothing here comes from a request. */
return [
    /** Today's classes count as unrecorded only after this time (Africa/Dar_es_Salaam, 24 h). */
    'alert_after' => '10:00',

    /** A student with 'absent' on each of this many latest school days is flagged. */
    'consecutive_absences' => 3,

    /** How far back the school-day list looks when it counts latest school days. */
    'school_day_lookback_days' => 90,

    /** Longest alert lists shown on the dashboard. */
    'alert_list_cap' => 50,

    /** Per-student history: rows per page and the most rows anyone can page through. */
    'history_page_size' => 25,
    'history_cap' => 250,
];
