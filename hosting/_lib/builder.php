<?php
// Конструктор страниц: хранение, публикация, оболочка сайта (шапка/подвал), sitemap.
// Страницы: _data/builder/pages/<id>.json. Версии: _data/builder/history/<id>/. Свои блоки: _data/builder/blocks.json.
declare(strict_types=1);
require_once __DIR__ . '/site.php';

const B_DIR = DATA_DIR . '/builder';
const B_PAGES = B_DIR . '/pages';
const B_HISTORY = B_DIR . '/history';
const B_BLOCKS = B_DIR . '/blocks.json';
const B_HISTORY_KEEP = 30;
const UPLOAD_DIR = SITE_ROOT . '/uploads';
const UPLOAD_URL = '/uploads';
const RESERVED_SLUGS = ['index', '404', 'admin', 'api', 'uploads', 'img', '_next', '_data', '_lib', 'sitemap', 'robots', 'favicon', 'icon', 'apple-icon'];

function b_ensure(): void {
    foreach ([B_DIR, B_PAGES, B_HISTORY] as $d) if (!is_dir($d)) mkdir($d, 0750, true);
}

function b_write_json(string $file, array $data): void {
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    chmod($tmp, 0640);
    rename($tmp, $file);
}

function b_valid_id(string $id): bool { return (bool)preg_match('/^p[a-f0-9]{12}$/', $id); }

function b_page(string $id): ?array {
    if (!b_valid_id($id)) return null;
    $f = B_PAGES . "/$id.json";
    if (!is_file($f)) return null;
    $p = json_decode((string)file_get_contents($f), true);
    return is_array($p) ? $p : null;
}

/** Все страницы конструктора (без тяжёлых полей). */
function b_pages(): array {
    $out = [];
    foreach (glob(B_PAGES . '/p*.json') ?: [] as $f) {
        $p = json_decode((string)file_get_contents($f), true);
        if (!is_array($p)) continue;
        unset($p['draft'], $p['published']);
        $out[] = $p;
    }
    usort($out, fn($a, $b) => strcmp((string)($b['updated_at'] ?? ''), (string)($a['updated_at'] ?? '')));
    return $out;
}

/** Страница конструктора, заменяющая основную страницу сайта (главную, города). */
function b_override_for(string $slug): ?array {
    foreach (b_pages() as $p) if ($p['slug'] === $slug && !empty($p['override'])) return $p;
    return null;
}

/** Содержимое основной страницы (между шапкой и подвалом) для переноса в конструктор. */
function b_import_static(string $slug): string {
    $f = SITE_ROOT . "/$slug.html";
    if (!is_file($f)) return '';
    $html = (string)file_get_contents($f);
    if (!preg_match('~<main[^>]*>(.*)</main>~s', $html, $m)) return '';
    $body = preg_replace('~<script\b[^>]*>.*?</script>~is', '', $m[1]) ?? $m[1];
    $body = preg_replace('~<!--.*?-->~s', '', $body) ?? $body;
    // Форма заявки работала на React — на странице конструктора её отправляет site-blocks.js.
    $body = preg_replace('~<form class="form"~', '<form class="form" data-vb-form="full"', $body) ?? $body;
    $body = preg_replace('~(<form class="form" data-vb-form="full".*?)</form>~s', '$1<p class="vb-form-msg"></p></form>', $body, 1) ?? $body;
    return $body;
}

function b_url_path(array $p): string { return $p['slug'] === 'index' ? '/' : '/' . $p['slug']; }

function b_published_by_slug(string $slug): ?array {
    foreach (glob(B_PAGES . '/p*.json') ?: [] as $f) {
        $p = json_decode((string)file_get_contents($f), true);
        if (is_array($p) && ($p['slug'] ?? '') === $slug && !empty($p['published'])) return $p;
    }
    return null;
}

