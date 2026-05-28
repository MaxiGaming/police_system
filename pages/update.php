<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
requireLogin();

// Nur Admins
$user = getCurrentUser();
if (($user['permissions'] ?? '') !== 'all') {
    ob_start(); ?>
    <div style="text-align:center;padding:64px;color:var(--text3)">
      <div style="color:var(--red)"><?= icon('key',48) ?></div>
      <h2 style="color:var(--text);margin:16px 0 8px">Kein Zugriff</h2>
      <p>Nur Administratoren können Updates installieren.</p>
    </div>
    <?php $content = ob_get_clean();
    renderLayout('System-Updates', $content, 'update'); exit;
}

define('CURRENT_VERSION', '1.0.0');
define('VERSION_FILE', __DIR__ . '/../.version');

$cfg        = loadConfig();
$updateUrl  = 'https://updates.rheinlandnetzwerk.de';
$dbMode     = $cfg['system']['db_mode'] ?? 'manual';

// Version aus Datei lesen
$installedVersion = file_exists(VERSION_FILE) ? trim(file_get_contents(VERSION_FILE)) : CURRENT_VERSION;

$msg      = '';
$manifest = null;
$error    = '';

// ── Als installiert markieren (manueller Download) ────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'mark_installed') {
    $version  = preg_replace('/[^0-9.]/', '', $_POST['version'] ?? '');
    $sqlStmts = json_decode($_POST['sql_stmts'] ?? '[]', true);
    if ($version) {
        // SQL ausführen
        $sqlErrors = [];
        if ($dbMode === 'db' && $sqlStmts) {
            $pdo = getDB();
            if ($pdo) {
                foreach ($sqlStmts as $sql) {
                    try { $pdo->exec(trim($sql)); } catch (Exception $e) { $sqlErrors[] = $e->getMessage(); }
                }
            }
        }
        file_put_contents(VERSION_FILE, $version);
        logAction("Update manuell markiert: v$version", 'System');
        setFlash("Update v$version als installiert markiert" . ($sqlErrors ? ' (mit SQL-Hinweisen)' : '') . '.');
        header('Location: index.php?page=update'); exit;
    }
}

