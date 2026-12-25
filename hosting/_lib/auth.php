<?php
// Общая сессия админки (вход один для /admin и конструктора страниц).
declare(strict_types=1);
require_once __DIR__ . '/site.php';

if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0750, true);
session_name('ECT_ADMIN');
session_set_cookie_params(['lifetime' => 0, 'path' => '/admin', 'secure' => !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https', 'httponly' => true, 'samesite' => 'Strict']);
session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
const SESSION_IDLE = 4 * 3600;
if (!empty($_SESSION['user']) && (time() - ($_SESSION['seen'] ?? 0)) > SESSION_IDLE) { $_SESSION = []; session_regenerate_id(true); }
if (!empty($_SESSION['user'])) $_SESSION['seen'] = time();

function me(): ?array { return $_SESSION['user'] ?? null; }
function csrf_ok(): bool { return hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')); }
function csrf(): string { return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">'; }
