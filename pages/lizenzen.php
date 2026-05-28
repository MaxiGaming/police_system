<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
requireLogin();
requirePermission('lizenzen.manage');

$cfg    = loadConfig();
$dbMode = $cfg['system']['db_mode'] ?? 'manual';
$pdo    = $dbMode === 'db' ? getDB() : null;
$msg    = '';

// ── Actions ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    $action = $_POST['_action'] ?? '';

    if ($action === 'save') {
        $id   = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['beschreibung'] ?? '');
        if (!$name) { $msg = 'error:Name ist ein Pflichtfeld.'; goto render; }
        if ($id) {
            $pdo->prepare("UPDATE lizenzen_typen SET name=?,beschreibung=? WHERE id=?")->execute([$name,$desc,$id]);
            logAction("Lizenztyp bearbeitet: $name", 'Lizenzen');
        } else {
            $pdo->prepare("INSERT INTO lizenzen_typen (name,beschreibung) VALUES (?,?)")->execute([$name,$desc]);
            logAction("Lizenztyp erstellt: $name", 'Lizenzen');
        }
        $msg = 'success:Lizenztyp gespeichert.';
    }
}

if (isset($_GET['delete']) && $pdo) {
    $id = (int)$_GET['delete'];
    // Prüfe ob in Benutzung
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM personen_lizenzen WHERE lizenz_id=?");
    $stmt->execute([$id]);
    $inUse = (int)$stmt->fetchColumn();
    if ($inUse > 0) {
        setFlash('Lizenztyp kann nicht gelöscht werden — noch '.$inUse.'x vergeben.','error'); header('Location: index.php?page=lizenzen'); exit;
    }
    $pdo->prepare("DELETE FROM lizenzen_typen WHERE id=?")->execute([$id]);
    logAction("Lizenztyp gelöscht: ID $id", 'Lizenzen');
    setFlash('Lizenztyp gelöscht.'); header('Location: index.php?page=lizenzen'); exit;
}

render:
$lizenzen = $pdo ? $pdo->query("SELECT lt.*, (SELECT COUNT(*) FROM personen_lizenzen pl WHERE pl.lizenz_id=lt.id) as vergeben FROM lizenzen_typen lt ORDER BY lt.name")->fetchAll() : [];

$editLizenz = null;
if (isset($_GET['edit']) && $pdo) {
    $r = $pdo->prepare("SELECT * FROM lizenzen_typen WHERE id=?");
    $r->execute([(int)$_GET['edit']]);
    $editLizenz = $r->fetch() ?: null;
}

ob_start(); ?>
<div class="page-header">
  <h1 class="page-title">Lizenztypen</h1>
  <?php if ($pdo): ?>
  <button class="btn btn-primary" onclick="newLizenzModal()" style="display:inline-flex;align-items:center;gap:7px">
    <?= icon('plus',16) ?> Lizenztyp erstellen
  </button>
  <?php endif; ?>
</div>

<?php if (!$pdo): ?>
<div class="alert alert-info"><?= icon('alert',14) ?> Datenbankverbindung erforderlich.</div>
<?php endif; ?>

<?php if ($msg): [$t,$m] = explode(':',$msg,2); ?>
<div class="alert alert-<?= $t==='error'?'error':'success' ?>"><?= icon($t==='error'?'alert':'check',14) ?> <?= htmlspecialchars($m) ?></div>
<?php endif; ?>

<?php $flash2=getFlash(); if($flash2): ?><div class="alert alert-<?= $flash2['type'] ?>"><?= icon($flash2['type']==='error'?'alert':'check',14) ?> <?= htmlspecialchars($flash2['msg']) ?></div><?php endif; ?>

<?php if ($lizenzen): ?>
<div class="table-wrap">
  <table>
    <thead><tr>
      <th>Name</th><th>Beschreibung</th><th>Vergeben</th><th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($lizenzen as $l): ?>
    <tr>
      <td style="font-weight:600;color:var(--text)"><?= htmlspecialchars($l['name']) ?></td>
      <td style="color:var(--text3)"><?= htmlspecialchars($l['beschreibung'] ?: '—') ?></td>
      <td>
        <?php if ($l['vergeben'] > 0): ?>
        <span class="badge badge-blue"><?= $l['vergeben'] ?>×</span>
        <?php else: ?>
        <span style="color:var(--text3)">0</span>
        <?php endif; ?>
      </td>
      <td>
        <div style="display:flex;gap:6px">
          <?php if ($pdo): ?>
          <button onclick="editLizenzModal(<?= $l['id'] ?>,'<?= htmlspecialchars(addslashes($l['name'])) ?>','<?= htmlspecialchars(addslashes($l['beschreibung']??'')) ?>')"
                  class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:5px">
            <?= icon('edit',13) ?> Bearbeiten
          </button>
          <button onclick="confirmDelete('index.php?page=lizenzen&delete=<?= $l['id'] ?>','<?= htmlspecialchars(addslashes($l['name'])) ?>')"
                  class="btn btn-danger btn-sm" style="display:inline-flex;align-items:center;gap:5px">
            <?= icon('trash',13) ?>
          </button>
          <?php endif; ?>
        </div>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else: ?>
<div style="text-align:center;padding:48px;color:var(--text3)">
  <?= icon('id',32) ?>
  <p style="margin-top:12px;font-size:14px">Noch keine Lizenztypen vorhanden.</p>
</div>
<?php endif; ?>

<!-- Modal -->
<?php if ($pdo): ?>
<div class="modal-overlay" id="modal-lizenz" style="display:none">
  <div class="modal" style="max-width:460px">
    <div class="modal-header">
      <span class="modal-title" id="modal-lizenz-title">Lizenztyp erstellen</span>
      <button class="modal-close" onclick="closeModal('modal-lizenz')"><?= icon('x',16) ?></button>
    </div>
    <form method="POST">
      <input type="hidden" name="_action" value="save">
      <input type="hidden" name="id" id="lizenz-id" value="0">
      <div class="form-group">
        <label class="form-label">Name *</label>
        <input type="text" name="name" id="lizenz-name" class="form-control" required placeholder="z.B. Führerschein Klasse A">
      </div>
      <div class="form-group">
        <label class="form-label">Beschreibung</label>
        <textarea name="beschreibung" id="lizenz-desc" class="form-control" rows="3" placeholder="Optional"></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-lizenz')">Abbrechen</button>
        <button type="submit" class="btn btn-primary">Speichern</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
function newLizenzModal() {
  document.getElementById('modal-lizenz-title').textContent = 'Lizenztyp erstellen';
  document.getElementById('lizenz-id').value   = '0';
  document.getElementById('lizenz-name').value = '';
  document.getElementById('lizenz-desc').value = '';
  openModal('modal-lizenz');
}
function editLizenzModal(id, name, desc) {
  document.getElementById('modal-lizenz-title').textContent = 'Lizenztyp bearbeiten';
  document.getElementById('lizenz-id').value   = id;
  document.getElementById('lizenz-name').value = name;
  document.getElementById('lizenz-desc').value = desc;
  openModal('modal-lizenz');
}
</script>
<?php
$content = ob_get_clean();
renderLayout('Lizenztypen', $content, 'lizenzen');