// ── Update installieren ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'install') {
    $version  = preg_replace('/[^0-9.]/', '', $_POST['version'] ?? '');
    $sqlStmts = json_decode($_POST['sql_stmts'] ?? '[]', true);
    $files    = json_decode($_POST['files'] ?? '[]', true);

    if (!$version || !$updateUrl) {
        setFlash('Keine Version oder Update-URL angegeben.', 'error');
        header('Location: index.php?page=update'); exit;
    }

    $errors = []; $installed = [];

    // Backup erstellen
    $backupDir = __DIR__ . '/../backups/' . date('Y-m-d_H-i-s') . '_v' . $installedVersion;
    @mkdir($backupDir, 0755, true);

    // Dateien herunterladen und installieren
    foreach ($files as $file) {
        $file = str_replace(['..', '\\'], '', $file);
        $url  = "$updateUrl/?api=1&action=download&version=$version&file=" . urlencode($file);
        $content = @file_get_contents($url);
        if ($content === false || strlen($content) < 10) {
            $errors[] = "Datei nicht heruntergeladen: $file";
            continue;
        }
        $dest = __DIR__ . '/../' . $file;
        // Backup der alten Datei
        if (file_exists($dest)) {
            $backupPath = $backupDir . '/' . str_replace('/', '_', $file);
            @copy($dest, $backupPath);
        }
        // Ordner anlegen falls nötig
        @mkdir(dirname($dest), 0755, true);
        if (file_put_contents($dest, $content) !== false) {
            $installed[] = $file;
        } else {
            $errors[] = "Schreibfehler: $file";
        }
    }

    // SQL ausführen
    $sqlErrors = [];
    if ($dbMode === 'db' && $sqlStmts) {
        $pdo = getDB();
        if ($pdo) {
            foreach ($sqlStmts as $sql) {
                try { $pdo->exec(trim($sql)); } catch (Exception $e) { $sqlErrors[] = $e->getMessage(); }
            }
        }
    }

    // Version aktualisieren
    if (empty($errors)) {
        file_put_contents(VERSION_FILE, $version);
        $installedVersion = $version;
        logAction("Update installiert: v$version", 'System', count($installed).' Dateien aktualisiert');
    }

    ob_start(); ?>
    <div class="page-header"><h1 class="page-title"><?= icon('check',20) ?> Update v<?= htmlspecialchars($version) ?></h1></div>
    <?php if (empty($errors)): ?>
    <div class="alert alert-success"><?= icon('check',14) ?> Update erfolgreich installiert! Bitte Seite neu laden.</div>
    <?php else: ?>
    <div class="alert alert-error"><?= icon('alert',14) ?> Update mit Fehlern abgeschlossen.</div>
    <?php endif; ?>
    <div class="card">
      <div class="card-title">Installierte Dateien (<?= count($installed) ?>)</div>
      <?php foreach ($installed as $f): ?>
      <div style="font-size:12.5px;color:var(--green);padding:3px 0;display:flex;align-items:center;gap:8px"><?= icon('check',12) ?> <?= htmlspecialchars($f) ?></div>
      <?php endforeach; ?>
      <?php foreach ($errors as $e): ?>
      <div style="font-size:12.5px;color:var(--red);padding:3px 0;display:flex;align-items:center;gap:8px"><?= icon('alert',12) ?> <?= htmlspecialchars($e) ?></div>
      <?php endforeach; ?>
    </div>
    <?php if ($sqlErrors): ?>
    <div class="card" style="margin-top:14px">
      <div class="card-title" style="color:var(--amber)">SQL-Hinweise</div>
      <?php foreach ($sqlErrors as $e): ?>
      <div style="font-size:12px;color:var(--amber);padding:3px 0"><?= htmlspecialchars($e) ?></div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div style="margin-top:20px">
      <a href="index.php?page=update" class="btn btn-primary">Zurück zu Updates</a>
      <a href="index.php?page=dashboard" class="btn btn-secondary" style="margin-left:8px">Zum Dashboard</a>
    </div>
    <?php
    $content = ob_get_clean();
    renderLayout('Update installiert', $content, 'update'); exit;
}

// ── Manifest laden ─────────────────────────────────────────────────
if ($updateUrl) {
    $ctx = stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true]]);
    $raw = @file_get_contents("$updateUrl/?api=1&action=manifest", false, $ctx);
    if ($raw) {
        $manifest = json_decode($raw, true);
        if (!$manifest) $error = 'Ungültiges Manifest vom Update-Server.';
    } else {
        $error = 'Update-Server nicht erreichbar.';
    }
}

// Verfügbare Updates filtern
$availableUpdates = [];
if ($manifest) {
    foreach ($manifest['updates'] ?? [] as $update) {
        if (version_compare($update['version'], $installedVersion, '>')) {
            $availableUpdates[] = $update;
        }
    }
}

ob_start(); ?>
<div class="page-header">
  <h1 class="page-title" style="display:flex;align-items:center;gap:10px">
    <?= icon('settings',20) ?> System-Updates
  </h1>
  <div style="display:flex;align-items:center;gap:12px">
    <span style="font-size:12px;color:var(--text3)">Installierte Version: <strong style="color:var(--text)"><?= htmlspecialchars($installedVersion) ?></strong></span>
    <?php if ($manifest): ?>
    <span style="font-size:12px;color:var(--text3)">Aktuellste Version: <strong style="color:<?= $availableUpdates?'var(--green)':'var(--text)' ?>"><?= htmlspecialchars($manifest['latest']) ?></strong></span>
    <?php endif; ?>
  </div>
</div>

<?php $flash = getFlash(); if ($flash): ?>
<div class="alert alert-<?= $flash['type'] ?>"><?= icon($flash['type']==='error'?'alert':'check',14) ?> <?= htmlspecialchars($flash['msg']) ?></div>
<?php endif; ?>



