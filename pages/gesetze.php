<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
requireLogin();
requirePermission('gesetze.read');

$cfg    = loadConfig();
$dbMode = $cfg['system']['db_mode'] ?? 'manual';
$canWrite  = hasPermission('gesetze.write');
$canDelete = hasPermission('gesetze.delete');
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canWrite) {
    $id   = (int)($_POST['id'] ?? 0);
    $data = [
        'paragraph'  => trim($_POST['paragraph'] ?? ''),
        'titel'      => trim($_POST['titel'] ?? ''),
        'kategorie'  => trim($_POST['kategorie'] ?? 'Strafrecht'),
        'inhalt'     => trim($_POST['inhalt'] ?? ''),
        'strafrahmen'=> trim($_POST['strafrahmen'] ?? ''),
        'aktiv'      => isset($_POST['aktiv']) ? 1 : 0,
    ];
    if (!$data['paragraph'] || !$data['titel']) { $msg = 'error:Paragraph und Titel sind Pflichtfelder.'; goto render; }

    if ($dbMode === 'db') {
        $pdo = getDB();
        if ($id) {
            $cols = array_map(fn($k) => "`$k`=?", array_keys($data));
            $pdo->prepare("UPDATE gesetze SET " . implode(',', $cols) . " WHERE id=?")->execute([...array_values($data), $id]);
        } else {
            $cols = implode(',', array_map(fn($k) => "`$k`", array_keys($data)));
            $vals = implode(',', array_fill(0, count($data), '?'));
            $pdo->prepare("INSERT INTO gesetze ($cols) VALUES ($vals)")->execute(array_values($data));
        }
    }
    logAction($id ? "Gesetz bearbeitet: {$data['paragraph']}" : "Neues Gesetz: {$data['paragraph']}", 'Gesetze');
    $msg = 'success:Gesetz gespeichert.';
}

if (isset($_GET['delete']) && $canDelete) {
    $id = (int)$_GET['delete'];
    if ($dbMode === 'db') getDB()?->prepare("DELETE FROM gesetze WHERE id=?")->execute([$id]);
    logAction("Gesetz gelöscht: ID $id", 'Gesetze');
    setFlash('Gesetz gelöscht.'); header('Location: index.php?page=gesetze'); exit;
}

render:
$search = trim($_GET['q'] ?? '');

if ($dbMode === 'db') {
    $pdo = getDB();
    if ($search && $pdo) {
        $stmt = $pdo->prepare("SELECT * FROM gesetze WHERE paragraph LIKE ? OR titel LIKE ? OR inhalt LIKE ? ORDER BY paragraph");
        $stmt->execute(["%$search%","%$search%","%$search%"]);
        $gesetze = $stmt->fetchAll();
    } elseif ($pdo) {
        $gesetze = $pdo->query("SELECT * FROM gesetze ORDER BY paragraph")->fetchAll();
    } else $gesetze = [];
} else {
    $gesetze = getLocalGesetze();
    if ($search) $gesetze = array_filter($gesetze, fn($g) => stripos($g['paragraph'],$search)!==false || stripos($g['titel'],$search)!==false || stripos($g['inhalt'],$search)!==false);
    $gesetze = array_values($gesetze);
}

