<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
requireLogin();
requirePermission('fahndung.read');

$cfg      = loadConfig();
$dbMode   = $cfg['system']['db_mode'] ?? 'manual';
$pdo      = $dbMode === 'db' ? getDB() : null;
$canWrite = hasPermission('fahndung.write');
$canDel   = hasPermission('fahndung.delete');
$msg      = '';

// ── DB: Tabelle anlegen falls nicht vorhanden ──────────────────────
if ($pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS `fahndungen` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `personen_id` INT NOT NULL,
        `grund` TEXT NOT NULL,
        `prioritaet` ENUM('Niedrig','Mittel','Hoch','Kritisch') DEFAULT 'Mittel',
        `status` ENUM('Aktiv','Erledigt','Aufgehoben') DEFAULT 'Aktiv',
        `ausgeschrieben_von` VARCHAR(200),
        `beschreibung` TEXT,
        `erstellt` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `geaendert` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (`personen_id`) REFERENCES `personen`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB");
}

// ── POST Actions ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canWrite && $pdo) {
    $action = $_POST['_action'] ?? '';

    if ($action === 'save') {
        $id         = (int)($_POST['id'] ?? 0);
        $personId   = (int)($_POST['personen_id'] ?? 0);
        $grund      = trim($_POST['grund'] ?? '');
        $prio       = $_POST['prioritaet'] ?? 'Mittel';
        $status     = $_POST['status'] ?? 'Aktiv';
        $beschr     = trim($_POST['beschreibung'] ?? '');
        $beamter    = getCurrentUser()['name'] ?? '';

        if (!$personId || !$grund) { $msg = 'error:Person und Grund sind Pflichtfelder.'; goto render; }

        if ($id) {
            $pdo->prepare("UPDATE fahndungen SET personen_id=?,grund=?,prioritaet=?,status=?,beschreibung=? WHERE id=?")
                ->execute([$personId,$grund,$prio,$status,$beschr,$id]);
            $pf = $pdo->prepare("SELECT vorname,nachname FROM personen WHERE id=?"); $pf->execute([$personId]); $pf = $pf->fetch();
            logAction('Fahndung bearbeitet', 'Fahndung', "Grund: $grund, Priorität: $prio, Status: $status", null, $grund, (string)$id, "{$pf['vorname']} {$pf['nachname']}");
        } else {
            $pdo->prepare("INSERT INTO fahndungen (personen_id,grund,prioritaet,status,ausgeschrieben_von,beschreibung) VALUES (?,?,?,?,?,?)")
                ->execute([$personId,$grund,$prio,$status,$beamter,$beschr]);
            $pf2 = $pdo->prepare("SELECT vorname,nachname FROM personen WHERE id=?"); $pf2->execute([$personId]); $pf2 = $pf2->fetch();
            logAction('Fahndung erstellt', 'Fahndung', "Grund: $grund, Priorität: $prio", null, $grund, (string)$personId, "{$pf2['vorname']} {$pf2['nachname']}");
        }
        $msg = 'success:Fahndung gespeichert.';
    }
}

if (isset($_GET['delete']) && $canDel && $pdo) {
    $id = (int)$_GET['delete'];
    $fRow = $pdo->prepare("SELECT f.grund, p.vorname, p.nachname FROM fahndungen f JOIN personen p ON p.id=f.personen_id WHERE f.id=?");
    $fRow->execute([$id]); $fRow = $fRow->fetch();
    $pdo->prepare("DELETE FROM fahndungen WHERE id=?")->execute([$id]);
    logAction('Fahndung gelöscht', 'Fahndung', $fRow['grund']??null, $fRow['grund']??null, null, (string)$id, ($fRow['vorname']??'').' '.($fRow['nachname']??''));
    setFlash('Fahndung gelöscht.'); header('Location: index.php?page=fahndung'); exit;
}

if (isset($_GET['status']) && $canWrite && $pdo) {
    $id  = (int)$_GET['id'];
    $st  = $_GET['status'];
    if (in_array($st, ['Aktiv','Erledigt','Aufgehoben'])) {
        $pdo->prepare("UPDATE fahndungen SET status=? WHERE id=?")->execute([$st,$id]);
    }
    header('Location: index.php?page=fahndung'); exit;
}

