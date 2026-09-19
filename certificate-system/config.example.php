<?php
declare(strict_types=1);

return [
    'app' => [
        'name' => 'SolutionsIMPACT Certificate',
        'env' => 'production',
        'base_url' => 'https://certificate.example.com',
        'timezone' => 'Asia/Bangkok',
        'session_name' => 'si_certificate_admin',
        'session_idle_seconds' => 3600,
        'setup_key' => 'replace-with-a-long-random-value',
    ],
    'database' => [
        'dsn' => 'mysql:host=localhost;dbname=certificate;charset=utf8mb4',
        'username' => 'replace-me',
        'password' => 'replace-me',
        'options' => [],
    ],
    'uploads' => [
        'directory' => __DIR__ . '/storage/uploads',
        'max_bytes' => 10 * 1024 * 1024,
        'max_pixels' => 20000000,
        'max_dimension' => 10000,
    ],
    'api' => [
        'max_body_bytes' => 2 * 1024 * 1024,
        'max_batch_size' => 200,
    ],
    'imports' => [
        'max_bytes' => 5 * 1024 * 1024,
        'max_rows' => 5000,
    ],
];
