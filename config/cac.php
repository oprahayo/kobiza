<?php

return [
    'live' => (bool) env('CAC_LIVE_INTEGRATION', false),
    'provider' => env('CAC_PROVIDER', 'sandbox'),
    'base_url' => env('CAC_BASE_URL'),
    'api_key' => env('CAC_API_KEY'),
    'callback_secret' => env('CAC_CALLBACK_SECRET', env('CAC_WEBHOOK_SECRET')),
    'webhook_secret' => env('CAC_CALLBACK_SECRET', env('CAC_WEBHOOK_SECRET')),
    'priority_service' => (bool) env('CAC_PRIORITY_SERVICE', false),
    'status_poll_interval' => (int) env('CAC_STATUS_POLL_INTERVAL', env('CAC_RECONCILE_AFTER_MINUTES', 30)),
    'timeout' => (int) env('CAC_TIMEOUT', 25),
    'reconcile_after_minutes' => (int) env('CAC_STATUS_POLL_INTERVAL', env('CAC_RECONCILE_AFTER_MINUTES', 30)),
    'document_disk' => env('CAC_DOCUMENT_DISK', 'local'),
    'unregistered_restrictions' => array_values(array_filter(array_map('trim', explode(',', (string) env('CAC_UNREGISTERED_RESTRICTIONS', 'cac_verified_badge,registered_business_details'))))),
    'endpoints' => [
        'check_name' => env('CAC_ENDPOINT_CHECK_NAME', '/api/vas/business-name/compliance'),
        'register_name' => env('CAC_ENDPOINT_REGISTER_NAME', '/api/vas/business-name/register'),
        'update_application' => env('CAC_ENDPOINT_UPDATE_APPLICATION', '/api/vas/business-name/update'),
        'status' => env('CAC_ENDPOINT_STATUS', '/api/vas/portal/user/status/{reference}'),
        'certificate' => env('CAC_ENDPOINT_CERTIFICATE', '/api/vas/business-name/certificate/{reference}'),
        'status_report' => env('CAC_ENDPOINT_STATUS_REPORT', '/api/vas/business-name/status-report/{reference}'),
        'verify_registration' => env('CAC_ENDPOINT_VERIFY_REGISTRATION', '/api/vas/verify/registration-number'),
        'verify_name' => env('CAC_ENDPOINT_VERIFY_NAME', '/api/vas/verify/business-name'),
        'verify_tin' => env('CAC_ENDPOINT_VERIFY_TIN', '/api/vas/verify/tin'),
    ],
];
