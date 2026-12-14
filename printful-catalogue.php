<?php
declare(strict_types=1);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
function respond(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    respond(405, ['status'=>'method_not_allowed']);
}
$private = dirname(__DIR__) . '/private';
$tokenFile = $private . '/printful-token.txt';
if (!is_readable($tokenFile)) respond(503, ['status'=>'not_configured']);
$token = trim((string)@file_get_contents($tokenFile));
if ($token === '' || preg_match('/[\r\n]/', $token)) respond(503, ['status'=>'not_configured']);
if (!function_exists('curl_init')) respond(503, ['status'=>'unavailable']);
$cache = $private . '/printful-catalogue-cache.json';
$lock = @fopen($private . '/printful-catalogue.lock', 'c');
if (!$lock) respond(503, ['status'=>'unavailable']);
if (!flock($lock, LOCK_EX | LOCK_NB)) respond(503, ['status'=>'busy']);
@chmod($private . '/printful-catalogue.lock', 0600);
$cached = is_readable($cache) ? json_decode((string)@file_get_contents($cache), true) : null;
if (is_array($cached) && isset($cached['time'], $cached['payload']) && time() - (int)$cached['time'] < 300) {
    respond((int)($cached['http'] ?? 200), $cached['payload']);
}
function finish(string $cache, int $http, array $payload): never {
    $tmp = @tempnam(dirname($cache), 'pf-');
    if ($tmp !== false) {
        @chmod($tmp, 0600);
        if (@file_put_contents($tmp, json_encode(['time'=>time(),'http'=>$http,'payload'=>$payload], JSON_INVALID_UTF8_SUBSTITUTE)) !== false) {
            if (!@rename($tmp, $cache)) @unlink($tmp);
        } else @unlink($tmp);
    }
    respond($http, $payload);
}
$products = [];
$offset = 0;
$total = null;
for ($page = 0; $page < 3; $page++) {
    $ch = curl_init('https://api.printful.com/store/products?limit=100&offset=' . $offset);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>4, CURLOPT_TIMEOUT=>8,
        CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_HTTPHEADER=>['Authorization: Bearer ' . $token, 'Accept: application/json']
    ]);
    $raw = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if ($http !== 200 || !is_array($data['result'] ?? null)) {
        finish($cache, 503, ['status'=>in_array($http,[401,403],true)?'authorization_failed':'unavailable']);
    }
    $rows = $data['result'];
    foreach ($rows as $item) {
        if (!is_array($item) || empty($item['id']) || empty($item['name']) || !empty($item['is_ignored']) || (int)($item['synced'] ?? 0) < 1) continue;
        $image = (string)($item['thumbnail_url'] ?? '');
        if (!filter_var($image,FILTER_VALIDATE_URL) || parse_url($image,PHP_URL_SCHEME) !== 'https') $image = '';
        $products[] = ['id'=>(int)$item['id'],'name'=>(string)$item['name'],'image'=>$image];
    }
    $offset += count($rows);
    $total = isset($data['paging']['total']) ? (int)$data['paging']['total'] : null;
    if (count($rows) < 100 || ($total !== null && $offset >= $total)) break;
}
finish($cache, 200, ['status'=>'connected','products'=>$products,'limited'=>$total !== null && $offset < $total]);