<?php if ($error): ?>
<div class="alert alert-error"><?= icon('alert',14) ?> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if (!$updateUrl): ?>
<div style="text-align:center;padding:48px;color:var(--text3)">
  <?= icon('settings',36) ?>
  <p style="margin-top:12px">Gib oben die Update-Server URL ein um nach Updates zu suchen.</p>
</div>
<?php elseif (!$availableUpdates && $manifest): ?>
<div class="card" style="text-align:center;padding:32px">
  <div style="color:var(--green);margin-bottom:12px"><?= icon('check',36) ?></div>
  <h3 style="color:var(--text);margin-bottom:8px">System ist aktuell</h3>
  <p style="color:var(--text3);font-size:13.5px">Version <?= htmlspecialchars($installedVersion) ?> ist die neueste verfügbare Version.</p>
</div>
<?php endif; ?>

<!-- Verfügbare Updates -->
<?php foreach ($availableUpdates as $update): ?>
<div class="card" style="margin-bottom:16px;border-color:var(--green-bd)">
  <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap">
    <div style="flex:1">
      <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
        <span style="font-size:18px;font-weight:700;color:var(--green)">v<?= htmlspecialchars($update['version']) ?></span>
        <span class="badge badge-green">Verfügbar</span>
        <span style="font-size:12px;color:var(--text3)"><?= htmlspecialchars($update['datum'] ?? '') ?></span>
      </div>
      <div style="font-size:15px;font-weight:600;color:var(--text);margin-bottom:8px"><?= htmlspecialchars($update['titel']) ?></div>
      <p style="font-size:13.5px;color:var(--text2);margin-bottom:12px"><?= htmlspecialchars($update['beschreibung']) ?></p>
      <?php if (!empty($update['changelog'])): ?>
      <div style="display:flex;flex-wrap:wrap;gap:6px">
        <?php foreach ($update['changelog'] as $item): ?>
        <span style="font-size:12px;padding:3px 10px;background:var(--bg3);border:1px solid var(--border);border-radius:20px;color:var(--text2);display:inline-flex;align-items:center;gap:5px">
          <?= icon('check',11) ?> <?= htmlspecialchars($item) ?>
        </span>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if (!empty($update['sql'])): ?>
      <details style="margin-top:12px">
        <summary style="font-size:12px;color:var(--text3);cursor:pointer">SQL-Änderungen (<?= count($update['sql']) ?>)</summary>
        <?php foreach ($update['sql'] as $sql): ?>
        <div style="font-size:11px;color:var(--text3);font-family:var(--font-mono);padding:4px 0;border-bottom:1px solid var(--border)"><?= htmlspecialchars(mb_substr($sql,0,120)) ?>…</div>
        <?php endforeach; ?>
      </details>
      <?php endif; ?>
    </div>
    <div>
      <div style="display:flex;flex-direction:column;gap:8px">
        <form method="POST" onsubmit="return confirm('Update v<?= htmlspecialchars($update['version']) ?> installieren?\n\nEin Backup wird automatisch erstellt.')">
          <input type="hidden" name="_action" value="install">
          <input type="hidden" name="version" value="<?= htmlspecialchars($update['version']) ?>">
          <input type="hidden" name="sql_stmts" value='<?= htmlspecialchars(json_encode($update['sql'] ?? [])) ?>'>
          <input type="hidden" name="files" value='<?= htmlspecialchars(json_encode($update['dateien'] ?? [])) ?>'>
          <button type="submit" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:7px;white-space:nowrap;width:100%;justify-content:center">
            <?= icon('check',15) ?> Automatisch installieren
          </button>
        </form>
        <button onclick="openModal('modal-manual-<?= htmlspecialchars($update['version']) ?>')"
                class="btn btn-secondary" style="display:inline-flex;align-items:center;gap:7px;white-space:nowrap;width:100%;justify-content:center">
          <?= icon('file',14) ?> Manuell herunterladen
        </button>
        <div style="font-size:11px;color:var(--text3);text-align:center">Backup wird automatisch erstellt</div>
      </div>

      <!-- Modal: Manuelle Dateien -->
      <div class="modal-overlay" id="modal-manual-<?= htmlspecialchars($update['version']) ?>" style="display:none">
        <div class="modal" style="max-width:560px">
          <div class="modal-header">
            <span class="modal-title"><?= icon('file',16) ?> Manueller Download v<?= htmlspecialchars($update['version']) ?></span>
            <button class="modal-close" onclick="closeModal('modal-manual-<?= htmlspecialchars($update['version']) ?>')"><?= icon('x',16) ?></button>
          </div>
          <div class="alert alert-info" style="margin-bottom:16px">
            <?= icon('alert',14) ?> Das Update wird erst als installiert markiert wenn du den <strong>automatischen Installer</strong> verwendest. Manuell heruntergeladene Dateien musst du selbst hochladen.
          </div>
          <div style="display:flex;flex-direction:column;gap:6px;max-height:400px;overflow-y:auto">
            <?php foreach ($update['dateien'] ?? [] as $datei): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;padding:9px 12px;background:var(--bg3);border:1px solid var(--border);border-radius:8px">
              <span style="font-size:13px;color:var(--text2);font-family:var(--font-mono)"><?= htmlspecialchars($datei) ?></span>
              <a href="<?= $updateUrl ?>/?api=1&action=download&version=<?= urlencode($update['version']) ?>&file=<?= urlencode($datei) ?>"
                 target="_blank" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:5px;flex-shrink:0">
                <?= icon('file',12) ?> Download
              </a>
            </div>
            <?php endforeach; ?>
          </div>
          <div style="margin-top:16px;padding-top:16px;border-top:1px solid var(--border)">
            <p style="font-size:12.5px;color:var(--text3);margin-bottom:12px">Nach dem manuellen Hochladen aller Dateien hier als installiert markieren:</p>
            <form method="POST">
              <input type="hidden" name="_action" value="mark_installed">
              <input type="hidden" name="version" value="<?= htmlspecialchars($update['version']) ?>">
              <input type="hidden" name="sql_stmts" value='<?= htmlspecialchars(json_encode($update['sql'] ?? [])) ?>'>
              <button type="submit" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:7px">
                <?= icon('check',15) ?> Als installiert markieren & SQL ausführen
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php endforeach; ?>

