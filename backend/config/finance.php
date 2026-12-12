<?php

return [
    // Initial supported currencies all use two decimal places.
    'currencies' => ['EUR', 'RSD', 'USD', 'GBP', 'CHF', 'CAD', 'AUD'],
    'account_types' => ['cash', 'checking', 'savings', 'credit', 'digital_wallet', 'other'],

    // Shared secret for POST /api/cron/recurring on hosts without a scheduler
    // (see README.md). Leave empty to disable that endpoint.
    'cron_secret' => env('CRON_SECRET', ''),
];
