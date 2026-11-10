<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'steam' => [
        'client_id'     => null,
        'client_secret' => env('STEAM_CLIENT_SECRET'),
        'redirect'      => '/auth/callback', // env('STEAM_REDIRECT_URI'),
    ],
];
