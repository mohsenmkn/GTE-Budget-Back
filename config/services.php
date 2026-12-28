<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],
    'msgway' => [
        'api_key' => env('MSGWAY_API_KEY'),
        'provider' => env('MSGWAY_PROVIDER', 1747285713),
        'template_id_default' => env('MSGWAY_TEMPLATE_ID_DEFAULT', 23490),
        'template_id_approval' => env('MSGWAY_TEMPLATE_ID_APPROVAL'),
        'template_id_reminder' => env('MSGWAY_TEMPLATE_ID_REMINDER'),
        'template_id_overdue' => env('MSGWAY_TEMPLATE_ID_OVERDUE'),
    ],
    'external_hr' => [
        'org_chart_url' => env('GTT_ORG_CHART_URL', 'https://apiportal1.gttmco.ir/api/v1/external/hr/org-chart'),
        'token' => env('GTT_ORG_CHART_TOKEN'),
        'budget_manager_user_id' => env('BUDGET_MANAGER_USER_ID'),
    ],
    'arzdigital' => [
        'assets_url' => env('ARZDIGITAL_ASSETS_URL', 'https://api.arzdigital.com/v1/prices'),
        'api_key' => env('ARZDIGITAL_API_KEY'),
    ],

];
