<?php
require_once __DIR__ . '/../includes/config.php';

$error = '';
$step = (int)($_GET['step'] ?? 1);
$cfg = loadConfig();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $step = (int)($_POST['step'] ?? 1);

    if ($step === 1) {
        $existing = $cfg;
        $existing['system']['name'] = trim($_POST['system_name'] ?? 'Polizei System');
        saveConfig($existing);
        header('Location: setup.php?step=2'); exit;
    }

    if ($step === 2) {
        $mode = 'db';
        $existing = $cfg;
        $existing['system']['db_mode'] = $mode;
        if ($mode === 'db') {
            $existing['database'] = [
                'host' => trim($_POST['db_host'] ?? '127.0.0.1'),
                'port' => trim($_POST['db_port'] ?? '3306'),
                'name' => trim($_POST['db_name'] ?? 'polizei_system'),
                'user' => trim($_POST['db_user'] ?? 'root'),
                'pass' => $_POST['db_pass'] ?? '',
            ];
            $result = dbInstall($existing['database']);
            if (!$result['success']) {
                $error = 'Datenbankfehler: ' . htmlspecialchars($result['error']);
                $step = 2;
            } else {
                saveConfig($existing);
                header('Location: setup.php?step=3'); exit;
            }
        } else {
            saveConfig($existing);
            header('Location: setup.php?step=3'); exit;
        }
    }

    if ($step === 3) {
        $existing = $cfg;
        $existing['system']['modul_akten']    = ($_POST['modul_akten']    ?? '0') === '1' ? 'true' : 'false';
        $existing['system']['modul_gesetze']  = ($_POST['modul_gesetze']  ?? '0') === '1' ? 'true' : 'false';
        $existing['system']['modul_benutzer'] = ($_POST['modul_benutzer'] ?? '0') === '1' ? 'true' : 'false';
        $existing['system']['log_aktionen']   = ($_POST['log_aktionen']   ?? '0') === '1' ? 'true' : 'false';
        saveConfig($existing);
        header('Location: setup.php?step=4'); exit;
    }

    if ($step === 4) {
        $cfg    = loadConfig();
        $dbMode = $cfg['system']['db_mode'] ?? 'manual';
        $name   = trim($_POST['admin_name']  ?? '');
        $badge  = trim($_POST['admin_badge'] ?? '');
        $pass   = $_POST['admin_pass']  ?? '';
        $pass2  = $_POST['admin_pass2'] ?? '';

        if (!$name || !$badge || !$pass) {
            $error = 'Alle Felder sind Pflichtfelder.';
        } elseif ($pass !== $pass2) {
            $error = 'Passwörter stimmen nicht überein.';
        } elseif (strlen($pass) < 6) {
            $error = 'Passwort muss mindestens 6 Zeichen lang sein.';
        } else {
            if ($dbMode === 'db') {
                $pdo = getDB();
                if (!$pdo) {
                    $error = 'Datenbankverbindung fehlgeschlagen. Gehe zurück zu Schritt 2 und prüfe die Zugangsdaten.';
                } else {
                    $roleId = $pdo->query("SELECT id FROM rollen WHERE permissions='all' LIMIT 1")->fetchColumn() ?: 1;
                    $exists = $pdo->prepare("SELECT id FROM benutzer WHERE badge=?");
                    $exists->execute([$badge]);
                    if ($exists->fetch()) {
                        $error = 'Dienstnummer bereits vergeben.';
                    } else {
                        $pdo->prepare("INSERT INTO benutzer (name, badge, passwort, rollen_id, status) VALUES (?,?,?,?,?)")
                            ->execute([$name, $badge, password_hash($pass, PASSWORD_BCRYPT), $roleId, 'aktiv']);
                        markSetupDone();
                        header('Location: setup.php?step=5'); exit;
                    }
                }
            } else {
                // Sollte nicht vorkommen da nur DB-Modus erlaubt
                $error = 'Datenbankverbindung erforderlich.';
            }
        }
    }

    if ($step === 5) {
        header('Location: ../index.php'); exit;
    }
}

$cfg        = loadConfig();
$systemName = $cfg['system']['name'] ?? 'Polizei System';
$dbMode     = $cfg['system']['db_mode'] ?? 'manual';
$steps      = ['Willkommen', 'Datenbank', 'Module', 'Admin-Account', 'Fertig'];
$totalSteps = count($steps);

