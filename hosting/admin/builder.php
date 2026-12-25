<?php
// Конструктор страниц (GrapesJS): список страниц, редактор, публикация, медиатека, свои блоки, история.
declare(strict_types=1);
require __DIR__ . '/../_lib/auth.php';
require __DIR__ . '/../_lib/admin_ui.php';
require __DIR__ . '/../_lib/builder.php';

$action = (string)($_GET['a'] ?? 'list');
$isPreview = $action === 'preview';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
if (!$isPreview) {
    header('X-Frame-Options: DENY');
    $frames = "'self' https://www.youtube.com https://www.youtube-nocookie.com https://player.vimeo.com https://maps.google.com https://www.google.com https://yandex.ru https://yandex.com";
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; font-src 'self' data:; frame-src $frames; child-src $frames; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
}

if (!me()) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['json'])) json_out(['error' => 'Сессия истекла. Войдите заново.'], 401);
    header('Location: /admin/', true, 303);
    exit;
}
$by = me()['email'];
b_ensure();

function json_out(array $d, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function back(string $q = '', string $flash = ''): never {
    if ($flash !== '') $_SESSION['flash'] = $flash;
    header('Location: /admin/builder' . ($q !== '' ? '?' . $q : ''), true, 303);
    exit;
}
function in_body(): array {
    $raw = file_get_contents('php://input', false, null, 0, 6 * 1024 * 1024);
    $d = json_decode((string)$raw, true);
    return is_array($d) ? $d : [];
}
function need_page(string $id, bool $json = false): array {
    $p = b_page($id);
    if (!$p) { if ($json) json_out(['error' => 'Страница не найдена'], 404); back('', 'Страница не найдена'); }
    return $p;
}
function clean_html(string $html): string {
    // Админ доверенный, но PHP-теги в сохранённом HTML не нужны никогда.
    return str_replace(['<?', '?>'], ['&lt;?', '?&gt;'], mb_substr($html, 0, 2_000_000));
}
function assets_list(): array {
    $out = [];
    foreach (glob(UPLOAD_DIR . '/*.{jpg,jpeg,png,webp,gif}', GLOB_BRACE) ?: [] as $f) $out[] = ['src' => UPLOAD_URL . '/' . basename($f), 'mtime' => filemtime($f)];
    usort($out, fn($a, $b) => $b['mtime'] <=> $a['mtime']);
    foreach (glob(SITE_ROOT . '/img/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [] as $f) $out[] = ['src' => '/img/' . basename($f), 'mtime' => 0];
    return array_map(fn($a) => $a['src'], $out);
}

// ---------- POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) json_out(['error' => 'Сессия устарела, обновите страницу'], 400);
    switch ($action) {
        case 'create':
            $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 150);
            $slug = strtolower(trim((string)($_POST['slug'] ?? '')));
            $tpl = in_array($_POST['template'] ?? '', ['blank', 'landing', 'text'], true) ? $_POST['template'] : 'landing';
            if ($title === '') back('', 'Укажите название страницы');
            if ($e = b_slug_error($slug, '')) back('', $e);
            $id = b_new_id();
            b_save_page(['id' => $id, 'title' => $title, 'slug' => $slug, 'template' => $tpl, 'seo' => ['title' => '', 'description' => '', 'og_image' => '', 'noindex' => false],
                'menu' => false, 'menu_label' => '', 'menu_order' => 100, 'draft' => null, 'published' => null, 'is_published' => false, 'created_at' => date('c')], $by);
            header('Location: /admin/builder?a=edit&id=' . $id, true, 303);
            exit;

        case 'save':
        case 'publish':
            $d = in_body();
            $p = need_page((string)($d['id'] ?? ''), true);
            if (!is_array($d['project'] ?? null)) json_out(['error' => 'Нет данных страницы'], 400);
            $p['draft'] = ['project' => $d['project'], 'html' => clean_html((string)($d['html'] ?? '')), 'css' => mb_substr((string)($d['css'] ?? ''), 0, 1_000_000)];
            $p['template'] = null;
            $manual = !empty($d['manual']) || $action === 'publish';
            if ($action === 'publish') {
                $p['published'] = ['html' => $p['draft']['html'], 'css' => $p['draft']['css']];
                $p['is_published'] = true;
                $p['published_at'] = date('c');
            }
            $p['dirty'] = $action !== 'publish' && !empty($p['is_published']);
            if ($manual) b_save_page($p, $by);
            else { $p['updated_at'] = date('c'); $p['updated_by'] = $by; b_write_json(B_PAGES . '/' . $p['id'] . '.json', $p); }
            json_out(['ok' => true, 'savedAt' => date('H:i:s'), 'published' => !empty($p['is_published']), 'dirty' => $p['dirty'], 'url' => '/' . $p['slug']]);

        case 'settings':
            $p = need_page((string)($_POST['id'] ?? ''));
            $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 150);
            $slug = strtolower(trim((string)($_POST['slug'] ?? '')));
            if ($title === '') back('a=settings&id=' . $p['id'], 'Укажите название');
            if ($e = b_slug_error($slug, $p['id'])) back('a=settings&id=' . $p['id'], $e);
            $og = trim((string)($_POST['og_image'] ?? ''));
            if ($og !== '' && !preg_match('~^(https://|/uploads/|/img/)~', $og)) back('a=settings&id=' . $p['id'], 'OG-картинка: адрес https://… или из медиатеки');
            if ($og !== '' && $og[0] === '/') $og = site_origin() . $og;
            $oldSlug = $p['slug'];
            $p['title'] = $title;
            $p['slug'] = $slug;
            $p['seo'] = [
                'title' => mb_substr(trim((string)($_POST['seo_title'] ?? '')), 0, 200),
                'description' => mb_substr(trim((string)($_POST['seo_description'] ?? '')), 0, 400),
                'og_title' => mb_substr(trim((string)($_POST['og_title'] ?? '')), 0, 200),
                'og_image' => mb_substr($og, 0, 500),
                'noindex' => !empty($_POST['noindex']),
            ];
            $p['menu'] = !empty($_POST['menu']);
            $p['menu_label'] = mb_substr(trim((string)($_POST['menu_label'] ?? '')), 0, 40);
            $p['menu_order'] = max(0, min(999, (int)($_POST['menu_order'] ?? 100)));
            b_save_page($p, $by);
            // Сменили адрес опубликованной страницы — старый адрес ведёт на новый.
            if ($oldSlug !== $slug && !empty($p['is_published'])) {
                $s = load_settings();
                $s['redirects'] = array_values(array_filter($s['redirects'], fn($r) => rtrim((string)$r['from'], '/') !== '/' . $oldSlug));
                $s['redirects'][] = ['from' => '/' . $oldSlug, 'to' => '/' . $slug, 'code' => 301];
                save_settings($s, $by);
            }
            back('a=settings&id=' . $p['id'], 'Сохранено.' . ($oldSlug !== $slug && !empty($p['is_published']) ? ' Старый адрес /' . $oldSlug . ' перенаправляется на новый.' : ''));

        case 'unpublish':
            $p = need_page((string)($_POST['id'] ?? ''));
            $p['published'] = null;
            $p['is_published'] = false;
            $p['dirty'] = false;
            b_save_page($p, $by);
            back('', 'Страница снята с публикации: на сайте её больше нет, черновик сохранён.');

        case 'duplicate':
            $p = need_page((string)($_POST['id'] ?? ''));
            $n = 2;
            while (b_slug_error($p['slug'] . '-' . $n, '') !== null && $n < 50) $n++;
            $copy = $p;
            $copy['id'] = b_new_id();
            $copy['title'] = $p['title'] . ' (копия)';
            $copy['slug'] = $p['slug'] . '-' . $n;
            $copy['published'] = null;
            $copy['is_published'] = false;
            $copy['menu'] = false;
            $copy['created_at'] = date('c');
            b_save_page($copy, $by);
            back('', 'Создана копия «' . $copy['title'] . '» (черновик).');

        case 'delete':
            $p = need_page((string)($_POST['id'] ?? ''));
            b_delete_page($p['id']);
            back('', 'Страница «' . $p['title'] . '» удалена.');

        case 'restore':
            $p = need_page((string)($_POST['id'] ?? ''));
            $f = basename((string)($_POST['file'] ?? ''));
            $path = B_HISTORY . '/' . $p['id'] . '/' . $f;
            if (!preg_match('/^[0-9-]+[a-f0-9]{6}\.json$/', $f) || !is_file($path)) back('a=history&id=' . $p['id'], 'Версия не найдена');
            $old = json_decode((string)file_get_contents($path), true);
            if (!is_array($old) || !is_array($old['draft'] ?? null)) back('a=history&id=' . $p['id'], 'В этой версии нет содержимого');
            $p['draft'] = $old['draft'];
            $p['template'] = null;
            $p['dirty'] = !empty($p['is_published']);
            b_save_page($p, $by);
            back('a=edit&id=' . $p['id'], 'Версия восстановлена в черновик. Проверьте и нажмите «Опубликовать».');

        case 'upload':
            if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
            $files = $_FILES['files'] ?? null;
            if (!$files) json_out(['error' => 'Нет файла'], 400);
            $names = (array)$files['name'];
            $saved = [];
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
            foreach ($names as $i => $n) {
                $tmp = ((array)$files['tmp_name'])[$i] ?? '';
                $err = ((array)$files['error'])[$i] ?? 1;
                $size = ((array)$files['size'])[$i] ?? 0;
                if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) json_out(['error' => 'Файл не загрузился (возможно, больше лимита хостинга)'], 400);
                if ($size > 10 * 1024 * 1024) json_out(['error' => 'Картинка больше 10 МБ'], 400);
                $mime = $finfo->file($tmp);
                if (!isset($ext[$mime]) || !@getimagesize($tmp)) json_out(['error' => 'Можно загружать только JPG, PNG, WebP, GIF'], 400);
                $base = preg_replace('/[^a-z0-9-]+/', '-', strtolower(pathinfo((string)$n, PATHINFO_FILENAME))) ?: 'img';
                $name = date('Ymd') . '-' . substr(trim($base, '-'), 0, 40) . '-' . bin2hex(random_bytes(3)) . '.' . $ext[$mime];
                move_uploaded_file($tmp, UPLOAD_DIR . '/' . $name);
                @chmod(UPLOAD_DIR . '/' . $name, 0644);
                $saved[] = UPLOAD_URL . '/' . $name;
            }
            json_out(['data' => $saved]);

        case 'asset_delete':
            $d = in_body();
            $name = basename((string)($d['src'] ?? ''));
            if (preg_match('/^[0-9]{8}-[a-z0-9-]+-[a-f0-9]{6}\.(jpg|png|webp|gif)$/', $name)) @unlink(UPLOAD_DIR . '/' . $name);
            json_out(['ok' => true]);

        case 'block_save':
            $d = in_body();
            $label = mb_substr(trim((string)($d['label'] ?? '')), 0, 60);
            if ($label === '' || trim((string)($d['html'] ?? '')) === '') json_out(['error' => 'Нет названия или содержимого'], 400);
            $blocks = b_blocks();
            $blocks = array_values(array_filter($blocks, fn($b) => $b['label'] !== $label));
            $blocks[] = ['id' => 'u' . bin2hex(random_bytes(5)), 'label' => $label, 'html' => clean_html((string)$d['html']), 'css' => mb_substr((string)($d['css'] ?? ''), 0, 200000), 'created' => date('c'), 'by' => $by];
            b_write_json(B_BLOCKS, array_slice($blocks, -100));
            json_out(['ok' => true, 'blocks' => b_blocks()]);

        case 'block_delete':
            $d = in_body();
            b_write_json(B_BLOCKS, array_values(array_filter(b_blocks(), fn($b) => $b['id'] !== ($d['id'] ?? ''))));
            json_out(['ok' => true, 'blocks' => b_blocks()]);
    }
    json_out(['error' => 'unknown action'], 400);
}

