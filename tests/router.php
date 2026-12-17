<?php
// Only used by the local development/test server. Apache uses web/.htaccess.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('~(?:^|/)(?:app|_Old|\.local)(?:/|$)|(?:^|/)\.~i', $path)) {
    http_response_code(403);
    exit('Forbidden');
}
return false;
