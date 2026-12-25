<?php
// Общий вид админки в духе WordPress: верхняя панель, левое меню с подразделами, контент на сером фоне.
declare(strict_types=1);

function admin_icon(string $name): string {
    $p = [
        'dash' => '<path d="M3 13h8V3H3zm10 8h8V11h-8zM3 21h8v-6H3zm10-18v6h8V3z"/>',
        'pages' => '<path d="M6 2h9l5 5v15H6zM14 3v5h5"/><path d="M9 12h8M9 16h8" stroke="currentColor" stroke-width="1.6" fill="none"/>',
        'media' => '<path d="M3 5h18v14H3z"/><path d="M3 16l5-5 4 4 3-3 6 6" stroke="#1d2327" stroke-width="1.6" fill="none"/><circle cx="16" cy="9" r="1.8" fill="#1d2327"/>',
        'appearance' => '<path d="M12 3a9 9 0 100 18c1 0 1.5-.8 1.5-1.6 0-1.4-1.2-1.6-1.2-2.9 0-1 .8-1.6 1.9-1.6H17a4 4 0 004-4C21 6.2 17 3 12 3z"/>',
        'seo' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5L21 21" stroke="currentColor" stroke-width="2.4"/>',
        'settings' => '<path d="M12 8a4 4 0 100 8 4 4 0 000-8zm9 5.5v-3l-2.4-.6a7 7 0 00-.8-1.9l1.3-2.1-2.1-2.1-2.1 1.3a7 7 0 00-1.9-.8L13.5 2h-3l-.6 2.4a7 7 0 00-1.9.8L5.9 3.9 3.8 6l1.3 2.1a7 7 0 00-.8 1.9L2 10.5v3l2.4.6c.2.7.4 1.3.8 1.9l-1.3 2.1 2.1 2.1 2.1-1.3c.6.4 1.2.6 1.9.8l.6 2.4h3l.6-2.4c.7-.2 1.3-.4 1.9-.8l2.1 1.3 2.1-2.1-1.3-2.1c.4-.6.6-1.2.8-1.9z"/>',
        'users' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7z"/>',
        'tools' => '<path d="M21 7.5a5 5 0 01-6.6 4.7L6 20.6 3.4 18l8.4-8.4A5 5 0 0116.5 3l-3 3 1.5 3 3 1.5z"/>',
    ][$name] ?? '';
    return '<svg class="ico" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">' . $p . '</svg>';
}

/** Меню админки: ключ раздела => [название, ссылка, иконка, подпункты [ключ => [название, ссылка]]]. */
function admin_menu(): array {
    return [
        'home' => ['Консоль', '/admin/', 'dash', []],
        'pages' => ['Страницы', '/admin/builder', 'pages', ['pages' => ['Все страницы', '/admin/builder'], 'new' => ['Добавить новую', '/admin/builder?a=new']]],
        'media' => ['Медиафайлы', '/admin/builder?a=media', 'media', ['media' => ['Библиотека', '/admin/builder?a=media']]],
        'appearance' => ['Внешний вид', '/admin/builder?a=menus', 'appearance', ['menus' => ['Меню', '/admin/builder?a=menus'], 'blocks' => ['Мои блоки', '/admin/builder?a=blocks']]],
        'seo' => ['SEO', '/admin/?a=seo', 'seo', []],
        'settings' => ['Настройки', '/admin/?a=counters', 'settings', ['counters' => ['Счётчики и пиксели', '/admin/?a=counters'], 'code' => ['Свой код', '/admin/?a=code'], 'redirects' => ['Редиректы', '/admin/?a=redirects']]],
        'users' => ['Пользователи', '/admin/?a=users', 'users', []],
        'tools' => ['Инструменты', '/admin/?a=history', 'tools', ['history' => ['История изменений', '/admin/?a=history']]],
    ];
}

