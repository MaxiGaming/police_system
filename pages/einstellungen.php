<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
requireLogin();
requirePermission('einstellungen');

$cfg = loadConfig();
$msg = '';

// Favicon löschen
if (isset($_GET['delete_favicon'])) {
    $fp = __DIR__ . '/../assets/favicon.png';
    if (file_exists($fp)) unlink($fp);
    setFlash('Favicon entfernt.');
    header('Location: index.php?page=einstellungen'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['_action'] ?? 'save';

    // Favicon hochladen
    if ($action === 'upload_favicon') {
        $file = $_FILES['favicon'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            setFlash('Fehler beim Upload.', 'error');
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            setFlash('Datei zu groß (max. 2MB).', 'error');
        } elseif (!in_array($file['type'], ['image/png','image/jpeg','image/webp','image/x-icon','image/vnd.microsoft.icon'])) {
            setFlash('Ungültiges Dateiformat. Bitte PNG verwenden.', 'error');
        } else {
            $dest = __DIR__ . '/../assets/favicon.png';
            // Falls kein PNG, konvertieren wir nicht — einfach als favicon.png speichern
            if (move_uploaded_file($file['tmp_name'], $dest)) {
                setFlash('Favicon erfolgreich hochgeladen.');
            } else {
                setFlash('Speichern fehlgeschlagen. Prüfe Schreibrechte auf assets/.', 'error');
            }
        }
        header('Location: index.php?page=einstellungen'); exit;
    }

    // Wartungsmodus
    if ($action === 'save_wartung') {
        $wartungAction = $_POST['wartung_action'] ?? '';
        $cfg['system']['wartungsmodus']     = $wartungAction === 'aktivieren' ? 'true' : 'false';
        $cfg['system']['wartung_nachricht'] = trim($_POST['wartung_nachricht'] ?? '');
        saveConfig($cfg);
        logAction('Wartungsmodus '.($wartungAction==='aktivieren'?'aktiviert':'deaktiviert'), 'System');
        setFlash('Wartungsmodus '.($wartungAction==='aktivieren'?'aktiviert':'deaktiviert').'.');
        header('Location: index.php?page=einstellungen'); exit;
    }

    if ($action === 'save') {
        $cfg['system']['name']           = trim($_POST['system_name'] ?? $cfg['system']['name']);
        $cfg['system']['website']        = trim($_POST['website'] ?? $cfg['system']['website'] ?? '');
        $cfg['system']['modul_akten']    = isset($_POST['modul_akten'])    ? 'true' : 'false';
        $cfg['system']['modul_gesetze']  = isset($_POST['modul_gesetze'])  ? 'true' : 'false';
        $cfg['system']['modul_benutzer'] = isset($_POST['modul_benutzer']) ? 'true' : 'false';
        $cfg['system']['log_aktionen']   = isset($_POST['log_aktionen'])   ? 'true' : 'false';
        saveConfig($cfg);
        logAction('Systemeinstellungen gespeichert', 'Einstellungen');
        $msg = 'success:Einstellungen gespeichert.';
    }

    if ($action === 'reset_setup') {
        resetSetup();
        session_destroy();
        header('Location: pages/setup.php?step=1'); exit;
    }
}

$sql = getInstallSQL();
$dbMode = $cfg['system']['db_mode'] ?? 'manual';

ob_start(); ?>
<div class="page-header">
  <h1 class="page-title">Einstellungen</h1>
</div>

<?php if ($msg): [$type,$text] = explode(':',$msg,2); echo '<div class="alert alert-' . ($type==='error'?'error':'success') . '">' . htmlspecialchars($text) . '</div>'; endif; ?>

<form method="POST" style="max-width:640px">
  <input type="hidden" name="_action" value="save">

  <!-- Allgemein -->
  <div class="card">
    <div class="card-title">Allgemein</div>
    <div class="form-group">
      <label class="form-label">Systemname</label>
      <input type="text" name="system_name" class="form-control" value="<?= htmlspecialchars($cfg['system']['name'] ?? '') ?>">
    </div>
    <div class="form-group">
      <label class="form-label">Website-URL <span style="color:var(--text3);font-size:11px">(erscheint in Benutzer-Zugangsdaten)</span></label>
      <input type="text" name="website" class="form-control" value="<?= htmlspecialchars($cfg['system']['website'] ?? 'test.rheinlandnetzwerk.de') ?>" placeholder="z.B. polizei.meinserver.de">
    </div>
  </div>

  <!-- Favicon -->
  <div class="card">
    <div class="card-title">Favicon</div>
    <?php
    $faviconPath = __DIR__ . '/../assets/favicon.png';
    $hasFavicon  = file_exists($faviconPath);
    ?>
    <div style="display:flex;align-items:center;gap:20px;margin-bottom:16px">
      <?php if ($hasFavicon): ?>
      <img src="assets/favicon.png?v=<?= filemtime($faviconPath) ?>" style="width:48px;height:48px;border-radius:10px;border:1px solid var(--border2);object-fit:contain;background:var(--bg3);padding:4px" alt="Favicon">
      <?php else: ?>
      <div style="width:48px;height:48px;border-radius:10px;border:1px dashed var(--border2);background:var(--bg3);display:flex;align-items:center;justify-content:center;color:var(--text3)"><?= icon('file',20) ?></div>
      <?php endif; ?>
      <div>
        <div style="font-size:13.5px;color:var(--text);font-weight:500;margin-bottom:3px"><?= $hasFavicon ? 'Aktuelles Favicon' : 'Kein Favicon gesetzt' ?></div>
        <div style="font-size:12px;color:var(--text3)">PNG oder SVG empfohlen · min. 32×32px · max. 2MB</div>
      </div>
    </div>
    <form method="POST" enctype="multipart/form-data" action="index.php?page=einstellungen">
      <input type="hidden" name="_action" value="upload_favicon">
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
        <label style="display:inline-flex;align-items:center;gap:8px;padding:9px 18px;background:var(--bg3);border:1px solid var(--border2);border-radius:var(--radius);color:var(--text2);cursor:pointer;font-size:13px;font-weight:500">
          <?= icon('file',15) ?> PNG auswählen
          <input type="file" name="favicon" accept="image/png,image/x-icon,image/jpeg,image/webp" style="display:none" onchange="this.closest('form').querySelector('.filename').textContent=this.files[0]?.name||'Keine Datei'">
        </label>
        <span class="filename" style="font-size:13px;color:var(--text3)">Keine Datei ausgewählt</span>
        <button type="submit" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:7px">
          <?= icon('check',15) ?> Hochladen
        </button>
        <?php if ($hasFavicon): ?>
        <a href="index.php?page=einstellungen&delete_favicon=1" onclick="return confirm('Favicon löschen?')" class="btn btn-danger btn-sm" style="display:inline-flex;align-items:center;gap:5px">
          <?= icon('trash',13) ?> Entfernen
        </a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <!-- Module -->
  <div class="card">
    <div class="card-title">Module</div>
    <?php $modules = [
      ['modul_akten','Aktensystem',''],
      ['modul_gesetze','Gesetzesverwaltung',''],
      ['modul_benutzer','Benutzerverwaltung',''],
      ['log_aktionen','Aktionsprotokoll',''],
    ]; ?>
    <?php foreach ($modules as [$key,$label,$icon]):
      $active = ($cfg['system'][$key] ?? 'true') === 'true';
    ?>
    <div style="display:flex;justify-content:space-between;align-items:center;padding:12px 0;border-bottom:1px solid var(--border)">
      <span style="color:var(--text2);font-size:13px"><?= $icon ?> <?= $label ?></span>
      <label style="display:flex;align-items:center;gap:8px;cursor:pointer">
        <input type="checkbox" name="<?= $key ?>" <?= $active?'checked':'' ?>>
        <span style="font-size:12px;color:<?= $active?'var(--green)':'var(--text3)' ?>"><?= $active?'Aktiv':'Inaktiv' ?></span>
      </label>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Datenbank -->
  <div class="card">
    <div class="card-title">Datenbank</div>
    <div style="font-size:13px;color:var(--text2);margin-bottom:12px">
      Modus: <span style="color:var(--blue)"><?= $dbMode==='db'?'Direkte MySQL/MariaDB-Verbindung':'Manuell / Lokal (kein DB-Sync)' ?></span>
    </div>
    <?php if ($dbMode==='db' && !empty($cfg['database'])): ?>
    <div style="font-size:12px;color:var(--text3)">
      Host: <?= htmlspecialchars($cfg['database']['host']) ?>:<?= htmlspecialchars($cfg['database']['port']) ?> —
      DB: <?= htmlspecialchars($cfg['database']['name']) ?> —
      User: <?= htmlspecialchars($cfg['database']['user']) ?>
    </div>
    <?php endif; ?>
    <div style="margin-top:14px">
      <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('sql-toggle').style.display=document.getElementById('sql-toggle').style.display==='none'?'block':'none'">
        SQL-Struktur anzeigen
      </button>
      <div id="sql-toggle" style="display:none;position:relative;margin-top:10px">
        <div class="sql-block">
          <button class="copy-btn" type="button" onclick="copyToClipboard(document.querySelector('#sql-toggle pre').textContent,this)">Kopieren</button>
          <pre><?= htmlspecialchars($sql) ?></pre>
        </div>
      </div>
    </div>
  </div>

  <div style="margin-top:16px">
    <button type="submit" class="btn btn-primary">Einstellungen speichern</button>
  </div>
</form>

<!-- Wartungsmodus -->
<div class="card" style="max-width:640px;margin-top:16px;border-color:<?= ($cfg['system']['wartungsmodus']??'false')==='true'?'var(--amber-bd, rgba(245,158,11,.3))':'var(--border)' ?>">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px">
    <div>
      <div class="card-title" style="margin:0;display:flex;align-items:center;gap:8px">
        <?= icon('alert',16) ?> Wartungsmodus
      </div>
      <div style="font-size:12.5px;color:var(--text3);margin-top:4px">Im Wartungsmodus sehen alle Benutzer außer Admins eine Sperrseite.</div>
    </div>
    <?php $wartungAktiv = ($cfg['system']['wartungsmodus']??'false')==='true'; ?>
    <span class="badge <?= $wartungAktiv?'badge-amber':'badge-gray' ?>" style="font-size:12px;padding:5px 12px">
      <?= $wartungAktiv ? 'Aktiv' : 'Inaktiv' ?>
    </span>
  </div>
  <form method="POST" style="display:flex;flex-direction:column;gap:14px">
    <input type="hidden" name="_action" value="save_wartung">
    <div class="form-group" style="margin:0">
      <label class="form-label">Nachricht / Grund</label>
      <textarea name="wartung_nachricht" class="form-control" rows="2" placeholder="z.B. Das System wird für Updates gewartet. Wir sind bald zurück."><?= htmlspecialchars($cfg['system']['wartung_nachricht'] ?? '') ?></textarea>
    </div>
    <div style="display:flex;gap:10px">
      <?php if (!$wartungAktiv): ?>
      <button type="submit" name="wartung_action" value="aktivieren" class="btn btn-secondary" style="display:inline-flex;align-items:center;gap:7px;border-color:var(--amber);color:var(--amber)">
        <?= icon('alert',15) ?> Wartungsmodus aktivieren
      </button>
      <?php else: ?>
      <button type="submit" name="wartung_action" value="deaktivieren" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:7px">
        <?= icon('check',15) ?> Wartungsmodus deaktivieren
      </button>
      <?php endif; ?>
    </div>
  </form>
</div>

<!-- Gefahrenbereich -->
<div class="danger-zone" style="max-width:640px">
  <div class="danger-title"> Gefahrenbereich</div>
  <p style="color:var(--text2);font-size:13px;margin-bottom:14px">Setup-Wizard erneut starten. Alle gespeicherten Einstellungen werden zurückgesetzt und du wirst abgemeldet.</p>
  <form method="POST" onsubmit="return confirm('Wirklich den Setup zurücksetzen und abmelden?')">
    <input type="hidden" name="_action" value="reset_setup">
    <button type="submit" class="btn btn-danger">Setup zurücksetzen &amp; neu starten</button>
  </form>
</div>
<?php
$content = ob_get_clean();
renderLayout('Einstellungen', $content, 'einstellungen');
