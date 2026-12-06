<?php
// Админка маркетолога: SEO страниц, счётчики (Метрика, GA4, GTM, Meta, VK), свой код, редиректы, история.
declare(strict_types=1);
require __DIR__ . '/../_lib/site.php';

const USERS_FILE = DATA_DIR . '/users.json';
const ATTEMPTS_FILE = DATA_DIR . '/attempts.json';
const SETUP_TOKEN_FILE = DATA_DIR . '/setup_token.txt';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0750, true);
session_name('ECT_ADMIN');
session_set_cookie_params(['lifetime' => 0, 'path' => '/admin', 'secure' => !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https', 'httponly' => true, 'samesite' => 'Strict']);
session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
const SESSION_IDLE = 4 * 3600;
if (!empty($_SESSION['user']) && (time() - ($_SESSION['seen'] ?? 0)) > SESSION_IDLE) { $_SESSION = []; session_regenerate_id(true); }
if (!empty($_SESSION['user'])) $_SESSION['seen'] = time();

// ---------- helpers ----------
function users(): array { return is_file(USERS_FILE) ? (json_decode((string)file_get_contents(USERS_FILE), true) ?: []) : []; }
function save_users(array $u): void {
    $tmp = USERS_FILE . '.tmp';
    file_put_contents($tmp, json_encode(array_values($u), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    chmod($tmp, 0640);
    rename($tmp, USERS_FILE);
}
function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? '0'); }
function attempts_blocked(): bool {
    $a = is_file(ATTEMPTS_FILE) ? (json_decode((string)file_get_contents(ATTEMPTS_FILE), true) ?: []) : [];
    $since = time() - 900;
    $ip = array_filter($a[client_ip()] ?? [], fn($t) => $t > $since);
    $all = 0;
    foreach ($a as $list) $all += count(array_filter($list, fn($t) => $t > $since));
    return count($ip) >= 5 || $all >= 30;
}
function attempt_fail(): void {
    $a = is_file(ATTEMPTS_FILE) ? (json_decode((string)file_get_contents(ATTEMPTS_FILE), true) ?: []) : [];
    $since = time() - 900;
    foreach ($a as $k => $list) { $a[$k] = array_values(array_filter($list, fn($t) => $t > $since)); if (!$a[$k]) unset($a[$k]); }
    $a[client_ip()][] = time();
    file_put_contents(ATTEMPTS_FILE, json_encode($a), LOCK_EX);
}
function strong_password(string $p): ?string {
    if (mb_strlen($p) < 10) return 'Пароль: минимум 10 символов';
    if (!preg_match('/\pL/u', $p) || !preg_match('/\d/', $p)) return 'Пароль должен содержать буквы и цифры';
    return null;
}
function csrf_ok(): bool { return hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? '')); }
function redirect(string $q = '', string $flash = ''): never {
    if ($flash !== '') $_SESSION['flash'] = $flash;
    header('Location: /admin/' . ($q !== '' ? '?' . $q : ''), true, 303);
    exit;
}
function me(): ?array { return $_SESSION['user'] ?? null; }
function post(string $k): string { return trim((string)($_POST[$k] ?? '')); }

// ---------- auth actions ----------
$action = (string)($_GET['a'] ?? 'home');
$error = '';
$needSetup = !users();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_ok()) { http_response_code(400); exit('Сессия устарела, обновите страницу.'); }

if ($needSetup && $_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'setup') {
    $token = is_file(SETUP_TOKEN_FILE) ? trim((string)file_get_contents(SETUP_TOKEN_FILE)) : '';
    if (attempts_blocked()) $error = 'Слишком много попыток. Подождите 15 минут.';
    elseif ($token === '' || !hash_equals($token, post('token'))) { attempt_fail(); $error = 'Неверный ключ настройки.'; }
    elseif (!filter_var(post('email'), FILTER_VALIDATE_EMAIL)) $error = 'Неверный email.';
    elseif ($e = strong_password((string)($_POST['password'] ?? ''))) $error = $e;
    else {
        save_users([['email' => strtolower(post('email')), 'name' => post('name') ?: post('email'), 'hash' => password_hash((string)$_POST['password'], PASSWORD_DEFAULT), 'created' => date('c')]]);
        @unlink(SETUP_TOKEN_FILE);
        redirect('', 'Администратор создан. Войдите.');
    }
}

