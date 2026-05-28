<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
requireLogin();

$cfg    = loadConfig();
$dbMode = $cfg['system']['db_mode'] ?? 'manual';
$pdo    = $dbMode === 'db' ? getDB() : null;

// Zugriffsrecht prüfen
$user = getCurrentUser();
$canView = false;
if ($user) {
    if (($user['permissions'] ?? '') === 'all') {
        $canView = true;
    } elseif ($pdo) {
        $row = $pdo->prepare("SELECT log_einsehen FROM rollen WHERE id=?");
        $row->execute([$user['rollen_id'] ?? 0]);
        $canView = (bool)$row->fetchColumn();
    }
}
if (!$canView) {
    ob_start(); ?>
    <div style="text-align:center;padding:64px;color:var(--text3)">
      <div style="color:var(--red)"><?= icon('key',48) ?></div>
      <h2 style="color:var(--text);margin:16px 0 8px">Kein Zugriff</h2>
      <p style="font-size:14px">Du hast keine Berechtigung das Aktionsprotokoll einzusehen.</p>
    </div>
    <?php $content = ob_get_clean();
    renderLayout('Aktionsprotokoll', $content, 'log'); exit;
}

// Filter
$filterModul   = $_GET['modul']    ?? '';
$filterBenutzer= $_GET['benutzer'] ?? '';
$filterAktion  = $_GET['aktion']   ?? '';
$filterVon     = $_GET['von']      ?? '';
$filterBis     = $_GET['bis']      ?? '';
$page          = max(1, (int)($_GET['p'] ?? 1));
$perPage       = 50;
$offset        = ($page - 1) * $perPage;

// Löschen
if (isset($_GET['clear_log']) && ($user['permissions'] ?? '') === 'all') {
    $pdo->exec("TRUNCATE TABLE system_log");
    setFlash('Protokoll geleert.');
    header('Location: index.php?page=log'); exit;
}

$logs = []; $total = 0; $module = []; $benutzer = [];
if ($pdo) {
    // Where aufbauen
    $where = ['1=1']; $params = [];
    if ($filterModul)    { $where[] = 'modul = ?';           $params[] = $filterModul; }
    if ($filterBenutzer) { $where[] = 'benutzer_name LIKE ?'; $params[] = "%$filterBenutzer%"; }
    if ($filterAktion)   { $where[] = 'aktion LIKE ?';        $params[] = "%$filterAktion%"; }
    if ($filterVon)      { $where[] = 'zeitpunkt >= ?';       $params[] = $filterVon . ' 00:00:00'; }
    if ($filterBis)      { $where[] = 'zeitpunkt <= ?';       $params[] = $filterBis . ' 23:59:59'; }
    $whereStr = implode(' AND ', $where);

    // Count
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM system_log WHERE $whereStr");
    $cnt->execute($params); $total = (int)$cnt->fetchColumn();

    // Logs
    $stmt = $pdo->prepare("SELECT * FROM system_log WHERE $whereStr ORDER BY zeitpunkt DESC LIMIT $perPage OFFSET $offset");
    $stmt->execute($params); $logs = $stmt->fetchAll();

    // Filter-Optionen
    $module    = $pdo->query("SELECT DISTINCT modul FROM system_log ORDER BY modul")->fetchAll(PDO::FETCH_COLUMN);
    $benutzer  = $pdo->query("SELECT DISTINCT benutzer_name FROM system_log WHERE benutzer_name IS NOT NULL ORDER BY benutzer_name")->fetchAll(PDO::FETCH_COLUMN);
}

$totalPages = max(1, ceil($total / $perPage));

$modulColors = [
    'Akten'    => 'blue',
    'Auth'     => 'green',
    'Benutzer' => 'amber',
    'Gesetze'  => 'blue',
    'Fahndung' => 'red',
    'Rollen'   => 'amber',
    'Lizenzen' => 'blue',
    'System'   => 'gray',
];
$aktionIcons = [
    'Login'                  => 'person',
    'Person angelegt'        => 'plus',
    'Person bearbeitet'      => 'edit',
    'Person gelöscht'        => 'trash',
    'Akteneintrag erstellt'  => 'file',
    'Akteneintrag gelöscht'  => 'trash',
    'Waffe eingetragen'      => 'shield',
    'Waffe gelöscht'         => 'trash',
    'Fahndung erstellt'      => 'alert',
    'Fahndung bearbeitet'    => 'edit',
    'Fahndung gelöscht'      => 'trash',
    'Benutzer angelegt'      => 'plus',
    'Benutzer bearbeitet'    => 'edit',
    'Passwort zurückgesetzt' => 'key',
    'Gesetz angelegt'        => 'plus',
    'Gesetz bearbeitet'      => 'edit',
    'Gesetz gelöscht'        => 'trash',
    'Rolle bearbeitet'       => 'key',
];

