<?php
// Настройки сайта для маркетолога: SEO, счётчики, свой код, редиректы.
// Хранение: _data/settings.json (закрыт от доступа извне). История: _data/history/.
declare(strict_types=1);

const SITE_ROOT = __DIR__ . '/..';
const DATA_DIR = SITE_ROOT . '/_data';
const SETTINGS_FILE = DATA_DIR . '/settings.json';
const HISTORY_DIR = DATA_DIR . '/history';
const HISTORY_KEEP = 50;
const SITE_NAME = 'Евразия Сити Транс';

/** Переменные в SEO-заголовке и описании, как в Yoast: %%title%%, %%sitename%%, %%sep%%. */
function seo_vars(string $s, string $pageTitle): string {
    return trim((string)preg_replace('/\s+/u', ' ', strtr($s, ['%%title%%' => $pageTitle, '%%sitename%%' => SITE_NAME, '%%sep%%' => '—', '%%page%%' => ''])));
}

/** Заголовок H1 страницы (для переменной %%title%%). */
function page_h1(string $html): string {
    return preg_match('~<h1[^>]*>(.*?)</h1>~s', $html, $m) ? trim(html_entity_decode(strip_tags(str_replace('<br', ' <br', $m[1])), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
}

/** Канонический адрес: и в HTML, и в данных React. */
function set_canonical(string $html, string $new): string {
    if (!preg_match('~<link rel="canonical" href="([^"]*)"~', $html, $m)) {
        return preg_replace('~</head>~', '<link rel="canonical" href="' . h($new) . '"/></head>', $html, 1) ?? $html;
    }
    $old = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $html = str_replace('<link rel="canonical" href="' . $m[1] . '"', '<link rel="canonical" href="' . h($new) . '"', $html);
    return str_replace(rsc_struct('"rel":"canonical","href":"') . rsc_esc($old), rsc_struct('"rel":"canonical","href":"') . rsc_esc($new), $html);
}

function default_settings(): array {
    return [
        'pages' => [],          // slug => [title, description, og_title, og_description, og_image, noindex]
        'counters' => [
            'yandex_metrica' => '', 'ym_webvisor' => true,
            'ga4' => '', 'gtm' => '', 'meta_pixel' => '', 'vk_pixel' => '',
            'yandex_verification' => '', 'google_verification' => '',
        ],
        'code' => ['head' => '', 'body_start' => '', 'body_end' => ''],
        'redirects' => [],      // [from, to, code]
        'updated_at' => null,
        'updated_by' => null,
    ];
}

function load_settings(): array {
    $d = default_settings();
    if (!is_file(SETTINGS_FILE)) return $d;
    $raw = @file_get_contents(SETTINGS_FILE);
    $s = $raw ? json_decode($raw, true) : null;
    if (!is_array($s)) return $d;
    return array_replace_recursive($d, $s);
}

/** Атомарная запись + копия предыдущей версии в историю. */
function save_settings(array $s, string $by): void {
    if (!is_dir(HISTORY_DIR)) mkdir(HISTORY_DIR, 0750, true);
    if (is_file(SETTINGS_FILE)) {
        copy(SETTINGS_FILE, HISTORY_DIR . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.json');
        $files = glob(HISTORY_DIR . '/*.json') ?: [];
        sort($files);
        while (count($files) > HISTORY_KEEP) @unlink(array_shift($files));
    }
    $s['updated_at'] = date('c');
    $s['updated_by'] = $by;
    $tmp = SETTINGS_FILE . '.' . bin2hex(random_bytes(4)) . '.tmp';
    file_put_contents($tmp, json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    chmod($tmp, 0640);
    rename($tmp, SETTINGS_FILE);
}

/** Страницы сайта = статические *.html в корне (кроме 404). slug "index" = главная. */
function site_pages(): array {
    $out = [];
    foreach (glob(SITE_ROOT . '/*.html') ?: [] as $f) {
        $slug = basename($f, '.html');
        if ($slug === '404' || !preg_match('/^[a-z0-9-]+$/', $slug)) continue;
        // Только страницы сборки сайта: файлы подтверждения Google/Яндекса и заглушки хостинга не в счёт.
        if (!str_contains((string)file_get_contents($f, false, null, 0, 4096), '/_next/')) continue;
        $out[] = $slug;
    }
    usort($out, fn($a, $b) => $a === 'index' ? -1 : ($b === 'index' ? 1 : strcmp($a, $b)));
    return $out;
}

function page_path(string $slug): string { return $slug === 'index' ? '/' : '/' . $slug; }

/** Исходные SEO-значения, зашитые в сборку страницы. */
function page_defaults(string $html): array {
    $get = function (string $re) use ($html): string {
        return preg_match($re, $html, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    };
    return [
        'title' => $get('~<title>(.*?)</title>~s'),
        'description' => $get('~<meta name="description" content="([^"]*)"~'),
        'og_title' => $get('~<meta property="og:title" content="([^"]*)"~'),
        'og_description' => $get('~<meta property="og:description" content="([^"]*)"~'),
        'og_image' => $get('~<meta property="og:image" content="([^"]*)"~'),
    ];
}

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }

/** Экранирование структуры JSON внутри строки payload Next.js (один уровень). */
function rsc_struct(string $s): string {
    return substr(json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1);
}

/** Экранирование для текста внутри payload Next.js: self.__next_f.push([1,"...\"text\"..."]). */
function rsc_esc(string $s): string {
    $inner = substr(json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG), 1, -1);
    return substr(json_encode($inner, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1);
}

/** Точечная замена мета-тега и в HTML, и в данных React (иначе гидратация вернёт старое значение). */
function set_meta(string $html, string $attr, string $name, string $old, string $new): string {
    $html = str_replace('<meta ' . $attr . '="' . $name . '" content="' . h($old) . '"', '<meta ' . $attr . '="' . $name . '" content="' . h($new) . '"', $html);
    $q = fn(string $x) => rsc_struct($x);
    return str_replace(
        $q('"' . $attr . '":"' . $name . '","content":"') . rsc_esc($old) . $q('"'),
        $q('"' . $attr . '":"' . $name . '","content":"') . rsc_esc($new) . $q('"'),
        $html,
    );
}

function set_title(string $html, string $old, string $new): string {
    $html = preg_replace('~<title>.*?</title>~s', '<title>' . str_replace(['\\', '$'], ['\\\\', '\$'], h($new)) . '</title>', $html, 1) ?? $html;
    $pattern = '~(' . preg_quote(rsc_struct('"title","'), '~') . '\d+' . preg_quote(rsc_struct('",{"children":"'), '~') . ')' . preg_quote(rsc_esc($old), '~') . '~';
    return preg_replace($pattern, '${1}' . str_replace(['\\', '$'], ['\\\\', '\$'], rsc_esc($new)), $html) ?? $html;
}

function counter_head(array $c): string {
    $o = '';
    if (($v = $c['yandex_verification'] ?? '') !== '') $o .= '<meta name="yandex-verification" content="' . h($v) . '"/>';
    if (($v = $c['google_verification'] ?? '') !== '') $o .= '<meta name="google-site-verification" content="' . h($v) . '"/>';
    if (preg_match('/^\d{4,12}$/', $c['yandex_metrica'] ?? '')) {
        $id = $c['yandex_metrica'];
        $opts = 'clickmap:true, trackLinks:true, accurateTrackBounce:true' . (!empty($c['ym_webvisor']) ? ', webvisor:true' : '');
        $o .= '<script>(function(m,e,t,r,i,k,a){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};m[i].l=1*new Date();'
            . 'for(var j=0;j<document.scripts.length;j++){if(document.scripts[j].src===r){return;}}'
            . 'k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)})'
            . '(window,document,"script","https://mc.yandex.ru/metrika/tag.js","ym");ym(' . $id . ',"init",{' . $opts . '});</script>';
    }
    if (preg_match('/^GTM-[A-Z0-9]{4,12}$/', $c['gtm'] ?? '')) {
        $o .= "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});"
            . "var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;"
            . "j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','" . $c['gtm'] . "');</script>";
    }
    if (preg_match('/^G-[A-Z0-9]{4,20}$/', $c['ga4'] ?? '')) {
        $o .= '<script async src="https://www.googletagmanager.com/gtag/js?id=' . $c['ga4'] . '"></script>'
            . "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','" . $c['ga4'] . "');</script>";
    }
    if (preg_match('/^\d{5,20}$/', $c['meta_pixel'] ?? '')) {
        $o .= "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};"
            . "if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;"
            . "s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');"
            . "fbq('init','" . $c['meta_pixel'] . "');fbq('track','PageView');</script>";
    }
    if (preg_match('/^\d{4,12}$/', $c['vk_pixel'] ?? '')) {
        $o .= '<script>var _tmr=window._tmr||(window._tmr=[]);_tmr.push({id:"' . $c['vk_pixel'] . '",type:"pageView",start:(new Date()).getTime()});'
            . '(function(d,w,id){if(d.getElementById(id))return;var ts=d.createElement("script");ts.async=true;ts.id=id;'
            . 'ts.src="https://top-fwz1.mail.ru/js/code.js";var s=d.getElementsByTagName("script")[0];s.parentNode.insertBefore(ts,s);})(document,window,"tmr-code");</script>';
    }
    return $o;
}

function counter_body(array $c): string {
    $o = '';
    if (preg_match('/^GTM-[A-Z0-9]{4,12}$/', $c['gtm'] ?? '')) {
        $o .= '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . $c['gtm'] . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
    }
    if (preg_match('/^\d{4,12}$/', $c['yandex_metrica'] ?? '')) {
        $o .= '<noscript><div><img src="https://mc.yandex.ru/watch/' . $c['yandex_metrica'] . '" style="position:absolute;left:-9999px" alt=""/></div></noscript>';
    }
    return $o;
}

/** Применяет настройки к HTML страницы. */
function render_page(string $html, string $slug, array $s): string {
    $p = $s['pages'][$slug] ?? [];
    $def = page_defaults($html);
    $h1 = page_h1($html) ?: $def['title'];
    $v = fn(string $k) => seo_vars(trim((string)($p[$k] ?? '')), $h1);
    if ($v('title') !== '' && $def['title'] !== '') $html = set_title($html, $def['title'], $v('title'));
    $map = [
        'description' => [['name', 'description']],
        'og_title' => [['property', 'og:title'], ['name', 'twitter:title']],
        'og_description' => [['property', 'og:description'], ['name', 'twitter:description']],
        'og_image' => [['property', 'og:image'], ['name', 'twitter:image']],
    ];
    foreach ($map as $k => $tags) {
        // Как в Yoast: соцсети берут SEO-заголовок и описание, если свои не заданы.
        $val = $v($k) !== '' ? $v($k) : ($k === 'og_title' ? $v('title') : ($k === 'og_description' ? $v('description') : ''));
        if ($val === '' || $def[$k] === '') continue;
        foreach ($tags as [$attr, $name]) $html = set_meta($html, $attr, $name, $def[$k], $val);
    }
    if ($v('canonical') !== '' && preg_match('~^https?://~', $v('canonical'))) $html = set_canonical($html, $v('canonical'));
    return inject_site_code($html, $s, !empty($p['noindex']));
    return $html;
}

/** Счётчики, свой код и noindex — для любой страницы (статической и из конструктора). */
function inject_site_code(string $html, array $s, bool $noindex): string {
    $head = counter_head($s['counters']) . (string)($s['code']['head'] ?? '');
    if ($noindex && !str_contains($html, 'name="robots"')) $head = '<meta name="robots" content="noindex, nofollow"/>' . $head;
    if ($head !== '') $html = preg_replace('~</head>~', str_replace(['\\', '$'], ['\\\\', '\\$'], $head) . '</head>', $html, 1) ?? $html;
    $bodyStart = counter_body($s['counters']) . (string)($s['code']['body_start'] ?? '');
    if ($bodyStart !== '') $html = preg_replace('~(<body[^>]*>)~', '$1' . str_replace(['\\', '$'], ['\\\\', '\\$'], $bodyStart), $html, 1) ?? $html;
    $bodyEnd = (string)($s['code']['body_end'] ?? '');
    if ($bodyEnd !== '') {
        $pos = strrpos($html, '</body>');
        if ($pos !== false) $html = substr($html, 0, $pos) . $bodyEnd . substr($html, $pos);
    }
    return $html;
}

/** Редирект для пути, если настроен. */
function find_redirect(string $path, array $s): ?array {
    $norm = rtrim(strtolower($path), '/') ?: '/';
    foreach ($s['redirects'] as $r) {
        $from = rtrim(strtolower((string)($r['from'] ?? '')), '/') ?: '/';
        if ($from === $norm) return $r;
    }
    return null;
}