/** Проверка адреса страницы: латиница, цифры, дефис; не занят статической страницей или другой страницей конструктора. */
function b_slug_error(string $slug, string $selfId): ?string {
    if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,78}[a-z0-9])?$/', $slug)) return 'Адрес: латинские буквы, цифры и дефис, например arenda-minivena';
    if (in_array($slug, RESERVED_SLUGS, true)) return 'Этот адрес занят системой';
    if (is_file(SITE_ROOT . "/$slug.html") || is_dir(SITE_ROOT . "/$slug")) return 'Такой адрес уже есть на сайте';
    foreach (b_pages() as $p) if ($p['slug'] === $slug && $p['id'] !== $selfId) return 'Такой адрес уже у другой страницы конструктора';
    return null;
}

function b_save_page(array $p, string $by): void {
    b_ensure();
    $file = B_PAGES . '/' . $p['id'] . '.json';
    if (is_file($file)) {
        $dir = B_HISTORY . '/' . $p['id'];
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        copy($file, $dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.json');
        $files = glob($dir . '/*.json') ?: [];
        sort($files);
        while (count($files) > B_HISTORY_KEEP) @unlink(array_shift($files));
    }
    $p['updated_at'] = date('c');
    $p['updated_by'] = $by;
    b_write_json($file, $p);
    @unlink(B_DIR . '/shell.cache.json'); // меню могло измениться
}

function b_delete_page(string $id): void {
    if (!b_valid_id($id)) return;
    @unlink(B_PAGES . "/$id.json");
    foreach (glob(B_HISTORY . "/$id/*.json") ?: [] as $f) @unlink($f);
    @rmdir(B_HISTORY . "/$id");
    @unlink(B_DIR . '/shell.cache.json');
}

function b_new_id(): string { return 'p' . bin2hex(random_bytes(6)); }

function b_blocks(): array {
    return is_file(B_BLOCKS) ? (json_decode((string)file_get_contents(B_BLOCKS), true) ?: []) : [];
}

/** Пункты меню из опубликованных страниц конструктора. */
function b_menu(): array {
    $items = [];
    foreach (b_pages() as $p) {
        if (empty($p['menu']) || empty($p['is_published'])) continue;
        if (!empty($p['override'])) continue; // основные страницы уже есть в меню сайта
        $items[] = ['label' => (string)($p['menu_label'] ?: $p['title']), 'href' => b_url_path($p), 'order' => (int)($p['menu_order'] ?? 100)];
    }
    usort($items, fn($a, $b) => $a['order'] <=> $b['order']);
    return $items;
}

/**
 * Оболочка сайта из собранной главной: стили, шапка, подвал и кнопки мессенджеров.
 * Берётся из index.html, поэтому всегда совпадает с текущим дизайном сайта.
 */
function b_shell(): array {
    $src = SITE_ROOT . '/index.html';
    $cache = B_DIR . '/shell.cache.json';
    if (is_file($cache) && is_file($src) && filemtime($cache) >= filemtime($src)) {
        $c = json_decode((string)file_get_contents($cache), true);
        if (is_array($c)) return $c;
    }
    $html = is_file($src) ? (string)file_get_contents($src) : '';
    $grab = function (string $re) use ($html): string { return preg_match($re, $html, $m) ? $m[0] : ''; };
    preg_match_all('~<link[^>]+rel="stylesheet"[^>]*>~', $html, $css);
    preg_match_all('~<link[^>]+rel="preload"[^>]+as="font"[^>]*>~', $html, $fonts);
    preg_match_all('~<link[^>]+rel="(?:icon|apple-touch-icon)"[^>]*>~', $html, $icons);
    $header = $grab('~<header class="header">.*?</header>~s');
    $footer = $grab('~<footer[^>]*class="footer"[^>]*>.*?</footer>~s');
    $fabs = $grab('~<div class="fabs">.*?</div>~s');
    // Якоря главной (#how) на других страницах ведут на главную.
    $fix = fn(string $x) => preg_replace('~href="#~', 'href="/#', $x) ?? $x;
    $menu = '';
    foreach (b_menu() as $i) $menu .= '<a href="' . h($i['href']) . '">' . h($i['label']) . '</a>';
    $header = $fix($header);
    if ($menu !== '') $header = preg_replace('~</nav>~', $menu . '</nav>', $header, 1) ?? $header;
    $shell = [
        'head' => implode('', array_merge($css[0], $fonts[0], $icons[0])),
        'header' => $header,
        'footer' => $fix($footer),
        'fabs' => $fabs,
        'css_links' => array_values(array_filter(array_map(fn($l) => preg_match('~href="([^"]+)"~', $l, $m) ? $m[1] : null, $css[0]))),
    ];
    if (is_dir(B_DIR)) @file_put_contents($cache, json_encode($shell, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    return $shell;
}

/** Полный HTML страницы конструктора (версия published или draft). */
function b_render(array $p, string $which = 'published', bool $preview = false): string {
    $v = $p[$which] ?? null;
    if (!is_array($v)) return '';
    $shell = b_shell();
    $seo = $p['seo'] ?? [];
    $sv = fn(string $k) => seo_vars(trim((string)($seo[$k] ?? '')), (string)$p['title']);
    $title = $sv('title') ?: (string)$p['title'] . ' — ' . SITE_NAME;
    $desc = $sv('description');
    $ogImg = trim((string)($seo['og_image'] ?? ''));
    $ogDesc = $sv('og_description') ?: $desc;
    $url = rtrim(site_origin(), '/') . b_url_path($p);
    $canon = preg_match('~^https?://~', (string)($seo['canonical'] ?? '')) ? (string)$seo['canonical'] : $url;
    $head = '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#0f1a2b">'
        . '<title>' . h($title) . '</title>'
        . ($desc !== '' ? '<meta name="description" content="' . h($desc) . '">' : '')
        . '<link rel="canonical" href="' . h($canon) . '">'
        . '<meta property="og:type" content="website"><meta property="og:locale" content="ru_RU"><meta property="og:url" content="' . h($url) . '">'
        . '<meta property="og:title" content="' . h($sv('og_title') ?: $title) . '">'
        . ($ogDesc !== '' ? '<meta property="og:description" content="' . h($ogDesc) . '">' : '')
        . ($ogImg !== '' ? '<meta property="og:image" content="' . h($ogImg) . '"><meta name="twitter:card" content="summary_large_image">' : '')
        . ((!empty($seo['noindex']) || $preview) ? '<meta name="robots" content="noindex, nofollow">' : '')
        . $shell['head']
        . '<link rel="stylesheet" href="/builder/site-blocks.css">'
        . '<style>' . str_ireplace('</style', '<\/style', (string)($v['css'] ?? '')) . '</style>';
    $body = $shell['header']
        . '<main class="vb-page">' . (string)($v['html'] ?? '') . '</main>'
        . $shell['footer'] . $shell['fabs']
        . '<script src="/builder/site-blocks.js" defer></script>';
    return '<!DOCTYPE html><html lang="ru"><head>' . $head . '</head><body>' . $body . '</body></html>';
}

function site_origin(): string {
    $host = $_SERVER['HTTP_HOST'] ?? 'evraziacitytrans.ru';
    if (!preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $host)) $host = 'evraziacitytrans.ru';
    $https = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    return ($https ? 'https://' : 'http://') . $host;
}

/** sitemap.xml: статические страницы + опубликованные страницы конструктора (без noindex). */
function b_sitemap(array $settings): string {
    $o = site_origin();
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach (site_pages() as $slug) {
        if (!empty($settings['pages'][$slug]['noindex'])) continue;
        $x .= '<url><loc>' . h($o . page_path($slug)) . '</loc><lastmod>' . date('Y-m-d', (int)filemtime(SITE_ROOT . "/$slug.html")) . '</lastmod></url>';
    }
    foreach (b_pages() as $p) {
        if (empty($p['is_published']) || !empty($p['seo']['noindex']) || !empty($p['override'])) continue;
        $x .= '<url><loc>' . h($o . '/' . $p['slug']) . '</loc><lastmod>' . h(substr((string)($p['published_at'] ?? $p['updated_at']), 0, 10)) . '</lastmod></url>';
    }
    return $x . '</urlset>';
}
