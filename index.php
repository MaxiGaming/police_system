<?php
/**
 * Police Management System
 * Hauptdatei / Router
 *
 * Lege diese Datei + den gesamten Ordner auf deinen Webserver (Apache/Nginx + PHP 8.0+).
 * Beim ersten Aufruf wirst du automatisch zum Setup-Wizard weitergeleitet.
 */

define('APP_ROOT', __DIR__);
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';

session_name('POLIZEI_SYS');
session_start();

// ── Wartungsmodus ─────────────────────────────────────────────────
$cfg = loadConfig();
$wartung = ($cfg['system']['wartungsmodus'] ?? 'false') === 'true';
if ($wartung) {
    $isAdminSession = false;
    sessionStart();
    if (!empty($_SESSION['user'])) {
        $perms = $_SESSION['user']['permissions'] ?? '';
        $isAdminSession = ($perms === 'all');
    }
    // Login-POST immer erlauben damit Admin sich einloggen kann
    $isLoginPage = ($_GET['page'] ?? '') === 'login';
    $isLogoutAction = ($_GET['action'] ?? '') === 'logout';
    if (!$isAdminSession && !$isLoginPage && !$isLogoutAction) {
        $wartungMsg = htmlspecialchars($cfg['system']['wartung_nachricht'] ?? 'Das System wird gewartet. Bitte später erneut versuchen.');
        $sysName    = htmlspecialchars($cfg['system']['name'] ?? 'Polizei System');
        http_response_code(503);
        echo <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Wartung — {$sysName}</title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  body{background:#0f1117;color:#f0f2f8;font-family:'Inter',-apple-system,sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:2rem}
  .box{text-align:center;max-width:480px}
  .icon{font-size:64px;margin-bottom:24px;display:block}
  h1{font-size:28px;font-weight:700;margin-bottom:12px;letter-spacing:-.5px}
  .msg{font-size:15px;color:#94a3b8;line-height:1.7;margin-bottom:32px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:18px 22px}
  .sub{font-size:13px;color:#4b5563}
  a{color:#4f8ef7;text-decoration:none;font-size:13px}
  a:hover{text-decoration:underline}
  .gear{display:inline-block;animation:spin 3s linear infinite;font-size:56px;margin-bottom:20px}
  @keyframes spin{from{transform:rotate(0deg)}to{transform:rotate(360deg)}}
</style>
</head>
<body>
<div class="box">
  <div class="gear">⚙️</div>
  <h1>{$sysName}</h1>
  <div class="msg">{$wartungMsg}</div>
  <p class="sub">Das System befindet sich derzeit im Wartungsmodus.</p>
  <br>
  <a href="index.php?page=login">→ Als Administrator anmelden</a>
</div>
</body>
</html>
HTML;
        exit;
    }
}

// Logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    logout();
    header('Location: index.php?page=login');
    exit;
}

// Setup noch nicht abgeschlossen?
if (!isSetupDone()) {
    header('Location: pages/setup.php?step=1');
    exit;
}

// Nicht eingeloggt → Login
$page = $_GET['page'] ?? 'dashboard';
if (!isLoggedIn() && $page !== 'login') {
    header('Location: index.php?page=login');
    exit;
}
if (isLoggedIn() && $page === 'login') {
    header('Location: index.php?page=dashboard');
    exit;
}

// Seitenrouting
$allowed = ['dashboard','akten','gesetze','benutzer','rollen','lizenzen','fahndung','log','update','einstellungen','login'];
if (!in_array($page, $allowed)) $page = 'dashboard';

$file = __DIR__ . '/pages/' . $page . '.php';
if (!file_exists($file)) {
    http_response_code(404);
    die('Seite nicht gefunden.');
}

require $file;
