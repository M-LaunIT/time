<?php
declare(strict_types=1);

// Run locally or on the server. No secret values are printed to the console.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    $options = getopt('', ['url:', 'storage:']);
    $url = rtrim((string)($options['url'] ?? ''), '/');
    $parts = parse_url($url);
    if (!$parts || !filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https'
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
        || isset($parts['query']) || isset($parts['fragment']) || !empty($parts['path'])) {
        throw new RuntimeException('Aufruf: php scripts/setup.php --url=https://zeit.example.org [--storage=/privates/verzeichnis]');
    }
    $root = dirname(__DIR__);
    $directory = (string)($options['storage'] ?? $root . '/.local/installation');
    umask(0077);
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Das private Verzeichnis konnte nicht erstellt werden.');
    }
    $directory = realpath($directory);
    $webRoot = str_replace('\\', '/', realpath($root . '/web'));
    $normalized = str_replace('\\', '/', $directory);
    if (strtolower($normalized) === strtolower($webRoot) || str_starts_with(strtolower($normalized) . '/', strtolower($webRoot) . '/')) {
        throw new RuntimeException('Der Einrichtungscode darf nicht im Webverzeichnis liegen.');
    }
    if (is_file($directory . '/time.sqlite') || is_file($directory . '/setup.key') || is_file($directory . '/Zugang_einrichten.html')) {
        throw new RuntimeException('Vorhandene Daten oder Einrichtungsunterlagen werden nicht überschrieben.');
    }
    $key = bin2hex(random_bytes(32));
    $file = fopen($directory . '/setup.key', 'x');
    if (!$file) {
        throw new RuntimeException('Der Einrichtungscode konnte nicht angelegt werden.');
    }
    try { fwrite($file, $key); } finally { fclose($file); }
    $link = htmlspecialchars($url . '/#setup=' . $key, ENT_QUOTES, 'UTF-8');
    $html = '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="referrer" content="no-referrer"><title>Zugang einrichten</title><style>body{font-family:system-ui,sans-serif;max-width:560px;margin:12vh auto;padding:24px;line-height:1.7;color:#17273f}a{display:inline-block;padding:12px 20px;background:#315eea;color:#fff;text-decoration:none;border-radius:8px}small{display:block;margin-top:24px}</style><h1>Deine Zeiterfassung ist bereit.</h1><p>Lege deinen persönlichen Benutzernamen und dein Passwort fest.</p><a href="' . $link . '">Persönlichen Zugang einrichten</a><small>Dieser Link ist vertraulich und funktioniert einmalig. Bei einer lokalen Vorbereitung zuerst setup.key in das private Serververzeichnis hochladen.</small></html>';
    $file = fopen($directory . '/Zugang_einrichten.html', 'x');
    if (!$file) {
        throw new RuntimeException('Die Einrichtungsdatei konnte nicht angelegt werden.');
    }
    try { fwrite($file, $html); } finally { fclose($file); }
    echo "Einrichtungscode erstellt: $directory/setup.key\n";
    echo "Privaten Einrichtungslink öffnen: $directory/Zugang_einrichten.html\n";
    echo "Niemals diese Dateien in das öffentliche Webverzeichnis oder in Git hochladen.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
