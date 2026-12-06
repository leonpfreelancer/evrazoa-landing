<?php
// Отдаёт статические страницы с применёнными настройками из админки (SEO, счётчики, свой код, редиректы).
// При любой ошибке отдаёт исходную страницу без изменений.
declare(strict_types=1);
require __DIR__ . '/_lib/site.php';

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$notFound = isset($_GET['nf']);

try {
    $settings = load_settings();
} catch (Throwable $e) {
    $settings = default_settings();
}

// 1. Редиректы из админки
$r = find_redirect($uriPath, $settings);
if ($r && preg_match('~^(/(?!/)|https?://)~', (string)$r['to'])) {
    $code = in_array((int)($r['code'] ?? 301), [301, 302], true) ? (int)$r['code'] : 301;
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    $qs = preg_replace('~(^|&)(nf|__page)=[^&]*~', '', $qs) ?? '';
    $to = $r['to'] . ($qs !== '' && !str_contains($r['to'], '?') ? '?' . ltrim($qs, '&') : '');
    header('Location: ' . $to, true, $code);
    exit;
}

// 2. Страница
$slug = $notFound ? '404' : (string)($_GET['__page'] ?? 'index');
if (!preg_match('/^[a-z0-9-]+$/', $slug)) $slug = '404';
$file = SITE_ROOT . '/' . $slug . '.html';
if (!is_file($file)) {
    $slug = '404';
    $file = SITE_ROOT . '/404.html';
}
if ($slug === '404') http_response_code(404);

$html = (string)file_get_contents($file);
try {
    $html = render_page($html, $slug, $settings);
} catch (Throwable $e) {
    // оставляем исходный HTML
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');
echo $html;
