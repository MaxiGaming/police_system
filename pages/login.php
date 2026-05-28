<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';

if (isLoggedIn()) { header('Location: ../index.php'); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $badge = trim($_POST['badge'] ?? '');
    $pass  = $_POST['password'] ?? '';
    if (login($badge, $pass)) {
        header('Location: ../index.php'); exit;
    }
    $error = 'Ungültige Dienstnummer oder Passwort.';
}

$cfg = loadConfig();
$systemName = htmlspecialchars($cfg['system']['name'] ?? 'Polizei System');
$dbMode = $cfg['system']['db_mode'] ?? 'manual';
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Anmelden — <?= $systemName ?></title>
<link rel="stylesheet" href="../assets/css/main.css">
<link rel="icon" type="image/png" href="../assets/favicon.png">
<link rel="icon" type="image/svg+xml" href="../assets/favicon.svg">
</head>
<body>
<div class="login-wrap">
  <div class="login-box">
    <div style="text-align:center;margin-bottom:24px">
      <div style="font-size:11px;letter-spacing:3px;color:var(--blue);text-transform:uppercase;margin-bottom:8px">Polizei</div>
      <div class="login-title"><?= $systemName ?></div>
      <div class="login-sub">Bitte mit Dienstnummer und Passwort anmelden.</div>
    </div>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <div class="login-card">
      <form method="POST">
        <div class="form-group">
          <label class="form-label">Dienstnummer</label>
          <input type="text" name="badge" class="form-control" placeholder="z.B. B-001" autofocus required>
        </div>
        <div class="form-group">
          <label class="form-label">Passwort</label>
          <input type="password" name="password" class="form-control" placeholder="••••••••" required>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;margin-top:8px">Anmelden</button>
      </form>
    </div>
    <?php if ($dbMode === 'manual'): ?>
    <div class="login-hint">Demo: <code>B-001</code> / <code>admin</code></div>
    <?php endif; ?>
  </div>
</div>
<script src="../assets/js/app.js"></script>
</body>
</html>
