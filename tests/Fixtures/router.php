<?php

// Router for PHP's built-in web server, used by TransportTest.
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (preg_match('#/status/(\d{3})/?$#', $path, $m) === 1) {
    http_response_code((int) $m[1]);
    header('Content-Type: application/json');
    header('Retry-After: 2');
    echo json_encode(['error' => ['code' => 'test_error', 'message' => "Status {$m[1]}"]]);
    return true;
}
if ($path === '/slow') {
    sleep(2);
    echo '{}';
    return true;
}
if ($path === '/redirect') {
    header('Location: /echo?redirected=1', true, 302);
    return true;
}

header('Content-Type: application/json');
header('X-Test-Header: Yes');
echo json_encode([
    'path' => $path,
    'query' => $_GET,
    'accept' => $_SERVER['HTTP_ACCEPT'] ?? null,
    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
    'api_key' => $_SERVER['HTTP_X_API_KEY'] ?? null,
]);
return true;