function stepCircle(int $i, int $current): string {
    if ($i < $current) return '<div class="step-circle done">✓</div>';
    if ($i === $current) return '<div class="step-circle active">' . $i . '</div>';
    return '<div class="step-circle pending">' . $i . '</div>';
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Setup — <?= htmlspecialchars($systemName) ?></title>
<link rel="stylesheet" href="../assets/css/main.css">
<link rel="icon" type="image/png" href="../assets/favicon.png">
<link rel="icon" type="image/svg+xml" href="../assets/favicon.svg">
</head>
<body>
<div class="setup-wrap">
  <div class="setup-box">
    <div class="setup-brand">
      <div><span class="setup-brand-tag">Setup</span></div>
      <div class="setup-title">Police Management System</div>
      <div class="setup-sub">Ersteinrichtung — Schritt <?= $step ?> von <?= $totalSteps ?></div>
    </div>

    <div class="setup-steps">
      <?php for ($i = 1; $i <= $totalSteps; $i++):
        echo stepCircle($i, $step);
        if ($i < $totalSteps) echo '<div class="step-line ' . ($i < $step ? 'done' : 'pending') . '"></div>';
      endfor; ?>
    </div>

    <div class="setup-card">
      <?php if ($error): ?><div class="alert alert-error"><?= $error ?></div><?php endif; ?>

      <?php if ($step === 1): ?>
      <!-- ── Schritt 1: Systemname ──────────────────────────── -->
      <h2 style="color:var(--text);font-size:18px;margin-bottom:8px">Willkommen</h2>
      <p style="color:var(--text2);font-size:13px;margin-bottom:20px;line-height:1.7">Dieser Assistent richtet dein Polizei-Verwaltungssystem ein. Gib dem System zuerst einen Namen.</p>
      <form method="POST">
        <input type="hidden" name="step" value="1">
        <div class="form-group">
          <label class="form-label">Systemname</label>
          <input type="text" name="system_name" class="form-control" value="<?= htmlspecialchars($systemName) ?>" required>
        </div>
        <div class="setup-nav"><span></span>
          <button type="submit" class="btn btn-primary">Weiter →</button>
        </div>
      </form>

      <?php elseif ($step === 2): ?>
      <!-- ── Schritt 2: Datenbank ───────────────────────────── -->
      <h2 style="color:var(--text);font-size:18px;margin-bottom:8px">Datenbankanbindung</h2>
      <form method="POST" id="db-form">
        <input type="hidden" name="step" value="2">
        <input type="hidden" name="db_mode" value="db">
        <div class="db-mode-grid">
          <button type="button" class="db-mode-btn <?= $dbMode==='manual'?'selected':'' ?>" data-mode="manual" onclick="setDbMode('manual')"> Manuell<br><small style="font-size:11px;font-weight:400">Ohne Datenbank</small></button>
          <button type="button" class="db-mode-btn <?= $dbMode==='db'?'selected':'' ?>" data-mode="db" onclick="setDbMode('db')">🗄️ Datenbank<br><small style="font-size:11px;font-weight:400">MySQL/MariaDB</small></button>
        </div>
        <div id="db-fields">
          <div class="form-grid">
            <div class="form-group full">
              <label class="form-label">Datenbankname</label>
              <input type="text" name="db_name" class="form-control" value="<?= htmlspecialchars($cfg['database']['name'] ?? 'polizei_system') ?>">
            </div>
            <div class="form-group">
              <label class="form-label">Host</label>
              <input type="text" name="db_host" class="form-control" value="<?= htmlspecialchars($cfg['database']['host'] ?? '127.0.0.1') ?>" placeholder="127.0.0.1">
            </div>
            <div class="form-group">
              <label class="form-label">Port</label>
              <input type="text" name="db_port" class="form-control" value="<?= htmlspecialchars($cfg['database']['port'] ?? '3306') ?>">
            </div>
            <div class="form-group">
              <label class="form-label">Benutzer</label>
              <input type="text" name="db_user" class="form-control" value="<?= htmlspecialchars($cfg['database']['user'] ?? 'root') ?>">
            </div>
            <div class="form-group">
              <label class="form-label">Passwort</label>
              <input type="password" name="db_pass" class="form-control">
            </div>
          </div>
          <p style="color:var(--text3);font-size:11px;margin-top:6px"> Tipp: Als Host immer <code style="color:var(--blue)">127.0.0.1</code> verwenden wenn DB und Webserver auf demselben Server laufen.</p>
        </div>

        <div class="setup-nav">
          <a href="setup.php?step=1" class="btn btn-secondary">← Zurück</a>
          <button type="submit" class="btn btn-primary">Weiter →</button>
        </div>
      </form>

      <?php elseif ($step === 3): ?>
      <!-- ── Schritt 3: Module ──────────────────────────────── -->
      <h2 style="color:var(--text);font-size:18px;margin-bottom:8px">Module aktivieren</h2>
      <p style="color:var(--text2);font-size:13px;margin-bottom:18px">Wähle, welche Bereiche in deinem System verfügbar sein sollen.</p>
      <?php $modules = [
        ['modul_akten',   'Aktensystem',        'Personen, Vorfälle und Dokumente verwalten', ''],
        ['modul_gesetze', 'Gesetzesverwaltung', 'Paragraphen eintragen und bearbeiten',       ''],
        ['modul_benutzer','Benutzerverwaltung', 'Benutzerkonten und Rollen verwalten',        ''],
        ['log_aktionen',  'Aktionsprotokoll',   'Alle Aktionen protokollieren',               ''],
      ]; ?>
      <form method="POST">
        <input type="hidden" name="step" value="3">
        <?php foreach ($modules as [$key,$name,$desc,$icon]):
          $isActive = ($cfg['system'][$key] ?? 'true') !== 'false'; ?>
        <input type="hidden" name="<?= $key ?>" id="input-<?= $key ?>" value="<?= $isActive?'1':'0' ?>">
        <div class="module-item <?= $isActive?'active':'' ?>" onclick="toggleModule(this,'<?= $key ?>')">
          <span class="module-icon"><?= $icon ?></span>
          <div class="module-text"><div class="module-name"><?= $name ?></div><div class="module-desc"><?= $desc ?></div></div>
          <div class="module-check"><?= $isActive?'✓':'' ?></div>
        </div>
        <?php endforeach; ?>
        <div class="setup-nav">
          <a href="setup.php?step=2" class="btn btn-secondary">← Zurück</a>
          <button type="submit" class="btn btn-primary">Weiter →</button>
        </div>
      </form>

      <?php elseif ($step === 4): ?>
      <!-- ── Schritt 4: Admin-Account ───────────────────────── -->
      <h2 style="color:var(--text);font-size:18px;margin-bottom:8px">Administrator anlegen</h2>
      <p style="color:var(--text2);font-size:13px;margin-bottom:20px;line-height:1.7">Erstelle den ersten Administrator-Account. Mit diesem Account kannst du dich direkt nach dem Setup anmelden.</p>
      <form method="POST">
        <input type="hidden" name="step" value="4">
        <div class="form-grid">
          <div class="form-group full">
            <label class="form-label">Name *</label>
            <input type="text" name="admin_name" class="form-control" placeholder="z.B. Max Mustermann" required value="<?= htmlspecialchars($_POST['admin_name'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Dienstnummer *</label>
            <input type="text" name="admin_badge" class="form-control" placeholder="z.B. B-001" required value="<?= htmlspecialchars($_POST['admin_badge'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Passwort * <span style="color:var(--text3);font-size:11px">(mind. 6 Zeichen)</span></label>
            <input type="password" name="admin_pass" class="form-control" required minlength="6">
          </div>
          <div class="form-group">
            <label class="form-label">Passwort wiederholen *</label>
            <input type="password" name="admin_pass2" class="form-control" required minlength="6">
          </div>
        </div>
        <div style="background:var(--blue-bg);border:1px solid var(--blue-bd);border-radius:var(--radius);padding:12px 14px;margin-top:4px;font-size:12px;color:var(--blue)">
           Dieser Account erhält automatisch die Rolle <strong>Administrator</strong> mit Vollzugriff auf alle Bereiche.
        </div>
        <div class="setup-nav">
          <a href="setup.php?step=3" class="btn btn-secondary">← Zurück</a>
          <button type="submit" class="btn btn-primary">Account erstellen &amp; fertigstellen</button>
        </div>
      </form>

      <?php elseif ($step === 5): ?>
      <!-- ── Schritt 5: Fertig ──────────────────────────────── -->
      <div style="text-align:center">
        <div style="font-size:52px;margin-bottom:14px"></div>
        <h2 style="color:var(--text);font-size:20px;margin-bottom:8px">Einrichtung abgeschlossen!</h2>
        <p style="color:var(--text2);font-size:13px;margin-bottom:24px;line-height:1.7">
          Dein System <strong style="color:var(--blue)"><?= htmlspecialchars($cfg['system']['name']??'') ?></strong> ist bereit.<br>
          Melde dich jetzt mit deinem Admin-Account an.
        </p>
        <form method="POST">
          <input type="hidden" name="step" value="5">
          <button type="submit" class="btn btn-primary" style="font-size:15px;padding:12px 32px">Zum Login →</button>
        </form>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<script src="../assets/js/app.js"></script>
</body>
</html>