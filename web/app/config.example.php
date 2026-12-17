<?php
declare(strict_types=1);

// Copy to config.local.php (ignored by Git). This file is not loaded by itself.
// The storage directory MUST be outside the website's DocumentRoot.
return [
    'app_url' => 'https://zeit.example.org',
    'storage_dir' => '/absolute/path/outside/webroot/private/laun-time',
];
