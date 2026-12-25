<?php
// Отдаёт статические страницы с применёнными настройками из админки (SEO, счётчики, свой код, редиректы).
// При любой ошибке отдаёт исходную страницу без изменений.
declare(strict_types=1);
require __DIR__ . '/_lib/site.php';
require __DIR__ . '/_lib/builder.php';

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

// 2. sitemap.xml
if (isset($_GET['sitemap'])) {
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=600');
    echo b_sitemap($settings);
    exit;
}

// 3. Страница из конструктора (по адресу /<slug>, если нет статической страницы с таким именем)
$bslug = (string)($_GET['__page'] ?? '');
if ($notFound) $bslug = trim($uriPath, '/');
if (preg_match('/^[a-z0-9-]+$/', $bslug) && ($bp = b_published_by_slug($bslug)) && (!empty($bp['override']) || !is_file(SITE_ROOT . '/' . $bslug . '.html'))) {
    $html = b_render($bp, 'published');
    try { $html = inject_site_code($html, $settings, false); } catch (Throwable $e) {}
    http_response_code(200);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache');
    header('X-Content-Type-Options: nosniff');
    echo $html;
    exit;
}

// 4. Статическая страница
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