<?php if ($manifest && !empty($manifest['updates'])): ?>
<!-- Alle Versionen -->
<details style="margin-top:8px">
  <summary class="btn btn-secondary btn-sm" style="cursor:pointer;display:inline-flex;align-items:center;gap:6px;list-style:none">
    <?= icon('list',13) ?> Alle Versionen anzeigen
  </summary>
  <div style="margin-top:12px;display:flex;flex-direction:column;gap:8px">
    <?php foreach (array_reverse($manifest['updates']) as $update): ?>
    <div class="card" style="padding:14px 18px">
      <div style="display:flex;align-items:center;gap:10px">
        <span style="font-weight:700;color:<?= version_compare($update['version'],$installedVersion,'<=')?'var(--text3)':'var(--green)' ?>">v<?= htmlspecialchars($update['version']) ?></span>
        <?php if (version_compare($update['version'],$installedVersion,'<=')): ?>
        <span class="badge badge-gray">Installiert</span>
        <?php else: ?>
        <span class="badge badge-green">Verfügbar</span>
        <?php endif; ?>
        <span style="font-size:13px;color:var(--text2)"><?= htmlspecialchars($update['titel']) ?></span>
        <span style="font-size:12px;color:var(--text3);margin-left:auto"><?= htmlspecialchars($update['datum'] ?? '') ?></span>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</details>
<?php endif; ?>

<?php
$content = ob_get_clean();
renderLayout('System-Updates', $content, 'update');