// ---------- GET ----------
if ($isPreview) {
    $p = need_page((string)($_GET['id'] ?? ''));
    header('Content-Type: text/html; charset=utf-8');
    $html = b_render($p, is_array($p['draft'] ?? null) ? 'draft' : 'published', true);
    echo $html !== '' ? str_replace('<body>', '<body><div style="position:sticky;top:0;z-index:99;background:#b8935a;color:#1a1408;font:600 13px system-ui;padding:6px 12px;text-align:center">Предпросмотр черновика — посетители его не видят</div>', $html) : 'Страница пустая: откройте редактор и сохраните.';
    exit;
}

if ($action === 'edit') {
    $p = need_page((string)($_GET['id'] ?? ''));
    $shell = b_shell();
    $cfg = [
        'id' => $p['id'], 'title' => $p['title'], 'slug' => $p['slug'], 'template' => $p['template'] ?? null,
        'project' => $p['draft']['project'] ?? null, 'published' => !empty($p['is_published']), 'dirty' => !empty($p['dirty']),
        'csrf' => $_SESSION['csrf'], 'canvasCss' => array_merge($shell['css_links'], ['/builder/site-blocks.css']),
        'assets' => assets_list(), 'blocks' => b_blocks(),
        'messengers' => ['whatsapp' => 'https://wa.me/37379838218', 'telegram' => 'https://t.me/+37379838218', 'email' => 'info@evraziacitytrans.ru'],
    ];
    $flash = $_SESSION['flash'] ?? '';
    unset($_SESSION['flash']);
    $v = fn(string $f) => (string)@filemtime(__DIR__ . '/' . $f);
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>' . h($p['title']) . ' — конструктор</title>'
        . '<link rel="stylesheet" href="/admin/vendor/grapesjs/grapes.min.css?v=' . $v('vendor/grapesjs/grapes.min.css') . '">'
        . '<link rel="stylesheet" href="/admin/builder-editor.css?v=' . $v('builder-editor.css') . '">'
        . '</head><body class="vb-editor">'
        . '<div class="vb-bar">'
        . '<a class="vb-back" href="/admin/builder" title="Все страницы">←</a>'
        . '<div class="vb-title"><b>' . h($p['title']) . '</b><a href="/' . h($p['slug']) . '" target="_blank" rel="noopener">/' . h($p['slug']) . '</a></div>'
        . '<span id="vb-status" class="vb-status"></span>'
        . '<div class="vb-devices" role="group" aria-label="Вид"><button data-device="desktop" class="on" title="Компьютер">🖥</button><button data-device="tablet" title="Планшет">▭</button><button data-device="mobile" title="Телефон">📱</button></div>'
        . '<div class="vb-actions"><button id="vb-undo" title="Отменить (Ctrl+Z)">↶</button><button id="vb-redo" title="Повторить (Ctrl+Shift+Z)">↷</button>'
        . '<a class="vb-btn ghost" href="/admin/builder?a=settings&id=' . h($p['id']) . '">Настройки и SEO</a>'
        . '<a class="vb-btn ghost" href="/admin/builder?a=history&id=' . h($p['id']) . '">История</a>'
        . '<button id="vb-preview" class="vb-btn ghost">Предпросмотр</button>'
        . '<button id="vb-save" class="vb-btn ghost">Сохранить</button>'
        . '<button id="vb-publish" class="vb-btn gold">Опубликовать</button></div>'
        . '</div>'
        . ($flash !== '' ? '<div class="vb-flash">' . h($flash) . '</div>' : '')
        . '<div id="gjs"></div>'
        . '<script>window.VB=' . json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>'
        . '<script src="/admin/vendor/grapesjs/grapes.min.js?v=' . $v('vendor/grapesjs/grapes.min.js') . '"></script>'
        . '<script src="/admin/vendor/grapesjs/ru.js?v=' . $v('vendor/grapesjs/ru.js') . '"></script>'
        . '<script src="/admin/builder-blocks.js?v=' . $v('builder-blocks.js') . '"></script>'
        . '<script src="/admin/builder-editor.js?v=' . $v('builder-editor.js') . '"></script>'
        . '</body></html>';
    exit;
}

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
layout_start('pages', $flash);