render:
$filter = $_GET['filter'] ?? 'Aktiv';
$search = trim($_GET['q'] ?? '');

$fahndungen = [];
if ($pdo) {
    $where = $filter === 'Alle' ? '1=1' : "f.status=?";
    $params = $filter === 'Alle' ? [] : [$filter];
    if ($search) {
        $where .= " AND (p.vorname LIKE ? OR p.nachname LIKE ? OR f.grund LIKE ?)";
        $params = array_merge($params, ["%$search%","%$search%","%$search%"]);
    }
    $stmt = $pdo->prepare("SELECT f.*, p.vorname, p.nachname, p.sicherheitsstufe, p.geburtsdatum
                           FROM fahndungen f
                           JOIN personen p ON p.id = f.personen_id
                           WHERE $where
                           ORDER BY FIELD(f.prioritaet,'Kritisch','Hoch','Mittel','Niedrig'), f.erstellt DESC");
    $stmt->execute($params);
    $fahndungen = $stmt->fetchAll();
}

// Für AJAX Personensuche
if (isset($_GET['ajax_search']) && $pdo) {
    $q = trim($_GET['ajax_search']);
    $stmt = $pdo->prepare("SELECT id, vorname, nachname, geburtsdatum FROM personen WHERE vorname LIKE ? OR nachname LIKE ? LIMIT 10");
    $stmt->execute(["%$q%","%$q%"]);
    header('Content-Type: application/json');
    echo json_encode($stmt->fetchAll());
    exit;
}

$prioColor = ['Niedrig'=>'green','Mittel'=>'blue','Hoch'=>'amber','Kritisch'=>'red'];
$statusColor = ['Aktiv'=>'red','Erledigt'=>'green','Aufgehoben'=>'gray'];

ob_start(); ?>
<div class="page-header">
  <h1 class="page-title" style="display:flex;align-items:center;gap:10px">
    <?= icon('alert',22) ?>
    Fahndungssystem
  </h1>
  <?php if ($canWrite && $pdo): ?>
  <button class="btn btn-primary" onclick="openModal('modal-fahndung')" style="display:inline-flex;align-items:center;gap:7px">
    <?= icon('plus',16) ?> Fahndung erstellen
  </button>
  <?php endif; ?>
</div>

<?php if (!$pdo): ?>
<div class="alert alert-info"><?= icon('alert',14) ?> Datenbankverbindung erforderlich.</div>
<?php endif; ?>

<?php if ($msg): [$t,$m]=explode(':',$msg,2); ?>
<div class="alert alert-<?= $t==='error'?'error':'success' ?>"><?= icon($t==='error'?'alert':'check',14) ?> <?= htmlspecialchars($m) ?></div>
<?php endif; ?>
<?php $flash=getFlash(); if($flash): ?><div class="alert alert-<?= $flash['type'] ?>"><?= icon($flash['type']==='error'?'alert':'check',14) ?> <?= htmlspecialchars($flash['msg']) ?></div><?php endif; ?>

<!-- Filter + Suche -->
<form method="GET" action="index.php">
  <input type="hidden" name="page" value="fahndung">
  <div class="toolbar">
    <div style="position:relative;flex:1">
      <span style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text3)"><?= icon('search',16) ?></span>
      <input type="text" name="q" class="form-control" style="padding-left:40px" placeholder="Name oder Grund suchen…" value="<?= htmlspecialchars($search) ?>">
    </div>
    <select name="filter" class="form-control" style="max-width:160px" onchange="this.form.submit()">
      <?php foreach (['Aktiv','Erledigt','Aufgehoben','Alle'] as $f): ?>
      <option value="<?= $f ?>" <?= $filter===$f?'selected':'' ?>><?= $f ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-secondary">Suchen</button>
  </div>
</form>

