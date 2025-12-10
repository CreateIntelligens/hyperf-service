<?php

declare(strict_types=1);

return [
    // Sites registry. Key is site code (e.g., 'A', 'B'), value defines mapping to DB connection and meta.
    'sites' => [
        // Example site A
        'ds' => [
            'connection' => 'ds',
            'enabled' => env('DB_DS_HOST', '') !== '',
            'meta' => [
                'label' => '銀座白石',
            ],
        ],
        'cyi' => [
            'connection' => 'cyi',
            'enabled' => env('DB_CYI_HOST', '') !== '',
            'meta' => [
                'label' => '嘉義博覽會',
            ],
        ],
        'feature-dev' => [
            'connection' => 'feature-dev',
            'enabled' => env('DB_FEATURE_DEV_HOST', '') !== '',
            'meta' => [
                'label' => '功能測試-開發',
            ],
        ],
        'fanpokka' => [
            'connection' => 'fanpokka',
            'enabled' => env('DB_FANPOKKA_HOST', '') !== '',
            'meta' => [
                'label' => 'Fanpokka',
            ],
        ],
        
    ],
];