if (!$needSetup && $_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'login') {
    if (attempts_blocked()) $error = 'Слишком много попыток. Подождите 15 минут.';
    else {
        $email = strtolower(post('email'));
        $found = null;
        foreach (users() as $u) if ($u['email'] === $email) $found = $u;
        if ($found && password_verify((string)($_POST['password'] ?? ''), $found['hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = ['email' => $found['email'], 'name' => $found['name']];
            $_SESSION['seen'] = time();
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            redirect();
        }
        attempt_fail();
        usleep(400000);
        $error = 'Неверный email или пароль.';
    }
}

if ($action === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') { $_SESSION = []; session_regenerate_id(true); redirect(); }

if (!me()) { render_login($needSetup, $error); exit; }

// ---------- authenticated actions ----------
$s = load_settings();
$by = me()['email'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    switch ($action) {
        case 'seo':
            $slug = post('slug');
            if (!in_array($slug, site_pages(), true)) redirect('a=seo', 'Страница не найдена');
            $p = [];
            foreach (['title' => 200, 'description' => 400, 'og_title' => 200, 'og_description' => 400, 'og_image' => 500] as $k => $max) {
                $v = mb_substr(post($k), 0, $max);
                if ($v !== '') $p[$k] = $v;
            }
            if (isset($p['og_image']) && !preg_match('~^https://~', $p['og_image'])) redirect('a=seo&p=' . $slug, 'OG-картинка: полный адрес https://…');
            if (!empty($_POST['noindex'])) $p['noindex'] = true;
            if ($p) $s['pages'][$slug] = $p; else unset($s['pages'][$slug]);
            save_settings($s, $by);
            redirect('a=seo&p=' . $slug, 'Сохранено. Изменения уже на сайте.');
        case 'counters':
            $c = $s['counters'];
            $rules = ['yandex_metrica' => '/^\d{4,12}$/', 'ga4' => '/^G-[A-Z0-9]{4,20}$/', 'gtm' => '/^GTM-[A-Z0-9]{4,12}$/', 'meta_pixel' => '/^\d{5,20}$/', 'vk_pixel' => '/^\d{4,12}$/',
                'yandex_verification' => '/^[A-Za-z0-9_-]{4,100}$/', 'google_verification' => '/^[A-Za-z0-9_-]{4,100}$/'];
            foreach ($rules as $k => $re) {
                $v = in_array($k, ['ga4', 'gtm'], true) ? strtoupper(post($k)) : post($k);
                if ($v !== '' && !preg_match($re, $v)) redirect('a=counters', 'Неверный формат: ' . $k);
                $c[$k] = $v;
            }
            $c['ym_webvisor'] = !empty($_POST['ym_webvisor']);
            $s['counters'] = $c;
            save_settings($s, $by);
            redirect('a=counters', 'Сохранено. Счётчики уже на сайте.');
        case 'code':
            foreach (['head', 'body_start', 'body_end'] as $k) $s['code'][$k] = mb_substr((string)($_POST[$k] ?? ''), 0, 50000);
            save_settings($s, $by);
            redirect('a=code', 'Сохранено.');
        case 'redirects':
            $out = [];
            $from = (array)($_POST['from'] ?? []);
            foreach ($from as $i => $f) {
                $f = trim((string)$f);
                $to = trim((string)($_POST['to'][$i] ?? ''));
                if ($f === '' && $to === '') continue;
                if (!preg_match('~^/[^\s?#]*$~', $f)) redirect('a=redirects', "Откуда должно начинаться с /: $f");
                if (!preg_match('~^(/(?!/)\S*|https?://\S+)$~', $to)) redirect('a=redirects', "Куда: путь /… или https://…: $to");
                if (rtrim($f, '/') === rtrim(parse_url($to, PHP_URL_PATH) ?: $to, '/') && !preg_match('~^https?://~', $to)) redirect('a=redirects', "Редирект на самого себя: $f");
                $out[] = ['from' => $f, 'to' => $to, 'code' => ((int)($_POST['code'][$i] ?? 301)) === 302 ? 302 : 301];
            }
            $s['redirects'] = array_slice($out, 0, 500);
            save_settings($s, $by);
            redirect('a=redirects', 'Сохранено.');
        case 'restore':
            $f = basename(post('file'));
            $path = HISTORY_DIR . '/' . $f;
            if (!preg_match('/^[0-9-]+[a-f0-9]{6}\.json$/', $f) || !is_file($path)) redirect('a=history', 'Версия не найдена');
            $old = json_decode((string)file_get_contents($path), true);
            if (!is_array($old)) redirect('a=history', 'Файл повреждён');
            save_settings(array_replace_recursive(default_settings(), $old), $by);
            redirect('a=history', 'Версия восстановлена.');
        case 'user_add':
            $email = strtolower(post('email'));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) redirect('a=users', 'Неверный email');
            if ($e = strong_password((string)($_POST['password'] ?? ''))) redirect('a=users', $e);
            $u = array_values(array_filter(users(), fn($x) => $x['email'] !== $email));
            $u[] = ['email' => $email, 'name' => post('name') ?: $email, 'hash' => password_hash((string)$_POST['password'], PASSWORD_DEFAULT), 'created' => date('c')];
            save_users($u);
            redirect('a=users', 'Пользователь сохранён.');
        case 'user_del':
            $email = post('email');
            if ($email === $by) redirect('a=users', 'Нельзя удалить себя');
            save_users(array_filter(users(), fn($x) => $x['email'] !== $email));
            redirect('a=users', 'Удалён.');
        case 'password':
            $u = users();
            foreach ($u as &$x) {
                if ($x['email'] !== $by) continue;
                if (!password_verify((string)($_POST['current'] ?? ''), $x['hash'])) redirect('a=users', 'Текущий пароль неверный');
                if ($e = strong_password((string)($_POST['next'] ?? ''))) redirect('a=users', $e);
                $x['hash'] = password_hash((string)$_POST['next'], PASSWORD_DEFAULT);
            }
            unset($x);
            save_users($u);
            redirect('a=users', 'Пароль изменён.');
    }
    redirect();
}

// ---------- views ----------
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
layout_start($action, $flash);

if ($action === 'seo') {
    $pages = site_pages();
    $slug = (string)($_GET['p'] ?? '');
    if (!in_array($slug, $pages, true)) {
        echo '<h1>SEO страниц</h1><table><tr><th>Страница</th><th>Title</th><th></th></tr>';
        foreach ($pages as $pg) {
            $def = page_defaults((string)file_get_contents(SITE_ROOT . "/$pg.html"));
            $cur = $s['pages'][$pg]['title'] ?? '';
            echo '<tr><td><a href="?a=seo&p=' . h($pg) . '">' . h(page_path($pg)) . '</a>' . (!empty($s['pages'][$pg]['noindex']) ? ' <span class="tag warn">noindex</span>' : '') . '</td><td>' . h($cur ?: $def['title']) . ($cur ? ' <span class="tag">изменено</span>' : '') . '</td><td><a class="btn sm" href="?a=seo&p=' . h($pg) . '">Изменить</a></td></tr>';
        }
        echo '</table>';
    } else {
        $def = page_defaults((string)file_get_contents(SITE_ROOT . "/$slug.html"));
        $p = $s['pages'][$slug] ?? [];
        echo '<p><a href="?a=seo">← Все страницы</a></p><h1>SEO: ' . h(page_path($slug)) . '</h1>';
        echo '<p class="muted">Пустое поле = значение по умолчанию (показано серым). <a target="_blank" rel="noopener" href="' . h(page_path($slug)) . '">Открыть страницу</a></p>';
        echo '<form method="post" action="?a=seo">' . csrf() . '<input type="hidden" name="slug" value="' . h($slug) . '">';
        field('title', 'Title (заголовок вкладки и сниппета, ~60 символов)', $p['title'] ?? '', $def['title'], 200, true);
        field('description', 'Meta description (~160 символов)', $p['description'] ?? '', $def['description'], 400, true, true);
        field('og_title', 'OG / соцсети: заголовок', $p['og_title'] ?? '', $def['og_title'], 200);
        field('og_description', 'OG / соцсети: описание', $p['og_description'] ?? '', $def['og_description'], 400, false, true);
        field('og_image', 'OG-картинка (https://…, 1200×630)', $p['og_image'] ?? '', $def['og_image'], 500);
        echo '<label class="check"><input type="checkbox" name="noindex" value="1"' . (!empty($p['noindex']) ? ' checked' : '') . '> Закрыть страницу от индексации (noindex)</label>';
        echo '<button class="btn">Сохранить</button></form>';
        echo '<script>document.querySelectorAll("[data-count]").forEach(function(el){var o=document.getElementById(el.dataset.count);var f=function(){o.textContent=(el.value||el.placeholder).length+" симв."};el.addEventListener("input",f);f();});</script>';
    }
} elseif ($action === 'counters') {
    $c = $s['counters'];
    echo '<h1>Счётчики и пиксели</h1><p class="muted">Укажите только ID — код вставится на все страницы автоматически. Пустое поле = счётчик отключён.</p>';
    echo '<form method="post" action="?a=counters">' . csrf();
    echo '<fieldset><legend>Яндекс</legend>';
    input('yandex_metrica', 'Яндекс Метрика — номер счётчика', $c['yandex_metrica'], '12345678');
    echo '<label class="check"><input type="checkbox" name="ym_webvisor" value="1"' . (!empty($c['ym_webvisor']) ? ' checked' : '') . '> Вебвизор, карта кликов, точный показатель отказов</label>';
    input('yandex_verification', 'Яндекс Вебмастер — код подтверждения (meta yandex-verification)', $c['yandex_verification'], '');
    echo '</fieldset><fieldset><legend>Google</legend>';
    input('ga4', 'Google Analytics 4 — Measurement ID', $c['ga4'], 'G-XXXXXXXXXX');
    input('gtm', 'Google Tag Manager — ID контейнера', $c['gtm'], 'GTM-XXXXXXX');
    input('google_verification', 'Google Search Console — код подтверждения', $c['google_verification'], '');
    echo '<p class="muted">Если GA4 настроен внутри GTM, не указывайте его здесь повторно — будет двойной учёт.</p>';
    echo '</fieldset><fieldset><legend>Соцсети</legend>';
    input('meta_pixel', 'Meta (Facebook) Pixel ID', $c['meta_pixel'], '1234567890');
    input('vk_pixel', 'VK Реклама / Top@Mail.ru — ID счётчика', $c['vk_pixel'], '3456789');
    echo '</fieldset><button class="btn">Сохранить</button></form>';
    echo '<h2>Цели для Метрики</h2><p class="muted">После подключения счётчика включите в Метрике автоматические цели: клик по номеру телефона, по email, переход в мессенджер, отправка формы. Свои цели настраиваются в самой Метрике.</p>';
} elseif ($action === 'code') {
    echo '<h1>Свой код</h1><p class="muted warn-box">Код вставляется на все страницы как есть. Добавляйте только код из доверенных сервисов (коллтрекинг, чаты, пиксели). Ошибка в коде может сломать сайт — тогда просто очистите поле.</p>';
    echo '<form method="post" action="?a=code">' . csrf();
    foreach (['head' => 'В <head>', 'body_start' => 'Сразу после <body>', 'body_end' => 'Перед </body>'] as $k => $l) {
        echo '<label>' . h($l) . '<textarea name="' . $k . '" rows="7" spellcheck="false">' . h($s['code'][$k]) . '</textarea></label>';
    }
    echo '<button class="btn">Сохранить</button></form>';
} elseif ($action === 'redirects') {
    echo '<h1>Редиректы</h1><p class="muted">Откуда — путь на этом сайте (/staraya-stranica). Куда — путь (/) или полный адрес https://…</p>';
    echo '<form method="post" action="?a=redirects">' . csrf() . '<table id="rd"><tr><th>Откуда</th><th>Куда</th><th>Код</th><th></th></tr>';
    $rows = $s['redirects'];
    $rows[] = ['from' => '', 'to' => '', 'code' => 301];
    foreach ($rows as $r) {
        echo '<tr><td><input name="from[]" value="' . h($r['from']) . '" placeholder="/old-page"></td><td><input name="to[]" value="' . h($r['to']) . '" placeholder="/"></td><td><select name="code[]"><option value="301"' . ($r['code'] == 301 ? ' selected' : '') . '>301 постоянный</option><option value="302"' . ($r['code'] == 302 ? ' selected' : '') . '>302 временный</option></select></td><td><button type="button" class="btn sm ghost" onclick="this.closest(\'tr\').remove()">✕</button></td></tr>';
    }
    echo '</table><p><button type="button" class="btn sm ghost" onclick="var t=document.getElementById(\'rd\');var r=t.rows[t.rows.length-1].cloneNode(true);r.querySelectorAll(\'input\').forEach(function(i){i.value=\'\'});t.tBodies[0].appendChild(r)">+ Строка</button></p><button class="btn">Сохранить</button></form>';
} elseif ($action === 'history') {
    echo '<h1>История изменений</h1><p class="muted">Перед каждым сохранением предыдущая версия настроек сохраняется. Хранятся последние ' . HISTORY_KEEP . '.</p><table><tr><th>Версия</th><th>Кто сохранил</th><th></th></tr>';
    $files = glob(HISTORY_DIR . '/*.json') ?: [];
    rsort($files);
    foreach ($files as $f) {
        $d = json_decode((string)file_get_contents($f), true) ?: [];
        echo '<tr><td>' . h($d['updated_at'] ?? basename($f)) . '</td><td>' . h($d['updated_by'] ?? '—') . '</td><td><form method="post" action="?a=restore" onsubmit="return confirm(\'Восстановить эту версию?\')">' . csrf() . '<input type="hidden" name="file" value="' . h(basename($f)) . '"><button class="btn sm ghost">Восстановить</button></form></td></tr>';
    }
    if (!$files) echo '<tr><td colspan="3" class="muted">Пока пусто.</td></tr>';
    echo '</table>';
} elseif ($action === 'users') {
    echo '<h1>Пользователи</h1><table><tr><th>Email</th><th>Имя</th><th></th></tr>';
    foreach (users() as $u) {
        echo '<tr><td>' . h($u['email']) . '</td><td>' . h($u['name']) . '</td><td>' . ($u['email'] !== $by ? '<form method="post" action="?a=user_del" onsubmit="return confirm(\'Удалить?\')">' . csrf() . '<input type="hidden" name="email" value="' . h($u['email']) . '"><button class="btn sm ghost">Удалить</button></form>' : '<span class="muted">это вы</span>') . '</td></tr>';
    }
    echo '</table><div class="grid"><form method="post" action="?a=user_add">' . csrf() . '<h2>Добавить / сбросить пароль</h2>';
    input('email', 'Email', '', 'marketolog@…', 'email');
    input('name', 'Имя', '', '');
    input('password', 'Пароль (мин. 10, буквы и цифры)', '', '', 'password');
    echo '<button class="btn">Сохранить</button></form><form method="post" action="?a=password">' . csrf() . '<h2>Мой пароль</h2>';
    input('current', 'Текущий пароль', '', '', 'password');
    input('next', 'Новый пароль', '', '', 'password');
    echo '<button class="btn">Сменить</button></form></div>';
} else {
    $mod = count($s['pages']);
    $cnt = array_filter(['Метрика' => $s['counters']['yandex_metrica'], 'GA4' => $s['counters']['ga4'], 'GTM' => $s['counters']['gtm'], 'Meta' => $s['counters']['meta_pixel'], 'VK' => $s['counters']['vk_pixel']]);
    echo '<h1>Панель сайта</h1><div class="cards">';
    echo '<a class="card" href="?a=seo"><b>SEO страниц</b><span>' . count(site_pages()) . ' страниц, изменено: ' . $mod . '</span></a>';
    echo '<a class="card" href="?a=counters"><b>Счётчики</b><span>' . ($cnt ? h(implode(', ', array_keys($cnt))) : 'не подключены') . '</span></a>';
    echo '<a class="card" href="?a=code"><b>Свой код</b><span>' . (array_filter($s['code']) ? 'есть вставки' : 'пусто') . '</span></a>';
    echo '<a class="card" href="?a=redirects"><b>Редиректы</b><span>' . count($s['redirects']) . '</span></a>';
    echo '</div><p class="muted">Последнее изменение: ' . h($s['updated_at'] ?? '—') . ' ' . h($s['updated_by'] ?? '') . '</p>';
    echo '<p class="muted">Тексты, цены и дизайн страниц меняет разработчик. Здесь — всё, что нужно для рекламы и аналитики.</p>';
}
layout_end();

// ---------- templates ----------
function csrf(): string { return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">'; }
function input(string $name, string $label, string $value, string $ph, string $type = 'text'): void {
    echo '<label>' . h($label) . '<input type="' . $type . '" name="' . h($name) . '" value="' . h($value) . '" placeholder="' . h($ph) . '"' . ($type === 'password' ? ' autocomplete="new-password"' : '') . '></label>';
}
function field(string $name, string $label, string $value, string $default, int $max, bool $count = false, bool $area = false): void {
    $id = 'c_' . $name;
    echo '<label>' . h($label) . ($count ? ' <span class="muted" id="' . $id . '"></span>' : '');
    if ($area) echo '<textarea name="' . $name . '" rows="3" maxlength="' . $max . '" placeholder="' . h($default) . '"' . ($count ? ' data-count="' . $id . '"' : '') . '>' . h($value) . '</textarea>';
    else echo '<input name="' . $name . '" maxlength="' . $max . '" value="' . h($value) . '" placeholder="' . h($default) . '"' . ($count ? ' data-count="' . $id . '"' : '') . '>';
    echo '</label>';
}
function styles(): string {
    return '<style>*{box-sizing:border-box}body{margin:0;font:15px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f4f5f7;color:#0f1a2b}'
        . 'a{color:#9a7433}.top{background:#0f1a2b;color:#fff;display:flex;flex-wrap:wrap;align-items:center;gap:6px 18px;padding:12px 20px}.top b{color:#c9a46a;margin-right:8px}'
        . '.top a{color:#d8dde6;text-decoration:none;font-size:14px}.top a.on{color:#fff;border-bottom:2px solid #c9a46a}.top form{margin-left:auto}.top button{background:none;border:1px solid #445;color:#ccd;border-radius:6px;padding:4px 10px;cursor:pointer}'
        . 'main{max-width:980px;margin:0 auto;padding:24px 20px}h1{font-size:24px;margin:.2em 0 .6em}h2{font-size:18px;margin:1.4em 0 .5em}.muted{color:#667085;font-size:13px}'
        . 'form label{display:block;margin:0 0 14px;font-size:13px;font-weight:600;color:#344054}input,textarea,select{width:100%;margin-top:4px;padding:9px 11px;border:1px solid #d0d5dd;border-radius:8px;font:inherit;font-weight:400;background:#fff}'
        . 'textarea{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:13px}input::placeholder,textarea::placeholder{color:#a0a7b4}'
        . 'label.check{display:flex;gap:8px;align-items:center;font-weight:400}label.check input{width:auto;margin:0}'
        . '.btn{display:inline-block;background:#0f1a2b;color:#fff;border:0;border-radius:8px;padding:10px 18px;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}.btn.sm{padding:5px 10px;font-size:13px}.btn.ghost{background:#fff;color:#0f1a2b;border:1px solid #d0d5dd}'
        . 'table{width:100%;border-collapse:collapse;background:#fff;border-radius:10px;overflow:hidden;margin-bottom:16px}th,td{padding:9px 10px;border-bottom:1px solid #eef0f3;text-align:left;font-size:14px;vertical-align:top}th{font-size:12px;color:#667085;text-transform:uppercase}td form{margin:0}td input,td select{margin:0}'
        . 'fieldset{border:1px solid #e4e7ec;border-radius:10px;background:#fff;padding:14px 16px;margin:0 0 16px}legend{font-weight:700;padding:0 6px}'
        . '.flash{background:#e8f6ee;color:#05603a;border-radius:8px;padding:10px 14px;margin-bottom:16px}.err{background:#fdecec;color:#b42318;border-radius:8px;padding:10px 14px;margin-bottom:12px}'
        . '.warn-box{background:#fff6e5;border-radius:8px;padding:10px 14px;color:#93370d}.tag{font-size:11px;background:#eef2ff;color:#3538cd;border-radius:10px;padding:1px 7px}.tag.warn{background:#fff6e5;color:#b54708}'
        . '.cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px;margin-bottom:16px}.card{background:#fff;border-radius:12px;padding:16px;text-decoration:none;color:inherit;border:1px solid #e4e7ec}.card b{display:block;margin-bottom:4px}.card span{color:#667085;font-size:13px}'
        . '.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:20px}.grid form{background:#fff;border-radius:12px;padding:16px;border:1px solid #e4e7ec}'
        . '.login{max-width:380px;margin:10vh auto;background:#fff;border-radius:14px;padding:26px;border:1px solid #e4e7ec}</style>';
}
function layout_start(string $action, string $flash): void {
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Админка — Евразия Сити Транс</title>' . styles() . '</head><body>';
    $nav = ['home' => 'Обзор', 'seo' => 'SEO', 'counters' => 'Счётчики', 'code' => 'Свой код', 'redirects' => 'Редиректы', 'history' => 'История', 'users' => 'Пользователи'];
    echo '<div class="top"><b>Евразия Сити Транс</b>';
    foreach ($nav as $k => $l) echo '<a href="?a=' . $k . '"' . ($action === $k || ($k === 'home' && !isset($nav[$action])) ? ' class="on"' : '') . '>' . $l . '</a>';
    echo '<form method="post" action="?a=logout">' . csrf() . '<button>Выйти (' . h(me()['email']) . ')</button></form></div><main>';
    if ($flash !== '') echo '<div class="flash">' . h($flash) . '</div>';
}
function layout_end(): void { echo '</main></body></html>'; }
function render_login(bool $setup, string $error): void {
    $flash = $_SESSION['flash'] ?? '';
    unset($_SESSION['flash']);
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Вход — админка</title>' . styles() . '</head><body><div class="login">';
    echo '<h1>' . ($setup ? 'Первичная настройка' : 'Вход в админку') . '</h1>';
    if ($flash) echo '<div class="flash">' . h($flash) . '</div>';
    if ($error) echo '<div class="err">' . h($error) . '</div>';
    echo '<form method="post" action="?a=' . ($setup ? 'setup' : 'login') . '">' . csrf();
    if ($setup) {
        if (!is_file(SETUP_TOKEN_FILE)) { echo '<p class="muted">Настройка закрыта: нет файла ключа _data/setup_token.txt. Обратитесь к разработчику.</p></form></div></body></html>'; return; }
        input('token', 'Ключ настройки (от разработчика)', '', '', 'password');
        input('name', 'Ваше имя', '', '');
    }
    echo '<label>Email<input type="email" name="email" required autocomplete="username"></label>';
    echo '<label>Пароль' . ($setup ? ' (мин. 10, буквы и цифры)' : '') . '<input type="password" name="password" required autocomplete="' . ($setup ? 'new-password' : 'current-password') . '"></label>';
    echo '<button class="btn" style="width:100%">' . ($setup ? 'Создать администратора' : 'Войти') . '</button></form></div></body></html>';
}
