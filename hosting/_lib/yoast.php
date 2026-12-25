<?php
// SEO-панель в стиле Yoast SEO: ключевая фраза, сниппет Google, анализ SEO и читаемости, соцсети, дополнительно.
declare(strict_types=1);

require_once __DIR__ . '/site.php';

/** Поля SEO из формы (общие для основных страниц и страниц конструктора). */
function seo_from_post(): array {
    $t = fn(string $k, int $max) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
    $score = fn(string $k) => in_array($_POST[$k] ?? '', ['good', 'ok', 'bad', 'na'], true) ? $_POST[$k] : 'na';
    return [
        'title' => $t('seo_title', 200), 'description' => $t('seo_description', 400), 'focus_kw' => $t('focus_kw', 120),
        'og_title' => $t('og_title', 200), 'og_description' => $t('og_description', 400), 'og_image' => $t('og_image', 500),
        'canonical' => $t('canonical', 500), 'noindex' => !empty($_POST['noindex']),
        'seo_score' => $score('seo_score'), 'read_score' => $score('read_score'),
    ];
}

/** Ошибка в полях SEO или null. */
function seo_error(array $v): ?string {
    if ($v['og_image'] !== '' && !preg_match('~^(https://|/uploads/|/img/)~', $v['og_image'])) return 'Картинка для соцсетей: адрес https://… или из медиатеки (/uploads/…)';
    if ($v['canonical'] !== '' && !preg_match('~^https?://[^\s"<>]+$~', $v['canonical'])) return 'Канонический адрес: полный адрес https://…';
    return null;
}

/** Цветная точка оценки, как в списках Yoast. */
function seo_dot(?string $score, string $what = 'SEO'): string {
    $map = ['good' => ['#7ad03a', 'хорошо'], 'ok' => ['#ee7c1b', 'можно лучше'], 'bad' => ['#dc3232', 'плохо']];
    [$c, $l] = $map[$score ?? ''] ?? ['#a7aaad', 'нет данных'];
    return '<span title="' . h($what . ': ' . $l) . '" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:' . $c . ';vertical-align:middle"></span>';
}

/** Текст страницы для анализа: содержимое <main> без скриптов. */
function seo_content_from_html(string $html): string {
    if (preg_match('~<main[^>]*>(.*)</main>~s', $html, $m)) $html = $m[1];
    $html = preg_replace('~<(script|style|noscript)\b[^>]*>.*?</\1>~is', '', $html) ?? $html;
    return mb_substr($html, 0, 400000);
}

/**
 * Панель Yoast. $v — сохранённые значения, $ctx: url_base, slug, slug_editable, page_title, content, defaults[title, description, og_image], other_kws.
 */
