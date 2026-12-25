<?php
// Общий вид админки: стили, верхнее меню.
declare(strict_types=1);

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
    $nav = ['home' => 'Обзор', 'pages' => 'Страницы', 'seo' => 'SEO', 'counters' => 'Счётчики', 'code' => 'Свой код', 'redirects' => 'Редиректы', 'history' => 'История', 'users' => 'Пользователи'];
    echo '<div class="top"><b>Евразия Сити Транс</b>';
    foreach ($nav as $k => $l) {
        $href = $k === 'pages' ? '/admin/builder' : '/admin/?a=' . $k;
        echo '<a href="' . $href . '"' . ($action === $k || ($k === 'home' && !isset($nav[$action])) ? ' class="on"' : '') . '>' . $l . '</a>';
    }
    echo '<form method="post" action="/admin/?a=logout">' . csrf() . '<button>Выйти (' . h(me()['email']) . ')</button></form></div><main>';
    if ($flash !== '') echo '<div class="flash">' . h($flash) . '</div>';
}
function layout_end(): void { echo '</main></body></html>'; }