<!-- Zähler -->
<?php if ($pdo):
  $counts = $pdo->query("SELECT status, COUNT(*) as n FROM fahndungen GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:24px">
  <div class="stat-card" style="color:var(--red)"><div class="stat-label">Aktive Fahndungen</div><div class="stat-value"><?= $counts['Aktiv'] ?? 0 ?></div></div>
  <div class="stat-card" style="color:var(--green)"><div class="stat-label">Erledigt</div><div class="stat-value"><?= $counts['Erledigt'] ?? 0 ?></div></div>
  <div class="stat-card" style="color:var(--text3)"><div class="stat-label">Aufgehoben</div><div class="stat-value"><?= $counts['Aufgehoben'] ?? 0 ?></div></div>
  <div class="stat-card" style="color:var(--blue)"><div class="stat-label">Gesamt</div><div class="stat-value"><?= array_sum($counts) ?></div></div>
</div>
<?php endif; ?>

<!-- Liste -->
<?php if (!$fahndungen): ?>
<div style="text-align:center;padding:48px;color:var(--text3)">
  <?= icon('alert',36) ?>
  <p style="margin-top:12px;font-size:14px">Keine Fahndungen gefunden.</p>
</div>
<?php endif; ?>

<div style="display:flex;flex-direction:column;gap:12px">
<?php foreach ($fahndungen as $f):
  $pc = $prioColor[$f['prioritaet']] ?? 'gray';
  $sc = $statusColor[$f['status']] ?? 'gray';
?>
<div class="card" style="border-left:3px solid var(--<?= $pc ?>);position:relative">
  <!-- Status Badge oben rechts -->
  <div style="position:absolute;top:16px;right:16px;display:flex;gap:8px;align-items:center">
    <span class="badge badge-<?= $sc ?>"><?= $f['status'] ?></span>
    <span class="badge badge-<?= $pc ?>"><?= $f['prioritaet'] ?></span>
  </div>

  <div style="display:flex;align-items:flex-start;gap:16px">
    <!-- Person Avatar -->
    <div style="width:48px;height:48px;border-radius:50%;background:var(--red-bg);border:2px solid var(--red-bd);display:flex;align-items:center;justify-content:center;color:var(--red);font-weight:700;font-size:16px;flex-shrink:0">
      <?= strtoupper(substr($f['vorname'],0,1).substr($f['nachname'],0,1)) ?>
    </div>

    <div style="flex:1;min-width:0;padding-right:120px">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:4px">
        <a href="index.php?page=akten&view=detail&id=<?= $f['personen_id'] ?>" style="font-size:17px;font-weight:700;color:var(--text);text-decoration:none;display:inline-flex;align-items:center;gap:6px">
          <?= htmlspecialchars($f['vorname'].' '.$f['nachname']) ?>
          <?= icon('eye',14) ?>
        </a>
        <?php if ($f['geburtsdatum']): ?>
        <span style="font-size:12px;color:var(--text3)">geb. <?= $f['geburtsdatum'] ?></span>
        <?php endif; ?>
        <?php if ($f['sicherheitsstufe'] > 0): ?>
        <span class="badge badge-<?= ['0'=>'gray','1'=>'green','2'=>'blue','3'=>'blue','4'=>'amber','5'=>'red'][$f['sicherheitsstufe']]??'gray' ?>">Stufe <?= $f['sicherheitsstufe'] ?></span>
        <?php endif; ?>
      </div>

      <div style="font-size:14px;color:var(--text2);margin-bottom:6px;font-weight:500"><?= htmlspecialchars($f['grund']) ?></div>

      <?php if ($f['beschreibung']): ?>
      <p style="font-size:13px;color:var(--text3);margin:0 0 8px;line-height:1.6"><?= nl2br(htmlspecialchars($f['beschreibung'])) ?></p>
      <?php endif; ?>

      <div style="font-size:11.5px;color:var(--text3);display:flex;gap:16px;flex-wrap:wrap">
        <span><?= icon('person',12) ?> <?= htmlspecialchars($f['ausgeschrieben_von'] ?? '—') ?></span>
        <span><?= icon('file',12) ?> Ausgeschrieben: <?= substr($f['erstellt'],0,10) ?></span>
      </div>
    </div>
  </div>

  <!-- Actions -->
  <?php if ($canWrite): ?>
  <div style="display:flex;gap:8px;margin-top:14px;padding-top:14px;border-top:1px solid var(--border);flex-wrap:wrap">
    <?php if ($f['status'] === 'Aktiv'): ?>
    <a href="index.php?page=fahndung&status=Erledigt&id=<?= $f['id'] ?>" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:5px;color:var(--green)">
      <?= icon('check',13) ?> Als erledigt markieren
    </a>
    <a href="index.php?page=fahndung&status=Aufgehoben&id=<?= $f['id'] ?>" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:5px">
      <?= icon('x',13) ?> Aufheben
    </a>
    <?php elseif ($f['status'] !== 'Aktiv'): ?>
    <a href="index.php?page=fahndung&status=Aktiv&id=<?= $f['id'] ?>" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:5px;color:var(--red)">
      <?= icon('alert',13) ?> Reaktivieren
    </a>
    <?php endif; ?>
    <button onclick="editFahndungModal(<?= $f['id'] ?>,<?= $f['personen_id'] ?>,'<?= htmlspecialchars(addslashes($f['vorname'].' '.$f['nachname'])) ?>','<?= htmlspecialchars(addslashes($f['grund'])) ?>','<?= $f['prioritaet'] ?>','<?= $f['status'] ?>','<?= htmlspecialchars(addslashes($f['beschreibung']??'')) ?>')"
            class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:5px">
      <?= icon('edit',13) ?> Bearbeiten
    </button>
    <?php if ($canDel): ?>
    <button onclick="confirmDelete('index.php?page=fahndung&delete=<?= $f['id'] ?>','Fahndung von <?= htmlspecialchars(addslashes($f['vorname'].' '.$f['nachname'])) ?>')"
            class="btn btn-danger btn-sm" style="display:inline-flex;align-items:center;gap:5px">
      <?= icon('trash',13) ?>
    </button>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<?php endforeach; ?>
</div>

<!-- Modal: Fahndung erstellen/bearbeiten -->
<?php if ($canWrite && $pdo): ?>
<div class="modal-overlay" id="modal-fahndung" style="display:none">
  <div class="modal" style="max-width:560px">
    <div class="modal-header">
      <span class="modal-title" id="modal-fahndung-title">Fahndung erstellen</span>
      <button class="modal-close" onclick="closeModal('modal-fahndung')"><?= icon('x',16) ?></button>
    </div>
    <form method="POST">
      <input type="hidden" name="_action" value="save">
      <input type="hidden" name="id" id="fahndung-id" value="0">
      <input type="hidden" name="personen_id" id="fahndung-personen-id" value="">

      <!-- Personensuche -->
      <div class="form-group" style="position:relative">
        <label class="form-label">Person suchen *</label>
        <div style="position:relative">
          <span style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text3);pointer-events:none"><?= icon('search',15) ?></span>
          <input type="text" id="personen-search-input" class="form-control" style="padding-left:38px"
                 placeholder="Vor- oder Nachname eingeben…"
                 oninput="searchPersonen(this.value)" autocomplete="off">
        </div>
        <div id="personen-dropdown" style="display:none;position:absolute;left:0;right:0;background:var(--bg2);border:1px solid var(--border2);border-radius:var(--radius);z-index:100;max-height:200px;overflow-y:auto;margin-top:4px;box-shadow:var(--shadow-lg)"></div>
        <div id="personen-selected" style="display:none;margin-top:8px;padding:10px 14px;background:var(--blue-bg);border:1px solid var(--blue-bd);border-radius:var(--radius);display:none;align-items:center;gap:10px">
          <span style="color:var(--blue)"><?= icon('person',15) ?></span>
          <span id="personen-selected-name" style="color:var(--text);font-weight:600;flex:1"></span>
          <button type="button" onclick="clearPerson()" style="background:none;border:none;color:var(--text3);cursor:pointer"><?= icon('x',14) ?></button>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Fahndungsgrund *</label>
        <input type="text" name="grund" id="fahndung-grund" class="form-control" required placeholder="z.B. Verdächtig wegen Einbruchserie">
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label class="form-label">Priorität</label>
          <select name="prioritaet" id="fahndung-prio" class="form-control">
            <?php foreach (['Niedrig','Mittel','Hoch','Kritisch'] as $p): ?>
            <option value="<?= $p ?>"><?= $p ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Status</label>
          <select name="status" id="fahndung-status" class="form-control">
            <?php foreach (['Aktiv','Erledigt','Aufgehoben'] as $s): ?>
            <option value="<?= $s ?>"><?= $s ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Beschreibung</label>
        <textarea name="beschreibung" id="fahndung-beschr" class="form-control" rows="3" placeholder="Weitere Details, Tatumstände, Aussehen…"></textarea>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-fahndung')">Abbrechen</button>
        <button type="submit" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:7px">
          <?= icon('alert',15) ?> Fahndung speichern
        </button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
