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
        'vw' => [
            'connection' => 'vw',
            'enabled' => env('DB_VW_HOST', '') !== '',
            'meta' => [
                'label' => 'vw',
            ],
        ],
        'cyi' => [
            'connection' => 'cyi',
            'enabled' => env('DB_CYI_HOST', '') !== '',
            'meta' => [
                'label' => '嘉義博覽會',
            ],
        ]
    ],
];