ob_start(); ?>
<div class="page-header">
  <h1 class="page-title" style="display:flex;align-items:center;gap:10px">
    <?= icon('log',20) ?> Aktionsprotokoll
  </h1>
  <div style="display:flex;gap:8px;align-items:center">
    <span style="font-size:12px;color:var(--text3)"><?= number_format($total) ?> Einträge</span>
    <?php if (($user['permissions'] ?? '') === 'all'): ?>
    <a href="index.php?page=log&clear_log=1" onclick="return confirm('Wirklich das gesamte Protokoll löschen?')" class="btn btn-danger btn-sm" style="display:inline-flex;align-items:center;gap:5px">
      <?= icon('trash',13) ?> Protokoll leeren
    </a>
    <?php endif; ?>
  </div>
</div>

<?php $flash = getFlash(); if ($flash): ?>
<div class="alert alert-<?= $flash['type'] ?>"><?= icon($flash['type']==='error'?'alert':'check',14) ?> <?= htmlspecialchars($flash['msg']) ?></div>
<?php endif; ?>

<!-- Filter -->
<form method="GET" action="index.php" style="margin-bottom:20px">
  <input type="hidden" name="page" value="log">
  <div style="display:grid;grid-template-columns:repeat(5,1fr) auto;gap:10px;align-items:end">
    <div>
      <label class="form-label">Modul</label>
      <select name="modul" class="form-control">
        <option value="">Alle Module</option>
        <?php foreach ($module as $m): ?>
        <option value="<?= htmlspecialchars($m) ?>" <?= $filterModul===$m?'selected':'' ?>><?= htmlspecialchars($m) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="form-label">Benutzer</label>
      <input type="text" name="benutzer" class="form-control" placeholder="Name…" value="<?= htmlspecialchars($filterBenutzer) ?>">
    </div>
    <div>
      <label class="form-label">Aktion</label>
      <input type="text" name="aktion" class="form-control" placeholder="z.B. Login…" value="<?= htmlspecialchars($filterAktion) ?>">
    </div>
    <div>
      <label class="form-label">Von</label>
      <input type="date" name="von" class="form-control" value="<?= htmlspecialchars($filterVon) ?>">
    </div>
    <div>
      <label class="form-label">Bis</label>
      <input type="date" name="bis" class="form-control" value="<?= htmlspecialchars($filterBis) ?>">
    </div>
    <div style="display:flex;gap:8px">
      <button type="submit" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:6px"><?= icon('search',14) ?> Filtern</button>
      <a href="index.php?page=log" class="btn btn-secondary" style="display:inline-flex;align-items:center;gap:6px"><?= icon('x',14) ?></a>
    </div>
  </div>
</form>

<?php if (!$pdo): ?>
<div class="alert alert-info"><?= icon('alert',14) ?> Datenbankverbindung erforderlich.</div>
<?php elseif (!$logs): ?>
<div style="text-align:center;padding:48px;color:var(--text3)"><?= icon('log',32) ?><p style="margin-top:12px">Keine Einträge gefunden.</p></div>
<?php else: ?>