function styles(): string {
    return '<style>'
        . '*{box-sizing:border-box}html{background:#f0f0f1}body{margin:0;font:13px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif;color:#3c434a;background:#f0f0f1}'
        . 'a{color:#2271b1}a:hover{color:#135e96}.ico{width:20px;height:20px;flex:none}'
        // верхняя панель
        . '#adminbar{position:fixed;top:0;left:0;right:0;height:32px;background:#1d2327;color:#f0f0f1;display:flex;align-items:center;z-index:100;font-size:13px}'
        . '#adminbar a,#adminbar button{color:#f0f0f1;text-decoration:none;background:none;border:0;font:inherit;cursor:pointer;height:32px;display:flex;align-items:center;gap:6px;padding:0 10px}'
        . '#adminbar a:hover,#adminbar button:hover{background:#2c3338;color:#72aee6}#adminbar .site{font-weight:600}#adminbar .right{margin-left:auto;display:flex}#adminbar form{margin:0}'
        . '#adminbar .menu-toggle{display:none}'
        // левое меню
        . '#adminmenu{position:fixed;top:32px;bottom:0;left:0;width:160px;background:#1d2327;overflow-y:auto;z-index:90;padding:12px 0}'
        . '#adminmenu ul{list-style:none;margin:0;padding:0}#adminmenu>ul>li>a{display:flex;align-items:center;gap:8px;padding:8px 10px;color:#f0f0f1;text-decoration:none;font-size:14px;line-height:18px}'
        . '#adminmenu>ul>li>a .ico{color:#a7aaad}#adminmenu>ul>li>a:hover{background:#2c3338;color:#72aee6}#adminmenu>ul>li>a:hover .ico{color:#72aee6}'
        . '#adminmenu li.current>a{background:#2271b1;color:#fff}#adminmenu li.current>a .ico{color:#fff}'
        . '#adminmenu .sub{background:#2c3338;padding:7px 0}#adminmenu .sub a{display:block;padding:5px 12px 5px 38px;color:rgba(240,246,252,.7);text-decoration:none;font-size:13px}'
        . '#adminmenu .sub a:hover{color:#72aee6}#adminmenu .sub a.on{color:#fff;font-weight:600}'
        // контент
        . '#wpcontent{margin-left:160px;padding:52px 20px 40px}.wrap{max-width:1200px}'
        . 'h1{font-size:23px;font-weight:400;margin:0 0 14px;padding:9px 0 4px;line-height:1.3;color:#1d2327;display:flex;align-items:center;flex-wrap:wrap;gap:8px}h2{font-size:1.3em;margin:1.6em 0 .7em;color:#1d2327;font-weight:600}'
        . '.page-title-action{display:inline-block;border:1px solid #2271b1;border-radius:3px;background:#f6f7f7;color:#2271b1;padding:4px 8px;font-size:13px;line-height:1.5;text-decoration:none;font-weight:400}.page-title-action:hover{background:#f0f0f1;border-color:#0a4b78;color:#0a4b78}'
        . '.muted{color:#646970;font-size:13px}p{margin:.7em 0}'
        . '.subsubsub{list-style:none;margin:8px 0 10px;padding:0;display:flex;flex-wrap:wrap;gap:4px;color:#646970;font-size:13px}.subsubsub li+li:before{content:"|";margin:0 6px 0 2px;color:#a7aaad}.subsubsub a{text-decoration:none}.subsubsub a.current{color:#000;font-weight:600}.subsubsub .count{color:#50575e;font-weight:400}'
        . '.tablenav{display:flex;justify-content:space-between;align-items:center;gap:10px;margin:6px 0 8px;flex-wrap:wrap}.search-box{display:flex;gap:4px}.search-box input{width:200px;margin:0}'
        // формы
        . 'form label{display:block;margin:0 0 14px;font-size:14px;font-weight:600;color:#1d2327}'
        . 'input,textarea,select{width:100%;margin-top:5px;padding:0 8px;min-height:30px;border:1px solid #8c8f94;border-radius:4px;font:14px/2 inherit;font-weight:400;background:#fff;color:#2c3338;box-shadow:0 0 0 transparent}'
        . 'textarea{padding:6px 8px;line-height:1.5;font-family:Consolas,Monaco,monospace;font-size:13px}input:focus,textarea:focus,select:focus{border-color:#2271b1;box-shadow:0 0 0 1px #2271b1;outline:2px solid transparent}'
        . 'input::placeholder,textarea::placeholder{color:#a7aaad}label.check{display:flex;gap:8px;align-items:center;font-weight:400}label.check input{width:auto;margin:0;min-height:0}'
        . '.btn,button.btn{display:inline-flex;align-items:center;justify-content:center;min-height:30px;padding:0 10px;border:1px solid #2271b1;border-radius:3px;background:#2271b1;color:#fff;font-size:13px;line-height:2.15;cursor:pointer;text-decoration:none;white-space:nowrap;font-family:inherit}'
        . '.btn:hover{background:#135e96;border-color:#135e96;color:#fff}.btn.sm{min-height:26px;line-height:2;padding:0 8px;font-size:12px}'
        . '.btn.ghost{background:#f6f7f7;color:#2271b1}.btn.ghost:hover{background:#f0f0f1;color:#0a4b78;border-color:#0a4b78}'
        . '.linkbtn{background:none;border:0;padding:0;color:#2271b1;font:inherit;cursor:pointer}.linkbtn:hover{color:#135e96;text-decoration:underline}.linkbtn.delete{color:#b32d2e}.linkbtn.delete:hover{color:#a00}'
        // таблицы
        . 'table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #c3c4c7;box-shadow:0 1px 1px rgba(0,0,0,.04);margin-bottom:16px}'
        . 'th,td{padding:8px 10px;text-align:left;font-size:13px;vertical-align:top;color:#50575e}th{font-weight:400;font-size:14px;color:#2c3338;border-bottom:1px solid #c3c4c7}'
        . 'table tr:nth-child(even)>td{background:#f6f7f7}td form{margin:0}td input,td select{margin:0}'
        . '.wp-list-table td.title strong a{font-size:14px;font-weight:600;color:#2271b1;text-decoration:none}.wp-list-table td.title .state{color:#50575e;font-weight:600}'
        . '.row-actions{color:#a7aaad;font-size:13px;padding:2px 0 0;left:-9999em;position:relative;display:flex;flex-wrap:wrap;gap:2px 0}.row-actions>span+span:before{content:"|";margin:0 6px;color:#a7aaad}'
        . 'tr:hover .row-actions,tr:focus-within .row-actions{left:0}.row-actions form{display:inline}'
        // блоки
        . 'fieldset,.postbox{border:1px solid #c3c4c7;background:#fff;padding:12px 16px 4px;margin:0 0 20px;box-shadow:0 1px 1px rgba(0,0,0,.04)}legend{font-weight:600;font-size:14px;color:#1d2327;padding:0 6px}'
        . '.flash,.err,.notice{background:#fff;border:1px solid #c3c4c7;border-left:4px solid #00a32a;box-shadow:0 1px 1px rgba(0,0,0,.04);padding:10px 12px;margin:5px 0 15px;color:#3c434a}.err{border-left-color:#d63638}'
        . '.warn-box{background:#fff;border:1px solid #c3c4c7;border-left:4px solid #dba617;padding:10px 12px;color:#3c434a}'
        . '.tag{font-size:12px;color:#50575e;font-weight:600}.tag.warn{color:#996800}'
        . '.cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:20px;margin-bottom:16px}.card{background:#fff;border:1px solid #c3c4c7;box-shadow:0 1px 1px rgba(0,0,0,.04);padding:12px 14px;text-decoration:none;color:#3c434a}'
        . '.card b{display:block;margin-bottom:6px;font-size:14px;color:#1d2327}.card span{color:#646970;font-size:13px}.card:hover{border-color:#2271b1}'
        . '.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:20px}.grid form,form.grid-box{background:#fff;border:1px solid #c3c4c7;padding:16px}'
        . '.media-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px}.media-item{background:#fff;border:1px solid #c3c4c7;padding:6px;font-size:12px;word-break:break-all}.media-item img{width:100%;aspect-ratio:1;object-fit:cover;display:block;background:#f0f0f1;margin-bottom:6px}'
        // вход
        . '.login{max-width:320px;margin:8vh auto 0;padding:0 0 40px}.login h1{justify-content:center;font-size:20px;font-weight:600;margin-bottom:18px}.login form{background:#fff;border:1px solid #c3c4c7;box-shadow:0 1px 3px rgba(0,0,0,.04);padding:24px}'
        . '.login .btn{width:100%;min-height:36px;font-size:14px}.login .back{display:block;text-align:center;margin-top:16px;color:#50575e;text-decoration:none}'
        . '@media (max-width:782px){#adminmenu{display:none;width:190px}#adminbar .menu-toggle{display:flex}body.menu-open #adminmenu{display:block}#wpcontent{margin-left:0;padding:46px 12px 30px}'
        . '#adminbar{height:46px}#adminbar a,#adminbar button{height:46px}#adminmenu{top:46px}.row-actions{left:0}.wp-list-table .hide-mobile{display:none}}'
        . '</style>';
}