// ── Personensuche ──────────────────────────────────────────────────
let searchTimer = null;
function searchPersonen(q) {
  clearTimeout(searchTimer);
  const dd = document.getElementById('personen-dropdown');
  if (!q || q.length < 2) { dd.style.display = 'none'; return; }
  searchTimer = setTimeout(() => {
    fetch('index.php?page=fahndung&ajax_search=' + encodeURIComponent(q))
      .then(r => r.json())
      .then(data => {
        dd.innerHTML = '';
        if (!data.length) {
          dd.innerHTML = '<div style="padding:12px 14px;color:var(--text3);font-size:13px">Keine Person gefunden</div>';
        } else {
          data.forEach(p => {
            const el = document.createElement('div');
            el.style.cssText = 'padding:11px 14px;cursor:pointer;border-bottom:1px solid var(--border);font-size:13.5px;color:var(--text);transition:background .1s';
            el.innerHTML = `<strong>${p.vorname} ${p.nachname}</strong> <span style="color:var(--text3);font-size:12px">geb. ${p.geburtsdatum||'—'}</span>`;
            el.onmouseover = () => el.style.background = 'var(--bg3)';
            el.onmouseout  = () => el.style.background = '';
            el.onclick = () => selectPerson(p.id, p.vorname + ' ' + p.nachname);
            dd.appendChild(el);
          });
        }
        dd.style.display = 'block';
      });
  }, 250);
}

