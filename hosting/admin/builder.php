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
            if ($title === '') back('a=new', 'Укажите название страницы');
            if ($e = b_slug_error($slug, '')) back('a=new', $e);
            $id = b_new_id();
            b_save_page(['id' => $id, 'title' => $title, 'slug' => $slug, 'template' => $tpl, 'seo' => ['title' => '', 'description' => '', 'og_image' => '', 'noindex' => false],
                'menu' => false, 'menu_label' => '', 'menu_order' => 100, 'draft' => null, 'published' => null, 'is_published' => false, 'created_at' => date('c')], $by);
            header('Location: /admin/builder?a=edit&id=' . $id, true, 303);
            exit;

        case 'import':
            // Основная страница сайта → копия в конструкторе. Пока копия не опубликована, на сайте прежняя страница.
            $slug = (string)($_POST['slug'] ?? '');
            if (!in_array($slug, site_pages(), true)) back('', 'Страница не найдена');
            if ($ex = b_override_for($slug)) { header('Location: /admin/builder?a=edit&id=' . $ex['id'], true, 303); exit; }
            $html = (string)file_get_contents(SITE_ROOT . "/$slug.html");
            $def = page_defaults($html);
            $cur = load_settings()['pages'][$slug] ?? [];
            $id = b_new_id();
            b_save_page(['id' => $id, 'title' => $slug === 'index' ? 'Главная' : ($def['title'] ?: $slug), 'slug' => $slug, 'override' => true, 'template' => null,
                'import_html' => b_import_static($slug),
                'seo' => ['title' => $cur['title'] ?? $def['title'], 'description' => $cur['description'] ?? $def['description'], 'og_title' => $cur['og_title'] ?? $def['og_title'],
                    'og_image' => $cur['og_image'] ?? $def['og_image'], 'noindex' => !empty($cur['noindex'])],
                'menu' => false, 'menu_label' => '', 'menu_order' => 100, 'draft' => null, 'published' => null, 'is_published' => false, 'created_at' => date('c')], $by);
            $_SESSION['flash'] = 'Страница перенесена в конструктор. На сайте пока старая версия — она заменится после «Опубликовать».';
            header('Location: /admin/builder?a=edit&id=' . $id, true, 303);
            exit;

        case 'save':
        case 'publish':
            $d = in_body();
            $p = need_page((string)($d['id'] ?? ''), true);
            if (!is_array($d['project'] ?? null)) json_out(['error' => 'Нет данных страницы'], 400);
            $p['draft'] = ['project' => $d['project'], 'html' => clean_html((string)($d['html'] ?? '')), 'css' => mb_substr((string)($d['css'] ?? ''), 0, 1_000_000)];
            $p['template'] = null;
            unset($p['import_html']);
            $manual = !empty($d['manual']) || $action === 'publish';
            if ($action === 'publish') {
                $p['published'] = ['html' => $p['draft']['html'], 'css' => $p['draft']['css']];
                $p['is_published'] = true;
                $p['published_at'] = date('c');
            }
            $p['dirty'] = $action !== 'publish' && !empty($p['is_published']);
            if ($manual) b_save_page($p, $by);
            else { $p['updated_at'] = date('c'); $p['updated_by'] = $by; b_write_json(B_PAGES . '/' . $p['id'] . '.json', $p); }
            json_out(['ok' => true, 'savedAt' => date('H:i:s'), 'published' => !empty($p['is_published']), 'dirty' => $p['dirty'], 'url' => b_url_path($p)]);

        case 'settings':
            $p = need_page((string)($_POST['id'] ?? ''));
            $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 150);
            $slug = !empty($p['override']) ? $p['slug'] : strtolower(trim((string)($_POST['slug'] ?? '')));
            if ($title === '') back('a=settings&id=' . $p['id'], 'Укажите название');
            if (empty($p['override']) && ($e = b_slug_error($slug, $p['id']))) back('a=settings&id=' . $p['id'], $e);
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
            back('', !empty($p['override']) ? 'Версия из конструктора снята: на сайте снова прежняя страница. Черновик сохранён.' : 'Страница снята с публикации: на сайте её больше нет, черновик сохранён.');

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
            $copy['override'] = false;
            $copy['created_at'] = date('c');
            b_save_page($copy, $by);
            back('', 'Создана копия «' . $copy['title'] . '» (черновик).');

        case 'delete':
            $p = need_page((string)($_POST['id'] ?? ''));
            b_delete_page($p['id']);
            back('', !empty($p['override']) ? 'Версия из конструктора удалена, на сайте прежняя страница.' : 'Страница «' . $p['title'] . '» удалена.');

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
                $base = mb_strtolower(pathinfo((string)$n, PATHINFO_FILENAME));
                $base = strtr($base, ['а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'kh','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'shch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya']);
                $base = substr(trim((string)preg_replace('/[^a-z0-9]+/', '-', $base), '-'), 0, 40) ?: 'img';
                $name = date('Ymd') . '-' . $base . '-' . bin2hex(random_bytes(3)) . '.' . $ext[$mime];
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

        case 'media_delete':
            $name = basename((string)($_POST['file'] ?? ''));
            if (preg_match('/^[0-9]{8}-[a-z0-9-]+-[a-f0-9]{6}\.(jpg|png|webp|gif)$/', $name)) @unlink(UPLOAD_DIR . '/' . $name);
            back('a=media', 'Файл удалён.');

        case 'menus_save':
            foreach (b_pages() as $bp) {
                if (!empty($bp['override'])) continue;
                $full = b_page($bp['id']);
                if (!$full) continue;
                $new = [!empty($_POST['menu'][$bp['id']]), mb_substr(trim((string)($_POST['label'][$bp['id']] ?? '')), 0, 40), max(0, min(999, (int)($_POST['order'][$bp['id']] ?? 100)))];
                if ($new === [!empty($full['menu']), (string)($full['menu_label'] ?? ''), (int)($full['menu_order'] ?? 100)]) continue;
                [$full['menu'], $full['menu_label'], $full['menu_order']] = $new;
                b_save_page($full, $by);
            }
            back('a=menus', 'Меню сохранено.');

        case 'block_delete_form':
            b_write_json(B_BLOCKS, array_values(array_filter(b_blocks(), fn($b) => $b['id'] !== ($_POST['id'] ?? ''))));
            back('a=blocks', 'Блок удалён.');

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
        'project' => $p['draft']['project'] ?? null, 'importHtml' => $p['import_html'] ?? null, 'published' => !empty($p['is_published']), 'dirty' => !empty($p['dirty']),
        'csrf' => $_SESSION['csrf'], 'canvasCss' => array_merge($shell['css_links'], ['/builder/site-blocks.css']),
        'assets' => assets_list(), 'blocks' => b_blocks(),
        'messengers' => ['whatsapp' => 'https://wa.me/37379838218', 'telegram' => 'https://t.me/+37379838218', 'email' => 'info@evraziacitytrans.ru'],
    ];
    $flash = $_SESSION['flash'] ?? '';
    unset($_SESSION['flash']);
    $v = fn(string $f) => (string)@filemtime(__DIR__ . '/' . $f);
    $ic = fn(string $d) => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>' . h($p['title']) . ' — конструктор</title>'
        . '<link rel="stylesheet" href="/admin/vendor/grapesjs/grapes.min.css?v=' . $v('vendor/grapesjs/grapes.min.css') . '">'
        . '<link rel="stylesheet" href="/admin/builder-editor.css?v=' . $v('builder-editor.css') . '">'
        . '</head><body class="vb-editor">'
        . '<div class="bx-top">'
        . '<div class="bx-left">'
        . '<a class="bx-ico" href="/admin/builder" title="Выйти в админку">' . $ic('<path d="M15 18l-6-6 6-6"/>') . '</a>'
        . '<button class="bx-ico on" data-panel="elements" title="Элементы">' . $ic('<path d="M12 5v14M5 12h14"/>') . '</button>'
        . '<button class="bx-ico" data-panel="structure" title="Структура">' . $ic('<path d="M4 6h16M8 12h12M12 18h8"/>') . '</button>'
        . '<button class="bx-ico" id="bx-myblocks" title="Мои блоки">' . $ic('<path d="M12 3l2.6 5.6 6 .7-4.5 4.1 1.2 6L12 16.5 6.7 19.4l1.2-6L3.4 9.3l6-.7z"/>') . '</button>'
        . '<a class="bx-ico" href="/admin/builder?a=settings&id=' . h($p['id']) . '" title="Настройки страницы и SEO">' . $ic('<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z"/>') . '</a>'
        . '</div>'
        . '<div class="bx-center"><div class="vb-title"><b>' . h($p['title']) . '</b><a href="' . h(b_url_path($p)) . '" target="_blank" rel="noopener">' . h(b_url_path($p)) . '</a></div>'
        . '<div class="vb-devices" role="group" aria-label="Вид">'
        . '<button data-device="desktop" class="on" title="Компьютер">' . $ic('<rect x="3" y="4" width="18" height="12" rx="1"/><path d="M8 20h8M12 16v4"/>') . '</button>'
        . '<button data-device="tablet" title="Планшет">' . $ic('<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M11 18h2"/>') . '</button>'
        . '<button data-device="mobile" title="Телефон">' . $ic('<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 18h2"/>') . '</button></div></div>'
        . '<div class="bx-right"><span id="vb-status" class="vb-status"></span>'
        . '<button class="bx-ico" id="vb-undo" title="Отменить (Ctrl+Z)">' . $ic('<path d="M9 14L4 9l5-5"/><path d="M4 9h11a5 5 0 010 10h-3"/>') . '</button>'
        . '<button class="bx-ico" id="vb-redo" title="Повторить (Ctrl+Shift+Z)">' . $ic('<path d="M15 14l5-5-5-5"/><path d="M20 9H9a5 5 0 000 10h3"/>') . '</button>'
        . '<button class="bx-ico" id="bx-outline" title="Показать границы элементов">' . $ic('<rect x="3" y="3" width="18" height="18" rx="1" stroke-dasharray="3 3"/>') . '</button>'
        . '<button class="bx-ico" id="bx-code" title="Код страницы">' . $ic('<path d="M8 6l-6 6 6 6M16 6l6 6-6 6"/>') . '</button>'
        . '<a class="bx-ico" href="/admin/builder?a=history&id=' . h($p['id']) . '" title="История версий">' . $ic('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>') . '</a>'
        . '<button class="bx-ico" id="vb-preview" title="Предпросмотр">' . $ic('<path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/>') . '</button>'
        . '<button id="vb-save" class="bx-btn">Сохранить</button>'
        . '<button id="vb-publish" class="bx-btn bx-primary">Опубликовать</button></div>'
        . '</div>'
        . ($flash !== '' ? '<div class="vb-flash">' . h($flash) . '</div>' : '')
        . '<div class="bx-main">'
        . '<aside class="bx-panel bx-panel-left">'
        . '<div class="bx-pane" id="bx-elements"><div class="bx-pane-head">Элементы</div><div class="bx-search"><input type="search" id="bx-search" placeholder="Поиск элементов…"></div><div id="bx-blocks"></div></div>'
        . '<div class="bx-pane" id="bx-settings" hidden><div class="bx-pane-head"><span id="bx-el-name">Элемент</span><button class="bx-x" id="bx-close" title="Закрыть">×</button></div>'
        . '<div class="bx-tabs"><button class="on" data-tab="content">Контент</button><button data-tab="style">Стиль</button></div>'
        . '<div class="bx-tab" id="bx-tab-content"><div id="bx-traits"></div><p class="bx-hint">Текст правится двойным кликом прямо на странице. Картинка меняется двойным кликом по ней.</p></div>'
        . '<div class="bx-tab" id="bx-tab-style" hidden><div id="bx-styles"></div></div></div>'
        . '</aside>'
        . '<div id="gjs"></div>'
        . '<aside class="bx-panel bx-panel-right" id="bx-structure" hidden><div class="bx-pane-head">Структура</div><div id="bx-layers"></div></aside>'
        . '</div>'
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
$view = in_array($action, ['new', 'media', 'menus', 'blocks'], true) ? $action : 'pages';
layout_start($view, $flash);