function yoast_box(array $v, array $ctx): string {
    $f = fn(string $k) => h((string)($v[$k] ?? ''));
    $js = json_encode([
        'urlBase' => $ctx['url_base'], 'slug' => $ctx['slug'], 'pageTitle' => $ctx['page_title'], 'siteName' => SITE_NAME,
        'content' => $ctx['content'], 'defaults' => $ctx['defaults'] ?? [], 'otherKws' => array_values($ctx['other_kws'] ?? []),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    $vars = '<span class="ys-vars">Переменные: <button type="button" data-var="%%title%%">Заголовок</button><button type="button" data-var="%%sep%%">Разделитель</button><button type="button" data-var="%%sitename%%">Название сайта</button></span>';
    return '<link rel="stylesheet" href="/admin/yoast.css?v=' . (string)@filemtime(SITE_ROOT . '/admin/yoast.css') . '">'
        . '<div class="ys-box" id="ys">'
        . '<div class="ys-head"><span class="ys-logo">Y</span><b>SEO</b><span class="ys-head-scores"><span id="ys-dot-seo"></span> SEO <span id="ys-dot-read"></span> Читаемость</span></div>'
        . '<div class="ys-tabs" role="tablist">'
        . '<button type="button" class="on" data-tab="seo"><span id="ys-tab-dot-seo"></span>SEO</button>'
        . '<button type="button" data-tab="read"><span id="ys-tab-dot-read"></span>Читаемость</button>'
        . '<button type="button" data-tab="social">Соцсети</button>'
        . '<button type="button" data-tab="adv">Дополнительно</button></div>'
        // SEO
        . '<div class="ys-pane" data-pane="seo">'
        . '<label class="ys-label" for="ys-kw">Ключевая фраза <span class="ys-help" title="Слово или фраза, по которой эта страница должна находиться в Яндексе и Google">?</span></label>'
        . '<input id="ys-kw" name="focus_kw" value="' . $f('focus_kw') . '" autocomplete="off">'
        . '<h3 class="ys-h">Предварительный просмотр в поиске</h3>'
        . '<div class="ys-mode"><label><input type="radio" name="ys_mode" value="mobile" checked> Мобильный</label><label><input type="radio" name="ys_mode" value="desktop"> Компьютер</label></div>'
        . '<div class="ys-snippet mobile" id="ys-snippet"><div class="ys-sn-site"><span class="ys-sn-fav">E</span><div><div class="ys-sn-name">' . h(SITE_NAME) . '</div><div class="ys-sn-url" id="ys-sn-url"></div></div></div>'
        . '<div class="ys-sn-title" id="ys-sn-title"></div><div class="ys-sn-desc" id="ys-sn-desc"></div></div>'
        . '<button type="button" class="button ys-edit-btn" id="ys-edit-toggle">Редактировать сниппет</button>'
        . '<div class="ys-editor" id="ys-editor">'
        . '<label class="ys-label" for="ys-title">SEO-заголовок</label>' . $vars
        . '<input id="ys-title" name="seo_title" maxlength="200" value="' . $f('title') . '" placeholder="' . h($ctx['defaults']['title'] ?? '%%title%% %%sep%% %%sitename%%') . '">'
        . '<div class="ys-bar"><span id="ys-bar-title"></span></div>'
        . ($ctx['slug_editable'] ? '<label class="ys-label" for="ys-slug">Ярлык (адрес страницы)</label><input id="ys-slug" name="slug" maxlength="80" required pattern="[a-z0-9-]+" value="' . h($ctx['slug']) . '">' : '')
        . '<label class="ys-label" for="ys-desc">Мета-описание</label>' . str_replace('ys-vars', 'ys-vars ys-vars-d', $vars)
        . '<textarea id="ys-desc" name="seo_description" rows="3" maxlength="400" placeholder="' . h($ctx['defaults']['description'] ?? 'Изменить мета-описание, редактируя его здесь') . '">' . $f('description') . '</textarea>'
        . '<div class="ys-bar"><span id="ys-bar-desc"></span></div>'
        . '</div>'
        . '<h3 class="ys-h ys-collapse" data-target="ys-seo-results">Анализ SEO <span class="ys-kw-echo" id="ys-kw-echo"></span></h3>'
        . '<div id="ys-seo-results"></div>'
        . '</div>'
        // Читаемость
        . '<div class="ys-pane" data-pane="read" hidden><div id="ys-read-results"></div></div>'
        // Соцсети
        . '<div class="ys-pane" data-pane="social" hidden>'
        . '<h3 class="ys-h">Как ссылка выглядит во ВКонтакте, Facebook и Telegram</h3>'
        . '<div class="ys-fb"><div class="ys-fb-img" id="ys-fb-img"><span>Нет картинки — загрузите 1200×630</span></div><div class="ys-fb-body"><div class="ys-fb-host" id="ys-fb-host"></div><div class="ys-fb-title" id="ys-fb-title"></div><div class="ys-fb-desc" id="ys-fb-desc"></div></div></div>'
        . '<label class="ys-label" for="ys-og-img">Картинка для соцсетей (https://… или /uploads/… из медиатеки, 1200×630)</label><input id="ys-og-img" name="og_image" maxlength="500" value="' . $f('og_image') . '" placeholder="' . h($ctx['defaults']['og_image'] ?? '') . '">'
        . '<label class="ys-label" for="ys-og-title">Заголовок для соцсетей</label><input id="ys-og-title" name="og_title" maxlength="200" value="' . $f('og_title') . '" placeholder="Как SEO-заголовок">'
        . '<label class="ys-label" for="ys-og-desc">Описание для соцсетей</label><textarea id="ys-og-desc" name="og_description" rows="2" maxlength="400" placeholder="Как мета-описание">' . $f('og_description') . '</textarea>'
        . '</div>'
        // Дополнительно
        . '<div class="ys-pane" data-pane="adv" hidden>'
        . '<label class="ys-label" for="ys-noindex">Разрешить поисковым системам показывать страницу в результатах поиска?</label>'
        . '<select id="ys-noindex" name="noindex"><option value="">Да (по умолчанию)</option><option value="1"' . (!empty($v['noindex']) ? ' selected' : '') . '>Нет — закрыть от индексации (noindex) и убрать из sitemap.xml</option></select>'
        . '<label class="ys-label" for="ys-canonical">Канонический адрес <span class="ys-help" title="Если у этой страницы есть копия-оригинал, укажите её адрес. Пусто — адрес самой страницы.">?</span></label>'
        . '<input id="ys-canonical" name="canonical" maxlength="500" value="' . $f('canonical') . '" placeholder="' . h($ctx['url_base'] . ($ctx['slug'] === 'index' ? '' : $ctx['slug'])) . '">'
        . '</div>'
        . '<input type="hidden" name="seo_score" id="ys-seo-score" value="' . $f('seo_score') . '"><input type="hidden" name="read_score" id="ys-read-score" value="' . $f('read_score') . '">'
        . '</div>'
        . '<script>window.YOAST=' . $js . ';</script><script src="/admin/yoast.js?v=' . (string)@filemtime(SITE_ROOT . '/admin/yoast.js') . '"></script>';
}
