<?php

return [

    // Every demo account signs in with this. Read through config because the deployed site caches it.
    'user_password' => env('DEMO_USER_PASSWORD'),

    // 'full' is the school; 'small' keeps the structure with a handful of pupils, for the tests.
    'profile' => 'full',

];
