<?php

declare(strict_types=1);

return [
    // Shown on the terms, privacy and data-deletion pages. While any of them is
    // missing, or the texts have not been reviewed, the pages carry a draft notice.
    'company' => env('LEGAL_COMPANY_NAME'),
    'tax_id' => env('LEGAL_TAX_ID'),
    'address' => env('LEGAL_ADDRESS'),
    'country' => env('LEGAL_COUNTRY'),
    'email' => env('LEGAL_CONTACT_EMAIL'),
    // Hosting, storage, mail, payments… each with its country.
    'providers' => env('LEGAL_SERVICE_PROVIDERS'),
    'effective_date' => env('LEGAL_EFFECTIVE_DATE'),
    'reviewed' => (bool) env('LEGAL_TEXTS_REVIEWED', false),

    'backup_retention_days' => (int) env('BACKUP_RETENTION_DAYS', 14),
];