if ($action === 'settings') {
    $p = need_page((string)($_GET['id'] ?? ''));
    $seo = $p['seo'] ?? [];
    echo '<p><a href="/admin/builder">← Все страницы</a> · <a href="/admin/builder?a=edit&id=' . h($p['id']) . '">Открыть редактор</a></p><h1>Настройки: ' . h($p['title']) . '</h1>';
    echo '<form method="post" action="/admin/builder?a=settings">' . csrf() . '<input type="hidden" name="id" value="' . h($p['id']) . '">';
    echo '<fieldset><legend>Страница</legend>';
    echo '<label>Название (для админки и по умолчанию для title)<input name="title" maxlength="150" required value="' . h($p['title']) . '"></label>';
    echo '<label>Адрес: ' . h(site_origin()) . '/<input name="slug" maxlength="80" required pattern="[a-z0-9-]+" value="' . h($p['slug']) . '"></label>';
    echo '</fieldset><fieldset><legend>SEO</legend>';
    echo '<label>Title (~60 символов)<input name="seo_title" maxlength="200" value="' . h($seo['title'] ?? '') . '" placeholder="' . h($p['title']) . '"></label>';
    echo '<label>Meta description (~160 символов)<textarea name="seo_description" rows="3" maxlength="400">' . h($seo['description'] ?? '') . '</textarea></label>';
    echo '<label>OG / соцсети: заголовок<input name="og_title" maxlength="200" value="' . h($seo['og_title'] ?? '') . '"></label>';
    echo '<label>OG-картинка (1200×630): https://… или /uploads/… из медиатеки<input name="og_image" maxlength="500" value="' . h($seo['og_image'] ?? '') . '"></label>';
    echo '<label class="check"><input type="checkbox" name="noindex" value="1"' . (!empty($seo['noindex']) ? ' checked' : '') . '> Закрыть от индексации (noindex) и не включать в sitemap.xml</label>';
    echo '</fieldset><fieldset><legend>Меню</legend>';
    echo '<label class="check"><input type="checkbox" name="menu" value="1"' . (!empty($p['menu']) ? ' checked' : '') . '> Показывать в меню шапки (на страницах конструктора)</label>';
    echo '<label>Текст пункта меню<input name="menu_label" maxlength="40" value="' . h($p['menu_label'] ?? '') . '" placeholder="' . h($p['title']) . '"></label>';
    echo '<label>Порядок (меньше — левее)<input type="number" name="menu_order" min="0" max="999" value="' . (int)($p['menu_order'] ?? 100) . '"></label>';
    echo '</fieldset><button class="btn">Сохранить</button></form>';
} elseif ($action === 'history') {
    $p = need_page((string)($_GET['id'] ?? ''));
    echo '<p><a href="/admin/builder?a=edit&id=' . h($p['id']) . '">← В редактор</a></p><h1>История: ' . h($p['title']) . '</h1><p class="muted">Версия сохраняется при каждом «Сохранить», «Опубликовать» и изменении настроек. Хранятся последние ' . B_HISTORY_KEEP . '. Восстановленная версия попадает в черновик.</p>';
    echo '<table><tr><th>Когда</th><th>Кто</th><th>Состояние</th><th></th></tr>';
    $files = glob(B_HISTORY . '/' . $p['id'] . '/*.json') ?: [];
    rsort($files);
    foreach ($files as $f) {
        $d = json_decode((string)file_get_contents($f), true) ?: [];
        echo '<tr><td>' . h(str_replace('T', ' ', substr((string)($d['updated_at'] ?? ''), 0, 19))) . '</td><td>' . h($d['updated_by'] ?? '—') . '</td><td>' . (!empty($d['is_published']) ? 'опубликована' : 'черновик') . '</td><td>'
            . (is_array($d['draft'] ?? null) ? '<form method="post" action="/admin/builder?a=restore" onsubmit="return confirm(\'Восстановить эту версию в черновик?\')">' . csrf() . '<input type="hidden" name="id" value="' . h($p['id']) . '"><input type="hidden" name="file" value="' . h(basename($f)) . '"><button class="btn sm ghost">Восстановить</button></form>' : '<span class="muted">пусто</span>')
            . '</td></tr>';
    }
    if (!$files) echo '<tr><td colspan="4" class="muted">Пока пусто.</td></tr>';
    echo '</table>';
} else {
    $pages = b_pages();
    echo '<h1>Страницы</h1><p class="muted">Здесь создаются новые страницы в визуальном конструкторе: блоки перетаскиваются мышкой, текст правится прямо на странице. Шапка, подвал, счётчики и свой код подставляются автоматически. Главная и страницы городов правятся в разделе SEO.</p>';
    echo '<table><tr><th>Страница</th><th>Адрес</th><th>Состояние</th><th>Изменена</th><th></th></tr>';
    foreach ($pages as $p) {
        $st = !empty($p['is_published']) ? (!empty($p['dirty']) ? '<span class="tag warn">опубликована, есть неопубликованные правки</span>' : '<span class="tag">опубликована</span>') : '<span class="tag warn">черновик</span>';
        $id = h($p['id']);
        echo '<tr><td><a href="/admin/builder?a=edit&id=' . $id . '"><b>' . h($p['title']) . '</b></a>' . (!empty($p['menu']) ? ' <span class="muted">в меню</span>' : '') . '</td>'
            . '<td>' . (!empty($p['is_published']) ? '<a href="/' . h($p['slug']) . '" target="_blank" rel="noopener">/' . h($p['slug']) . '</a>' : '/' . h($p['slug'])) . '</td><td>' . $st . '</td>'
            . '<td class="muted">' . h(str_replace('T', ' ', substr((string)($p['updated_at'] ?? ''), 0, 16))) . '</td><td style="white-space:nowrap">'
            . '<a class="btn sm" href="/admin/builder?a=edit&id=' . $id . '">Редактировать</a> '
            . '<a class="btn sm ghost" href="/admin/builder?a=settings&id=' . $id . '">SEO</a> '
            . '<form method="post" action="/admin/builder?a=duplicate" style="display:inline">' . csrf() . '<input type="hidden" name="id" value="' . $id . '"><button class="btn sm ghost">Копия</button></form> '
            . (!empty($p['is_published']) ? '<form method="post" action="/admin/builder?a=unpublish" style="display:inline" onsubmit="return confirm(\'Снять страницу с сайта? Черновик останется.\')">' . csrf() . '<input type="hidden" name="id" value="' . $id . '"><button class="btn sm ghost">Снять</button></form> ' : '')
            . '<form method="post" action="/admin/builder?a=delete" style="display:inline" onsubmit="return confirm(\'Удалить страницу «' . h(addslashes($p['title'])) . '» навсегда?\')">' . csrf() . '<input type="hidden" name="id" value="' . $id . '"><button class="btn sm ghost">Удалить</button></form>'
            . '</td></tr>';
    }
    if (!$pages) echo '<tr><td colspan="5" class="muted">Страниц пока нет — создайте первую ниже.</td></tr>';
    echo '</table>';
    echo '<form method="post" action="/admin/builder?a=create" class="newpage">' . csrf() . '<h2>Новая страница</h2><div class="grid">';
    echo '<label>Название<input name="title" maxlength="150" required placeholder="Аренда минивэна в Стамбуле"></label>';
    echo '<label>Адрес (латиница, цифры, дефис)<input name="slug" maxlength="80" required pattern="[a-z0-9-]+" placeholder="arenda-miniven-stambul"></label>';
    echo '<label>Шаблон<select name="template"><option value="landing">Посадочная: первый экран, преимущества, машины, шаги, FAQ, заявка</option><option value="text">Текстовая: заголовок и статья</option><option value="blank">Пустая</option></select></label>';
    echo '</div><button class="btn">Создать и открыть редактор</button></form>';
    echo '<script>(function(){var t=document.querySelector(".newpage [name=title]"),s=document.querySelector(".newpage [name=slug]"),touched=false;s.addEventListener("input",function(){touched=true});'
        . 'var m={"а":"a","б":"b","в":"v","г":"g","д":"d","е":"e","ё":"e","ж":"zh","з":"z","и":"i","й":"y","к":"k","л":"l","м":"m","н":"n","о":"o","п":"p","р":"r","с":"s","т":"t","у":"u","ф":"f","х":"kh","ц":"ts","ч":"ch","ш":"sh","щ":"shch","ъ":"","ы":"y","ь":"","э":"e","ю":"yu","я":"ya"};'
        . 't.addEventListener("input",function(){if(touched)return;s.value=t.value.toLowerCase().split("").map(function(c){return m[c]!==undefined?m[c]:c}).join("").replace(/[^a-z0-9]+/g,"-").replace(/^-+|-+$/g,"").slice(0,80)});})();</script>';
}
layout_end();
