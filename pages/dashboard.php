<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
requireLogin();

$cfg = loadConfig();
$dbMode = $cfg['system']['db_mode'] ?? 'manual';

if ($dbMode === 'db') {
    $pdo = getDB();
    $aktenCount   = $pdo ? (int)$pdo->query("SELECT COUNT(*) FROM personen")->fetchColumn() : 0;
    $offenCount   = $pdo ? (int)$pdo->query("SELECT COUNT(*) FROM akteneintraege")->fetchColumn() : 0;
    $gesetzeCount = $pdo ? (int)$pdo->query("SELECT COUNT(*) FROM gesetze WHERE aktiv=1")->fetchColumn() : 0;
    $userCount    = $pdo ? (int)$pdo->query("SELECT COUNT(*) FROM benutzer WHERE status='aktiv'")->fetchColumn() : 0;
    $recentAkten  = $pdo ? $pdo->query("SELECT * FROM personen ORDER BY erstellt DESC LIMIT 5")->fetchAll() : [];
} else {
    $akten        = getLocalAkten();
    $aktenCount   = count($akten);
    $offenCount   = count(array_filter($akten, fn($a) => $a['status'] === 'Offen'));
    $gesetzeCount = count(array_filter(getLocalGesetze(), fn($g) => $g['aktiv']));
    $userCount    = count(array_filter(getLocalUsers(), fn($u) => $u['status'] === 'aktiv'));
    $recentAkten  = array_slice($akten, 0, 5);
}

$modules = [
    ['Aktensystem',      ($cfg['system']['modul_akten']    ?? 'true') === 'true'],
    ['Gesetzesverwaltung',($cfg['system']['modul_gesetze']  ?? 'true') === 'true'],
    ['Benutzerverwaltung',($cfg['system']['modul_benutzer'] ?? 'true') === 'true'],
    ['Aktionsprotokoll', ($cfg['system']['log_aktionen']   ?? 'false') === 'true'],
];

$statusColor = ['Offen'=>'red','In Bearbeitung'=>'blue','Geschlossen'=>'green','Archiviert'=>'gray'];

ob_start(); ?>
<div class="page-header">
  <h1 class="page-title">Dashboard</h1>
</div>

<div class="stats-grid">
  <div class="stat-card"><div class="stat-label">Offene Akten</div><div class="stat-value" style="color:var(--red)"><?= $offenCount ?></div></div>
  <div class="stat-card"><div class="stat-label">Akten gesamt</div><div class="stat-value" style="color:var(--blue)"><?= $aktenCount ?></div></div>
  <div class="stat-card"><div class="stat-label">Gesetze aktiv</div><div class="stat-value" style="color:var(--amber)"><?= $gesetzeCount ?></div></div>
  <div class="stat-card"><div class="stat-label">Beamte aktiv</div><div class="stat-value" style="color:var(--green)"><?= $userCount ?></div></div>
</div>

<div class="dashboard-two">
  <div class="card">
    <div class="card-title">Neueste Akten</div>
    <?php foreach ($recentAkten as $a):
      $sc = $statusColor[$a['status']] ?? 'gray'; ?>
      <div class="dash-row">
        <div><div class="dash-row-main"><?= htmlspecialchars($a['name']) ?></div><div class="dash-row-sub"><?= htmlspecialchars($a['id']) ?> · <?= htmlspecialchars($a['typ']) ?></div></div>
        <span class="badge badge-<?= $sc ?>"><?= htmlspecialchars($a['status']) ?></span>
      </div>
    <?php endforeach; ?>
    <?php if (!$recentAkten): ?><p style="color:var(--text3);font-size:13px">Keine Akten vorhanden.</p><?php endif; ?>
  </div>
  <div class="card">
    <div class="card-title">Aktive Module</div>
    <?php foreach ($modules as [$name, $active]): ?>
    <div class="dash-row">
      <span class="dash-row-main"><?= $name ?></span>
      <span class="badge <?= $active?'badge-green':'badge-gray' ?>"><?= $active?'Aktiv':'Deaktiviert' ?></span>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php
$content = ob_get_clean();
renderLayout('Dashboard', $content, 'dashboard');