if ($action === 'settings') {
    $p = need_page((string)($_GET['id'] ?? ''));
    $seo = $p['seo'] ?? [];
    echo '<h1>Свойства страницы «' . h($p['title']) . '» <a class="page-title-action" href="/admin/builder?a=edit&id=' . h($p['id']) . '">Открыть в конструкторе</a></h1><p><a href="/admin/builder">← Все страницы</a></p>';
    echo '<form method="post" action="/admin/builder?a=settings">' . csrf() . '<input type="hidden" name="id" value="' . h($p['id']) . '">';
    echo '<fieldset><legend>Страница</legend>';
    echo '<label>Название (для админки и по умолчанию для title)<input name="title" maxlength="150" required value="' . h($p['title']) . '"></label>';
    if (!empty($p['override'])) echo '<p class="muted">Адрес: ' . h(site_origin() . b_url_path($p)) . ' — это основная страница сайта, адрес не меняется.</p><input type="hidden" name="slug" value="' . h($p['slug']) . '">';
    else echo '<label>Адрес: ' . h(site_origin()) . '/<input name="slug" maxlength="80" required pattern="[a-z0-9-]+" value="' . h($p['slug']) . '"></label>';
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
} elseif ($action === 'new') {
    echo '<h1>Добавить страницу</h1>';
    echo '<form method="post" action="/admin/builder?a=create" class="newpage grid-box" style="max-width:640px">' . csrf();
    echo '<label>Заголовок<input name="title" maxlength="150" required placeholder="Аренда минивэна в Стамбуле" autofocus></label>';
    echo '<label>Адрес: ' . h(site_origin()) . '/<input name="slug" maxlength="80" required pattern="[a-z0-9-]+" placeholder="arenda-miniven-stambul"></label>';
    echo '<label>Шаблон<select name="template"><option value="landing">Посадочная: первый экран, преимущества, машины, шаги, FAQ, заявка</option><option value="text">Текстовая: заголовок и статья</option><option value="blank">Пустая</option></select></label>';
    echo '<button class="btn">Создать и открыть конструктор</button></form>';
    echo '<script>(function(){var t=document.querySelector(".newpage [name=title]"),s=document.querySelector(".newpage [name=slug]"),touched=false;s.addEventListener("input",function(){touched=true});'
        . 'var m={"а":"a","б":"b","в":"v","г":"g","д":"d","е":"e","ё":"e","ж":"zh","з":"z","и":"i","й":"y","к":"k","л":"l","м":"m","н":"n","о":"o","п":"p","р":"r","с":"s","т":"t","у":"u","ф":"f","х":"kh","ц":"ts","ч":"ch","ш":"sh","щ":"shch","ъ":"","ы":"y","ь":"","э":"e","ю":"yu","я":"ya"};'
        . 't.addEventListener("input",function(){if(touched)return;s.value=t.value.toLowerCase().split("").map(function(c){return m[c]!==undefined?m[c]:c}).join("").replace(/[^a-z0-9]+/g,"-").replace(/^-+|-+$/g,"").slice(0,80)});})();</script>';
} elseif ($action === 'media') {
    $files = [];
    foreach (glob(UPLOAD_DIR . '/*.{jpg,jpeg,png,webp,gif}', GLOB_BRACE) ?: [] as $f) $files[] = $f;
    usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));
    echo '<h1>Медиатека <label class="page-title-action" style="cursor:pointer;margin:0;font-weight:400">Добавить файл<input type="file" id="mupload" accept="image/jpeg,image/png,image/webp,image/gif" multiple hidden></label></h1>';
    echo '<p class="muted">Картинки для страниц конструктора: JPG, PNG, WebP, GIF до 10 МБ. В редакторе они доступны через двойной клик по картинке.</p><p id="mmsg" class="muted"></p><div class="media-grid">';
    foreach ($files as $f) {
        $n = basename($f);
        $sz = getimagesize($f) ?: [0, 0];
        echo '<div class="media-item"><a href="' . h(UPLOAD_URL . '/' . $n) . '" target="_blank" rel="noopener"><img src="' . h(UPLOAD_URL . '/' . $n) . '" alt="" loading="lazy"></a>'
            . h($n) . '<br><span class="muted">' . (int)$sz[0] . '×' . (int)$sz[1] . ', ' . round(filesize($f) / 1024) . ' КБ</span><br>'
            . '<form method="post" action="/admin/builder?a=media_delete" onsubmit="return confirm(\'Удалить файл навсегда? На страницах, где он стоит, картинка пропадёт.\')">' . csrf() . '<input type="hidden" name="file" value="' . h($n) . '"><button class="linkbtn delete">Удалить навсегда</button></form></div>';
    }
    echo '</div>' . ($files ? '' : '<p class="muted">Файлов пока нет.</p>');
    echo '<script>document.getElementById("mupload").addEventListener("change",function(){var fd=new FormData();for(var i=0;i<this.files.length;i++)fd.append("files[]",this.files[i]);var m=document.getElementById("mmsg");m.textContent="Загружаю…";'
        . 'fetch("/admin/builder?a=upload",{method:"POST",body:fd,headers:{"X-CSRF-Token":' . json_encode($_SESSION['csrf']) . '}}).then(function(r){return r.json().then(function(d){if(!r.ok)throw new Error(d.error||"Ошибка");location.reload();})}).catch(function(e){m.textContent=e.message;});});</script>';
} elseif ($action === 'menus') {
    $own = array_values(array_filter(b_pages(), fn($x) => empty($x['override'])));
    echo '<h1>Меню</h1><p class="muted">Пункты главного меню в шапке страниц конструктора. На главной и страницах городов меню собрано в коде сайта.</p>';
    echo '<form method="post" action="/admin/builder?a=menus_save">' . csrf() . '<table class="wp-list-table"><tr><th style="width:60px">В меню</th><th>Страница</th><th>Текст пункта</th><th style="width:110px">Порядок</th></tr>';
    foreach ($own as $p) {
        echo '<tr><td><input type="checkbox" name="menu[' . h($p['id']) . ']" value="1"' . (!empty($p['menu']) ? ' checked' : '') . ' style="width:auto;min-height:0"></td>'
            . '<td><b>' . h($p['title']) . '</b><br><span class="muted">' . h(b_url_path($p)) . (empty($p['is_published']) ? ' — черновик, в меню не появится' : '') . '</span></td>'
            . '<td><input name="label[' . h($p['id']) . ']" maxlength="40" value="' . h($p['menu_label'] ?? '') . '" placeholder="' . h($p['title']) . '"></td>'
            . '<td><input type="number" name="order[' . h($p['id']) . ']" min="0" max="999" value="' . (int)($p['menu_order'] ?? 100) . '"></td></tr>';
    }
    if (!$own) echo '<tr><td colspan="4" class="muted">Нет страниц, созданных в конструкторе.</td></tr>';
    echo '</table><button class="btn">Сохранить меню</button></form>';
} elseif ($action === 'blocks') {
    $blocks = b_blocks();
    echo '<h1>Мои блоки</h1><p class="muted">Блоки, сохранённые кнопкой ★ в конструкторе. Они доступны на всех страницах в разделе «Мои блоки».</p>';
    echo '<table class="wp-list-table"><tr><th>Название</th><th class="hide-mobile">Сохранил</th><th>Дата</th></tr>';
    foreach ($blocks as $b) {
        echo '<tr><td class="title"><strong>' . h($b['label']) . '</strong><div class="row-actions"><span><form method="post" action="/admin/builder?a=block_delete_form" onsubmit="return confirm(\'Удалить блок?\')">' . csrf() . '<input type="hidden" name="id" value="' . h($b['id']) . '"><button class="linkbtn delete">Удалить</button></form></span></div></td>'
            . '<td class="hide-mobile">' . h($b['by'] ?? '—') . '</td><td>' . h(str_replace('T', ' ', substr((string)($b['created'] ?? ''), 0, 16))) . '</td></tr>';
    }
    if (!$blocks) echo '<tr><td colspan="3" class="muted">Своих блоков пока нет.</td></tr>';
    echo '</table>';
} else {
    $pages = b_pages();
    $byslug = [];
    foreach ($pages as $p) if (!empty($p['override'])) $byslug[$p['slug']] = $p;
    // Единый список: основные страницы сайта + созданные в конструкторе.
    $rows = [];
    foreach (site_pages() as $slug) {
        if (isset($byslug[$slug])) { $rows[] = ['type' => 'builder', 'p' => $byslug[$slug], 'main' => true]; continue; }
        $f = SITE_ROOT . "/$slug.html";
        $def = page_defaults((string)file_get_contents($f));
        $rows[] = ['type' => 'static', 'slug' => $slug, 'title' => $slug === 'index' ? 'Главная' : ($def['title'] ?: $slug), 'date' => date('Y-m-d H:i', (int)filemtime($f)), 'published' => true];
    }
    foreach ($pages as $p) if (empty($p['override'])) $rows[] = ['type' => 'builder', 'p' => $p, 'main' => false];
    $isPub = fn($r) => $r['type'] === 'static' || !empty($r['p']['is_published']) || !empty($r['main']);
    $filter = in_array($_GET['status'] ?? '', ['publish', 'draft'], true) ? $_GET['status'] : 'all';
    $q = mb_strtolower(trim((string)($_GET['s'] ?? '')));
    $cnt = ['all' => count($rows), 'publish' => count(array_filter($rows, $isPub)), 'draft' => count(array_filter($rows, fn($r) => !$isPub($r)))];
    $rows = array_filter($rows, function ($r) use ($filter, $isPub, $q) {
        if ($filter === 'publish' && !$isPub($r)) return false;
        if ($filter === 'draft' && $isPub($r)) return false;
        if ($q !== '') { $t = $r['type'] === 'static' ? $r['title'] . ' ' . $r['slug'] : $r['p']['title'] . ' ' . $r['p']['slug']; if (!str_contains(mb_strtolower($t), $q)) return false; }
        return true;
    });
    echo '<h1>Страницы <a class="page-title-action" href="/admin/builder?a=new">Добавить новую</a></h1>';
    echo '<div class="tablenav"><ul class="subsubsub">';
    foreach (['all' => 'Все', 'publish' => 'Опубликованные', 'draft' => 'Черновики'] as $k => $l) echo '<li><a href="/admin/builder' . ($k === 'all' ? '' : '?status=' . $k) . '"' . ($filter === $k ? ' class="current"' : '') . '>' . $l . ' <span class="count">(' . $cnt[$k] . ')</span></a></li>';
    echo '</ul><form class="search-box" method="get" action="/admin/builder">' . ($filter !== 'all' ? '<input type="hidden" name="status" value="' . h($filter) . '">' : '') . '<input type="search" name="s" value="' . h($q) . '" aria-label="Поиск страниц"><button class="btn ghost">Найти страницы</button></form></div>';
    echo '<table class="wp-list-table"><tr><th>Заголовок</th><th class="hide-mobile">Адрес</th><th class="hide-mobile">Автор</th><th>Дата</th></tr>';
    $act = function (string $action, string $field, string $val, string $label, string $confirm = '', bool $danger = false): string {
        return '<span><form method="post" action="/admin/builder?a=' . $action . '"' . ($confirm !== '' ? ' onsubmit="return confirm(' . h(json_encode($confirm, JSON_UNESCAPED_UNICODE)) . ')"' : '') . '>' . csrf()
            . '<input type="hidden" name="' . $field . '" value="' . h($val) . '"><button class="linkbtn' . ($danger ? ' delete' : '') . '">' . $label . '</button></form></span>';
    };
    foreach ($rows as $r) {
        if ($r['type'] === 'static') {
            echo '<tr><td class="title"><strong><a href="' . h(page_path($r['slug'])) . '" target="_blank" rel="noopener">' . h($r['title']) . '</a></strong> — <span class="state">Основная страница</span>'
                . '<div class="row-actions">' . $act('import', 'slug', $r['slug'], 'Изменить в конструкторе') . '<span><a href="/admin/?a=seo&p=' . h($r['slug']) . '">SEO</a></span><span><a href="' . h(page_path($r['slug'])) . '" target="_blank" rel="noopener">Просмотреть</a></span></div></td>'
                . '<td class="hide-mobile">' . h(page_path($r['slug'])) . '</td><td class="hide-mobile">—</td><td>Опубликовано<br>' . h($r['date']) . '</td></tr>';
            continue;
        }
        $p = $r['p'];
        $id = $p['id'];
        $path = b_url_path($p);
        $state = !empty($p['is_published']) ? (!empty($p['dirty']) ? 'Есть неопубликованные правки' : '') : (!empty($p['override']) ? 'Черновик в конструкторе, на сайте прежняя версия' : 'Черновик');
        $acts = '<span><a href="/admin/builder?a=edit&id=' . h($id) . '">Изменить</a></span><span><a href="/admin/builder?a=settings&id=' . h($id) . '">Свойства и SEO</a></span>'
            . '<span><a href="/admin/builder?a=history&id=' . h($id) . '">История</a></span>'
            . $act('duplicate', 'id', $id, 'Копировать')
            . (!empty($p['is_published']) ? $act('unpublish', 'id', $id, !empty($p['override']) ? 'Вернуть прежнюю' : 'Снять с публикации', !empty($p['override']) ? 'Вернуть на сайт прежнюю версию страницы?' : 'Снять страницу с сайта? Черновик останется.') : '')
            . $act('delete', 'id', $id, !empty($p['override']) ? 'Удалить версию конструктора' : 'Удалить', !empty($p['override']) ? 'Удалить версию из конструктора? На сайте останется прежняя страница.' : 'Удалить страницу «' . $p['title'] . '» навсегда?', true)
            . '<span><a href="' . (!empty($p['is_published']) || !empty($p['override']) ? h($path) : '/admin/builder?a=preview&id=' . h($id)) . '" target="_blank" rel="noopener">' . (!empty($p['is_published']) ? 'Просмотреть' : 'Предпросмотр') . '</a></span>';
        echo '<tr><td class="title"><strong><a href="/admin/builder?a=edit&id=' . h($id) . '">' . h($p['title']) . '</a></strong>' . ($state !== '' ? ' — <span class="state">' . h($state) . '</span>' : '') . (!empty($p['override']) ? ' — <span class="state">Основная страница</span>' : '') . (!empty($p['menu']) ? ' <span class="muted">· в меню</span>' : '')
            . '<div class="row-actions">' . $acts . '</div></td>'
            . '<td class="hide-mobile">' . h($path) . '</td><td class="hide-mobile">' . h($p['updated_by'] ?? '—') . '</td>'
            . '<td>' . (!empty($p['is_published']) ? 'Опубликовано<br>' . h(str_replace('T', ' ', substr((string)($p['published_at'] ?? ''), 0, 16))) : 'Изменено<br>' . h(str_replace('T', ' ', substr((string)($p['updated_at'] ?? ''), 0, 16)))) . '</td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="4" class="muted">Страницы не найдены.</td></tr>';
    echo '</table>';
}
layout_end();