function layout_start(string $action, string $flash): void {
    $menu = admin_menu();
    $parent = 'home';
    foreach ($menu as $k => $m) if ($k === $action || isset($m[3][$action])) { $parent = $k; break; }
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>' . h($menu[$parent][0]) . ' ‹ Евразия Сити Транс — Админка</title>' . styles() . '</head><body>';
    echo '<div id="adminbar"><button class="menu-toggle" type="button" onclick="document.body.classList.toggle(\'menu-open\')" aria-label="Меню">☰</button>'
        . '<a class="site" href="/" target="_blank" rel="noopener">⌂ Евразия Сити Транс</a><a href="/admin/builder?a=new">+ Добавить</a>'
        . '<div class="right"><a href="/admin/?a=users">Привет, ' . h(me()['name'] ?? me()['email']) . '</a>'
        . '<form method="post" action="/admin/?a=logout">' . csrf() . '<button>Выйти</button></form></div></div>';
    echo '<div id="adminmenu"><ul>';
    foreach ($menu as $k => [$label, $href, $icon, $subs]) {
        $cur = $k === $parent;
        echo '<li' . ($cur ? ' class="current"' : '') . '><a href="' . h($href) . '">' . admin_icon($icon) . h($label) . '</a>';
        if ($cur && $subs) {
            echo '<ul class="sub">';
            foreach ($subs as $sk => [$sl, $sh]) echo '<li><a href="' . h($sh) . '"' . ($sk === $action ? ' class="on"' : '') . '>' . h($sl) . '</a></li>';
            echo '</ul>';
        }
        echo '</li>';
    }
    echo '</ul></div><div id="wpcontent"><div class="wrap">';
    if ($flash !== '') echo '<div class="flash">' . h($flash) . '</div>';
}

function layout_end(): void { echo '</div></div></body></html>'; }