<div class="table-wrap">
  <table>
    <thead><tr>
      <th>Zeitpunkt</th>
      <th>Benutzer</th>
      <th>Modul</th>
      <th>Aktion</th>
      <th>Ziel</th>
      <th>Alt → Neu</th>
      <th>Details</th>
      <th>IP</th>
    </tr></thead>
    <tbody>
    <?php foreach ($logs as $log):
      $mc  = $modulColors[$log['modul']] ?? 'gray';
      $ico = $aktionIcons[$log['aktion']] ?? 'file';
    ?>
    <tr>
      <td style="color:var(--text3);white-space:nowrap;font-size:12px;font-family:var(--font-mono)">
        <?= date('d.m.Y', strtotime($log['zeitpunkt'])) ?><br>
        <span style="color:var(--text2)"><?= date('H:i:s', strtotime($log['zeitpunkt'])) ?></span>
      </td>
      <td>
        <div style="font-size:13px;font-weight:600;color:var(--text)"><?= htmlspecialchars($log['benutzer_name'] ?? '—') ?></div>
        <?php if ($log['benutzer_badge']): ?>
        <div style="font-size:11px;color:var(--text3)"><?= htmlspecialchars($log['benutzer_badge']) ?></div>
        <?php endif; ?>
      </td>
      <td><span class="badge badge-<?= $mc ?>"><?= htmlspecialchars($log['modul']) ?></span></td>
      <td>
        <div style="display:flex;align-items:center;gap:7px;font-size:13px;color:var(--text)">
          <span style="color:var(--<?= $mc ?>);flex-shrink:0"><?= icon($ico, 14) ?></span>
          <?= htmlspecialchars($log['aktion']) ?>
        </div>
      </td>
      <td style="font-size:12.5px;color:var(--text2)">
        <?php if ($log['ziel_name']): ?><div style="font-weight:500;color:var(--text)"><?= htmlspecialchars($log['ziel_name']) ?></div><?php endif; ?>
        <?php if ($log['ziel_id']): ?><div style="font-size:11px;color:var(--text3)">ID: <?= htmlspecialchars($log['ziel_id']) ?></div><?php endif; ?>
      </td>
      <td style="font-size:12px;max-width:200px">
        <?php if ($log['alt_wert'] || $log['neu_wert']): ?>
        <div style="display:flex;flex-direction:column;gap:3px">
          <?php if ($log['alt_wert']): ?>
          <span style="color:var(--red);text-decoration:line-through;opacity:.8"><?= htmlspecialchars(mb_substr($log['alt_wert'],0,40)) ?><?= mb_strlen($log['alt_wert'])>40?'…':'' ?></span>
          <?php endif; ?>
          <?php if ($log['neu_wert']): ?>
          <span style="color:var(--green)"><?= htmlspecialchars(mb_substr($log['neu_wert'],0,40)) ?><?= mb_strlen($log['neu_wert'])>40?'…':'' ?></span>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </td>
      <td style="font-size:12px;color:var(--text3);max-width:220px">
        <?php if ($log['details']): ?>
        <span title="<?= htmlspecialchars($log['details']) ?>"><?= htmlspecialchars(mb_substr($log['details'],0,60)) ?><?= mb_strlen($log['details'])>60?'…':'' ?></span>
        <?php endif; ?>
      </td>
      <td style="font-size:11px;color:var(--text3);font-family:var(--font-mono)"><?= htmlspecialchars($log['ip_adresse'] ?? '—') ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div style="display:flex;justify-content:center;gap:6px;margin-top:20px;flex-wrap:wrap">
  <?php if ($page > 1): ?>
  <a href="?<?= http_build_query(array_merge($_GET,['page'=>'log','p'=>$page-1])) ?>" class="btn btn-secondary btn-sm">← Zurück</a>
  <?php endif; ?>

  <?php
  $start = max(1, $page-2); $end = min($totalPages, $page+2);
  for ($i = $start; $i <= $end; $i++):
  ?>
  <a href="?<?= http_build_query(array_merge($_GET,['page'=>'log','p'=>$i])) ?>"
     class="btn <?= $i===$page?'btn-primary':'btn-secondary' ?> btn-sm"><?= $i ?></a>
  <?php endfor; ?>

  <?php if ($page < $totalPages): ?>
  <a href="?<?= http_build_query(array_merge($_GET,['page'=>'log','p'=>$page+1])) ?>" class="btn btn-secondary btn-sm">Weiter →</a>
  <?php endif; ?>
</div>
<div style="text-align:center;margin-top:10px;font-size:12px;color:var(--text3)">
  Seite <?= $page ?> von <?= $totalPages ?> · <?= number_format($total) ?> Einträge gesamt
</div>
<?php endif; ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
renderLayout('Aktionsprotokoll', $content, 'log');