$editGesetz = null;
if (isset($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    if ($dbMode === 'db') { $r = getDB()?->prepare("SELECT * FROM gesetze WHERE id=?"); $r?->execute([$eid]); $editGesetz = $r?->fetch() ?: null; }
    else $editGesetz = current(array_filter(getLocalGesetze(), fn($g) => $g['id']===$eid)) ?: null;
}

ob_start(); ?>
<div class="page-header">
  <h1 class="page-title">Gesetzesverwaltung</h1>
  <?php if ($canWrite): ?>
  <button class="btn btn-primary" onclick="openModal('modal-gesetz')">+ Gesetz hinzufügen</button>
  <?php endif; ?>
</div>

<?php if ($msg): [$type,$text] = explode(':',$msg,2); echo '<div class="alert alert-' . ($type==='error'?'error':'success') . '">' . htmlspecialchars($text) . '</div>'; endif; ?>
<?php $flash=getFlash(); if($flash): ?><div class="alert alert-<?= $flash['type'] ?>"><?= icon($flash['type']==='error'?'alert':'check',14) ?> <?= htmlspecialchars($flash['msg']) ?></div><?php endif; ?>

<form method="GET" action="index.php">
  <input type="hidden" name="page" value="gesetze">
  <div class="toolbar">
    <input type="text" name="q" class="form-control" placeholder="Suche nach Paragraph, Titel oder Inhalt…" value="<?= htmlspecialchars($search) ?>">
    <button type="submit" class="btn btn-secondary">Suchen</button>
  </div>
</form>

<?php foreach ($gesetze as $g): ?>
<div class="gesetz-card">
  <div class="gesetz-header">
    <span class="gesetz-para"><?= htmlspecialchars($g['paragraph']) ?></span>
    <span class="gesetz-title"><?= htmlspecialchars($g['titel']) ?></span>
    <span class="badge badge-blue"><?= htmlspecialchars($g['kategorie']) ?></span>
    <?php if (!$g['aktiv']): ?><span class="badge badge-red">Inaktiv</span><?php endif; ?>
  </div>
  <p class="gesetz-text"><?= nl2br(htmlspecialchars($g['inhalt'])) ?></p>
  <?php if (!empty($g['strafrahmen'])): ?>
  <div class="gesetz-strafrahmen">Strafrahmen: <?= htmlspecialchars($g['strafrahmen']) ?></div>
  <?php endif; ?>
  <?php if ($canWrite || $canDelete): ?>
  <div class="gesetz-actions">
    <?php if ($canWrite && $dbMode==='db'): ?>
    <a href="index.php?page=gesetze&edit=<?= $g['id'] ?>" class="btn btn-secondary btn-sm">Bearbeiten</a>
    <?php elseif ($canWrite): ?>
    <button class="btn btn-secondary btn-sm" onclick="openModal('modal-gesetz')" disabled title="Bearbeiten nur mit DB möglich">Bearbeiten</button>
    <?php endif; ?>
    <?php if ($canDelete && $dbMode==='db'): ?>
    <button onclick="confirmDelete('index.php?page=gesetze&delete=<?= $g['id'] ?>','<?= htmlspecialchars(addslashes($g['paragraph'])) ?>')" class="btn btn-danger btn-sm">Löschen</button>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<?php endforeach; ?>
<?php if (!$gesetze): ?><p style="color:var(--text3);text-align:center;padding:24px">Keine Gesetze gefunden.</p><?php endif; ?>

<?php if ($canWrite): ?>
<div class="modal-overlay" id="modal-gesetz" style="display:none">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title"><?= $editGesetz ? 'Gesetz bearbeiten' : 'Neues Gesetz hinzufügen' ?></span>
      <button class="modal-close" onclick="closeModal('modal-gesetz')"><?= icon('x',16) ?></button>
    </div>
    <form method="POST">
      <input type="hidden" name="id" value="<?= (int)($editGesetz['id'] ?? 0) ?>">
      <div class="form-grid">
        <div class="form-group">
          <label class="form-label">Paragraph *</label>
          <input type="text" name="paragraph" class="form-control" placeholder="§ 242" required value="<?= htmlspecialchars($editGesetz['paragraph'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Kategorie</label>
          <input type="text" name="kategorie" class="form-control" value="<?= htmlspecialchars($editGesetz['kategorie'] ?? 'Strafrecht') ?>">
        </div>
        <div class="form-group full">
          <label class="form-label">Titel *</label>
          <input type="text" name="titel" class="form-control" required value="<?= htmlspecialchars($editGesetz['titel'] ?? '') ?>">
        </div>
        <div class="form-group full">
          <label class="form-label">Gesetzesinhalt</label>
          <textarea name="inhalt" class="form-control" rows="6"><?= htmlspecialchars($editGesetz['inhalt'] ?? '') ?></textarea>
        </div>
        <div class="form-group full">
          <label class="form-label">Strafrahmen</label>
          <input type="text" name="strafrahmen" class="form-control" placeholder="z.B. Bis zu 5 Jahre / Geldstrafe" value="<?= htmlspecialchars($editGesetz['strafrahmen'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">StVO Punkte (Standard)</label>
          <input type="number" name="stvo_punkte" class="form-control" min="0" max="10" value="<?= (int)($editGesetz['stvo_punkte'] ?? 0) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Geldstrafe Min (€)</label>
          <input type="number" name="geldstrafe_min" class="form-control" min="0" value="<?= (int)($editGesetz['geldstrafe_min'] ?? 0) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Geldstrafe Max (€)</label>
          <input type="number" name="geldstrafe_max" class="form-control" min="0" value="<?= (int)($editGesetz['geldstrafe_max'] ?? 0) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Haft Min (Einheiten)</label>
          <input type="number" name="haft_min" class="form-control" min="0" value="<?= (int)($editGesetz['haft_min'] ?? 0) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Haft Max (Einheiten)</label>
          <input type="number" name="haft_max" class="form-control" min="0" value="<?= (int)($editGesetz['haft_max'] ?? 0) ?>">
        </div>
        <div class="form-group full" style="display:flex;align-items:center;gap:10px">
          <input type="checkbox" name="aktiv" id="aktiv-check" <?= ($editGesetz['aktiv'] ?? 1) ? 'checked' : '' ?>>
          <label for="aktiv-check" class="form-label" style="margin:0">Gesetz ist aktiv</label>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-gesetz')">Abbrechen</button>
        <button type="submit" class="btn btn-primary">Speichern</button>
      </div>
    </form>
  </div>
</div>
<?php if ($editGesetz): ?><script>document.addEventListener('DOMContentLoaded',()=>openModal('modal-gesetz'))</script><?php endif; ?>
<?php endif; ?>
<?php
$content = ob_get_clean();
renderLayout('Gesetzesverwaltung', $content, 'gesetze');