function selectPerson(id, name) {
  document.getElementById('fahndung-personen-id').value = id;
  document.getElementById('personen-search-input').value = '';
  document.getElementById('personen-selected-name').textContent = name;
  document.getElementById('personen-selected').style.display = 'flex';
  document.getElementById('personen-dropdown').style.display = 'none';
}

function clearPerson() {
  document.getElementById('fahndung-personen-id').value = '';
  document.getElementById('personen-selected').style.display = 'none';
  document.getElementById('personen-search-input').value = '';
}

// ── Modal: Neue Fahndung ───────────────────────────────────────────
function openModal(id) {
  const el = document.getElementById(id);
  if (el) { el.style.display = 'flex'; document.body.style.overflow = 'hidden'; }
}

// ── Modal: Bearbeiten ──────────────────────────────────────────────
function editFahndungModal(id, personId, personName, grund, prio, status, beschr) {
  document.getElementById('modal-fahndung-title').textContent = 'Fahndung bearbeiten';
  document.getElementById('fahndung-id').value     = id;
  document.getElementById('fahndung-grund').value  = grund;
  document.getElementById('fahndung-prio').value   = prio;
  document.getElementById('fahndung-status').value = status;
  document.getElementById('fahndung-beschr').value = beschr;
  selectPerson(personId, personName);
  openModal('modal-fahndung');
}

// Dropdown schließen bei Klick außerhalb
document.addEventListener('click', e => {
  const dd = document.getElementById('personen-dropdown');
  if (dd && !dd.contains(e.target) && e.target.id !== 'personen-search-input') {
    dd.style.display = 'none';
  }
});
</script>
<?php
$content = ob_get_clean();
renderLayout('Fahndungssystem', $content, 'fahndung');
