<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
requireLogin();
requirePermission('rollen.manage');

$cfg    = loadConfig();
$dbMode = $cfg['system']['db_mode'] ?? 'manual';
$msg    = '';

$ALL_PERMISSIONS = [
    ['id'=>'akten.read',     'label'=>'Akten lesen',                 'group'=>'Akten'],
    ['id'=>'fahndung.read',  'label'=>'Fahndungen anzeigen',          'group'=>'Fahndung'],
    ['id'=>'fahndung.write', 'label'=>'Fahndungen erstellen/bearbeiten','group'=>'Fahndung'],
    ['id'=>'fahndung.delete','label'=>'Fahndungen löschen',             'group'=>'Fahndung'],
    ['id'=>'akten.write',    'label'=>'Akten erstellen/bearbeiten',  'group'=>'Akten'],
    ['id'=>'akten.delete',   'label'=>'Akten löschen',               'group'=>'Akten'],
    ['id'=>'gesetze.read',   'label'=>'Gesetze lesen',               'group'=>'Gesetze'],
    ['id'=>'gesetze.write',  'label'=>'Gesetze bearbeiten',          'group'=>'Gesetze'],
    ['id'=>'gesetze.delete', 'label'=>'Gesetze löschen',             'group'=>'Gesetze'],
    ['id'=>'user.read',      'label'=>'Benutzer anzeigen',           'group'=>'Benutzer'],
    ['id'=>'user.write',     'label'=>'Benutzer erstellen/bearbeiten','group'=>'Benutzer'],
    ['id'=>'user.delete',    'label'=>'Benutzer löschen',            'group'=>'Benutzer'],
    ['id'=>'rollen.manage',  'label'=>'Rollen verwalten',            'group'=>'Benutzer'],
    ['id'=>'lizenzen.manage','label'=>'Lizenztypen verwalten',       'group'=>'System'],
    ['id'=>'log.einsehen',   'label'=>'Aktionsprotokoll einsehen',   'group'=>'System'],
    ['id'=>'einstellungen',  'label'=>'Systemeinstellungen',         'group'=>'System'],
];

// DB: sortierung Spalte sicherstellen
if ($dbMode === 'db') {
    $pdo = getDB();
    if ($pdo) {
        try { $pdo->exec("ALTER TABLE rollen ADD COLUMN `sortierung` INT DEFAULT 0"); } catch (Exception $e) {}
    }
}

function getRolesFromDB(string $dbMode): array {
    if ($dbMode === 'db') {
        $pdo = getDB();
        return $pdo ? $pdo->query("SELECT * FROM rollen ORDER BY sortierung ASC, id ASC")->fetchAll() : [];
    }
    return getLocalRoles();
}

// ── POST Actions ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $dbMode === 'db') {
    $pdo    = getDB();
    $action = $_POST['_action'] ?? '';

    if ($action === 'save_role') {
        $id      = (int)($_POST['id'] ?? 0);
        $name    = trim($_POST['name'] ?? '');
        $desc    = trim($_POST['beschreibung'] ?? '');
        $farbe   = trim($_POST['farbe'] ?? '#4f8ef7');
        $perms   = trim($_POST['permissions'] ?? '');
        $maxStufe = ($id === 1) ? 5 : (int)($_POST['max_sicherheitsstufe'] ?? 5);
        if (!$name) { $msg = 'error:Rollenname darf nicht leer sein.'; goto render; }
        if ($id) {
            $pdo->prepare("UPDATE rollen SET name=?,beschreibung=?,farbe=?,permissions=?,max_sicherheitsstufe=? WHERE id=?")
                ->execute([$name,$desc,$farbe,$perms,$maxStufe,$id]);
        } else {
            $maxSort = (int)$pdo->query("SELECT MAX(sortierung) FROM rollen")->fetchColumn();
            $pdo->prepare("INSERT INTO rollen (name,beschreibung,farbe,permissions,sortierung,max_sicherheitsstufe) VALUES (?,?,?,?,?,?)")
                ->execute([$name,$desc,$farbe,$perms,$maxSort+1,$maxStufe]);
        }
        logAction($id ? "Rolle bearbeitet: $name" : "Neue Rolle: $name", 'Rollen');
        $msg = 'success:Rolle gespeichert.';
    }

    // Sortierung speichern (AJAX)
    if ($action === 'save_order') {
        $order = json_decode($_POST['order'] ?? '[]', true);
        if (is_array($order)) {
            $stmt = $pdo->prepare("UPDATE rollen SET sortierung=? WHERE id=?");
            foreach ($order as $pos => $id) {
                $stmt->execute([$pos, (int)$id]);
            }
        }
        echo json_encode(['success' => true]);
        exit;
    }
}

// DELETE
if (isset($_GET['delete_role']) && $dbMode === 'db') {
    $id  = (int)$_GET['delete_role'];
    $pdo = getDB();
    // Prüfe ob Rolle in Benutzung
    $inUse = (int)$pdo->prepare("SELECT COUNT(*) FROM benutzer WHERE rollen_id=?")->execute([$id]) ? $pdo->prepare("SELECT COUNT(*) FROM benutzer WHERE rollen_id=?")->execute([$id]) && false : 0;
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM benutzer WHERE rollen_id=?");
    $stmt->execute([$id]);
    $inUse = (int)$stmt->fetchColumn();
    // Verhindere Löschen der eigenen Admin-Rolle
    $myRoleId = (int)(getCurrentUser()['rollen_id'] ?? 0);
    if ($id === $myRoleId) {
        setFlash('Du kannst deine eigene Rolle nicht löschen.','error'); header('Location: index.php?page=rollen'); exit;
    }
    if ($inUse > 0) {
        setFlash('Rolle kann nicht gelöscht werden — noch '.$inUse.' Benutzer zugewiesen.','error'); header('Location: index.php?page=rollen'); exit;
    }
    $pdo->prepare("DELETE FROM rollen WHERE id=?")->execute([$id]);
    logAction("Rolle gelöscht: ID $id", 'Rollen');
    setFlash('Rolle gelöscht.'); header('Location: index.php?page=rollen'); exit;
}

render:
$roles      = getRolesFromDB($dbMode);
$selectedId = (int)($_GET['role'] ?? ($roles[0]['id'] ?? 0));
$editRole   = null;
foreach ($roles as $r) { if ($r['id'] == $selectedId) { $editRole = $r; break; } }
if (!$editRole && $roles) $editRole = $roles[0];
$groups = array_unique(array_column($ALL_PERMISSIONS, 'group'));

ob_start(); ?>
<div class="page-header">
  <h1 class="page-title">Rollen &amp; Rechte</h1>
</div>

<?php if ($dbMode !== 'db'): ?>
<div class="alert alert-info"><?= icon('alert',14) ?> Im lokalen Modus werden Rollen nur angezeigt.</div>
<?php endif; ?>

<?php
$flash = getFlash();
if ($flash): ?>
<div class="alert alert-<?= $flash['type'] ?>"><?= icon($flash['type']==='error'?'alert':'check',14) ?> <?= htmlspecialchars($flash['msg']) ?></div>
<?php endif; ?>
<?php if ($msg): [$type,$text] = explode(':',$msg,2); ?>
<div class="alert alert-<?= $type==='error'?'error':'success' ?>"><?= icon($type==='error'?'alert':'check',14) ?> <?= htmlspecialchars($text) ?></div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:280px 1fr;gap:20px;align-items:start">

  <!-- ── Rollenliste (Drag & Drop) ──────────────────────────────── -->
  <div>
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">
      <span style="font-size:11px;color:var(--text3);text-transform:uppercase;letter-spacing:.5px">Rollen</span>
      <?php if ($dbMode==='db'): ?>
      <span style="font-size:11px;color:var(--text3);display:flex;align-items:center;gap:4px"><?= icon('list',12) ?> Ziehen zum Sortieren</span>
      <?php endif; ?>
    </div>

    <div class="role-list" id="role-sort-list">
    <?php foreach ($roles as $r): $isActive = $editRole && $r['id']==$editRole['id']; ?>
    <div class="role-item <?= $isActive?'active':'' ?> <?= $dbMode==='db'?'draggable-item':'' ?>"
         data-id="<?= $r['id'] ?>"
         style="cursor:<?= $dbMode==='db'?'grab':'pointer' ?>">
      <?php if ($dbMode==='db'): ?>
      <span class="drag-handle" title="Ziehen zum Sortieren" style="color:var(--text3);cursor:grab;flex-shrink:0;display:flex;align-items:center">
        <?= icon('list',14) ?>
      </span>
      <?php endif; ?>
      <a href="index.php?page=rollen&role=<?= $r['id'] ?>" style="display:flex;align-items:center;gap:10px;flex:1;text-decoration:none">
        <span class="role-dot" style="background:<?= htmlspecialchars($r['farbe']) ?>"></span>
        <div class="role-item-info">
          <div class="role-item-name"><?= htmlspecialchars($r['name']) ?></div>
          <div class="role-item-count"><?= $r['permissions']==='all'?'Alle Rechte':count(array_filter(explode(',',$r['permissions']??''))).' Rechte' ?></div>
        </div>
      </a>
      <?php if ($dbMode==='db' && $r['permissions'] !== 'all'): ?>
      <button onclick="event.stopPropagation();event.preventDefault();confirmDelete('index.php?page=rollen&delete_role=<?= $r['id'] ?>','<?= htmlspecialchars(addslashes($r['name'])) ?>')"
              class="role-delete-btn" title="Rolle löschen" style="flex-shrink:0">
        <?= icon('trash',14) ?>
      </button>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
    </div>

    <!-- Neue Rolle -->
    <?php if ($dbMode==='db'): ?>
    <div class="card" style="margin-top:16px">
      <div class="card-title" style="font-size:11px;letter-spacing:1px;text-transform:uppercase;color:var(--text3)">Neue Rolle erstellen</div>
      <form method="POST">
        <input type="hidden" name="_action" value="save_role">
        <input type="hidden" name="id" value="0">
        <input type="hidden" name="permissions" value="">
        <div class="form-group">
          <input type="text" name="name" class="form-control" placeholder="Rollenname *" required>
        </div>
        <div class="form-group">
          <input type="text" name="beschreibung" class="form-control" placeholder="Beschreibung">
        </div>
        <div class="form-group" style="display:flex;align-items:center;gap:10px">
          <label class="form-label" style="margin:0;white-space:nowrap">Farbe</label>
          <input type="color" name="farbe" value="#4f8ef7" style="width:38px;height:32px;border:1px solid var(--border2);background:none;cursor:pointer;padding:2px;border-radius:6px">
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;display:flex;align-items:center;gap:7px">
          <?= icon('plus',15) ?> Rolle erstellen
        </button>
      </form>
    </div>
    <?php endif; ?>
  </div>

  <!-- ── Rechte Editor ───────────────────────────────────────────── -->
  <?php if ($editRole): ?>
  <div class="card">
    <div style="display:flex;align-items:center;gap:12px;margin-bottom:20px;flex-wrap:wrap">
      <span style="width:14px;height:14px;border-radius:50%;background:<?= htmlspecialchars($editRole['farbe']) ?>;flex-shrink:0"></span>
      <h3 style="color:var(--text);margin:0;font-size:17px;font-weight:700"><?= htmlspecialchars($editRole['name']) ?></h3>
      <?php if ($editRole['permissions']==='all'): ?>
      <span class="badge badge-red">Administrator — Alle Rechte</span>
      <?php endif; ?>
      <?php if (!empty($editRole['beschreibung'])): ?>
      <span style="font-size:12.5px;color:var(--text3)"><?= htmlspecialchars($editRole['beschreibung']) ?></span>
      <?php endif; ?>
    </div>

    <?php if ($editRole['permissions'] !== 'all' && $dbMode==='db'): ?>
    <?php $activePerms = array_filter(explode(',', $editRole['permissions'] ?? '')); ?>
    <form method="POST">
      <input type="hidden" name="_action" value="save_role">
      <input type="hidden" name="id" value="<?= $editRole['id'] ?>">
      <input type="hidden" name="permissions" id="permissions-input" value="<?= htmlspecialchars($editRole['permissions'] ?? '') ?>">

      <!-- Name / Beschreibung / Farbe bearbeiten -->
      <div style="display:grid;grid-template-columns:1fr 1fr auto;gap:12px;margin-bottom:16px;align-items:end">
        <div class="form-group" style="margin:0">
          <label class="form-label">Rollenname</label>
          <input type="text" name="name" class="form-control" required value="<?= htmlspecialchars($editRole['name']) ?>">
        </div>
        <div class="form-group" style="margin:0">
          <label class="form-label">Beschreibung</label>
          <input type="text" name="beschreibung" class="form-control" value="<?= htmlspecialchars($editRole['beschreibung'] ?? '') ?>" placeholder="Optional">
        </div>
        <div class="form-group" style="margin:0">
          <label class="form-label">Farbe</label>
          <input type="color" name="farbe" value="<?= htmlspecialchars($editRole['farbe']) ?>" style="width:42px;height:38px;border:1px solid var(--border2);background:none;cursor:pointer;padding:2px;border-radius:6px;display:block">
        </div>
      </div>
      <!-- Sicherheitsstufen -->
      <div style="margin-bottom:20px;padding-bottom:20px;border-bottom:1px solid var(--border)">
        <label class="form-label">Max. einsehbare Sicherheitsstufe</label>
        <?php if ($editRole['id'] == 1): ?>
        <input type="hidden" name="max_sicherheitsstufe" value="5">
        <div style="display:flex;align-items:center;gap:10px;padding:10px 14px;background:var(--red-bg);border:1px solid var(--red-bd);border-radius:var(--radius)">
          <?= icon('shield',15) ?>
          <span style="font-size:13px;color:var(--text2)">Die Administrator-Rolle hat immer <strong style="color:var(--red)">vollen Zugriff auf alle Sicherheitsstufen</strong> und kann nicht eingeschränkt werden.</span>
        </div>
        <?php else: ?>
        <p style="font-size:12px;color:var(--text3);margin-bottom:10px">Personen mit höherer Sicherheitsstufe sind für diese Rolle nicht sichtbar.</p>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <?php for ($i = 0; $i <= 5; $i++):
            $maxStufe = (int)($editRole['max_sicherheitsstufe'] ?? 5);
          ?>
          <label style="display:flex;align-items:center;gap:6px;cursor:pointer;padding:8px 16px;border-radius:8px;border:1px solid <?= $maxStufe===$i?'var(--blue)':'var(--border)' ?>;background:<?= $maxStufe===$i?'var(--blue-bg)':'transparent' ?>">
            <input type="radio" name="max_sicherheitsstufe" value="<?= $i ?>" <?= $maxStufe===$i?'checked':'' ?> style="accent-color:var(--blue)">
            <span style="font-size:13px;font-weight:500;color:var(--text)">Bis Stufe <?= $i ?></span>
          </label>
          <?php endfor; ?>
        </div>
        <?php endif; ?>
      </div>

      <?php foreach ($groups as $group): ?>
      <div class="perm-group">
        <div class="perm-group-title"><?= $group ?></div>
        <?php foreach ($ALL_PERMISSIONS as $p): if ($p['group']!==$group) continue; $isActive = in_array($p['id'],$activePerms); ?>
        <div class="perm-item <?= $isActive?'active':'' ?>" data-perm="<?= $p['id'] ?>" onclick="togglePerm(this)">
          <div class="perm-check"><?= $isActive ? icon('check',11) : '' ?></div>
          <span class="perm-label"><?= htmlspecialchars($p['label']) ?></span>
          <code class="perm-code"><?= $p['id'] ?></code>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endforeach; ?>

      <div style="display:flex;gap:10px;margin-top:16px;padding-top:16px;border-top:1px solid var(--border)">
        <button type="submit" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:7px">
          <?= icon('check',15) ?> Speichern
        </button>
      </div>
    </form>

    <?php elseif ($editRole['permissions'] === 'all'): ?>
    <form method="POST">
      <input type="hidden" name="_action" value="save_role">
      <input type="hidden" name="id" value="<?= $editRole['id'] ?>">
      <input type="hidden" name="permissions" value="all">
      <div style="display:grid;grid-template-columns:1fr 1fr auto;gap:12px;margin-bottom:16px;align-items:end">
        <div class="form-group" style="margin:0">
          <label class="form-label">Rollenname</label>
          <input type="text" name="name" class="form-control" required value="<?= htmlspecialchars($editRole['name']) ?>">
        </div>
        <div class="form-group" style="margin:0">
          <label class="form-label">Beschreibung</label>
          <input type="text" name="beschreibung" class="form-control" value="<?= htmlspecialchars($editRole['beschreibung'] ?? '') ?>" placeholder="Optional">
        </div>
        <div class="form-group" style="margin:0">
          <label class="form-label">Farbe</label>
          <input type="color" name="farbe" value="<?= htmlspecialchars($editRole['farbe']) ?>" style="width:42px;height:38px;border:1px solid var(--border2);background:none;cursor:pointer;padding:2px;border-radius:6px;display:block">
        </div>
      </div>
      <div style="margin-bottom:16px">
        <label class="form-label">Max. einsehbare Sicherheitsstufe</label>
        <input type="hidden" name="max_sicherheitsstufe" value="5">
        <div style="display:flex;align-items:center;gap:10px;padding:10px 14px;margin-top:8px;background:var(--red-bg);border:1px solid var(--red-bd);border-radius:var(--radius)">
          <?= icon('shield',15) ?>
          <span style="font-size:13px;color:var(--text2)">Die Administrator-Rolle hat immer <strong style="color:var(--red)">vollen Zugriff auf alle Sicherheitsstufen</strong> und kann nicht eingeschränkt werden.</span>
        </div>
      </div>
      <div style="background:var(--red-bg);border:1px solid var(--red-bd);border-radius:var(--radius);padding:14px;font-size:13.5px;color:var(--text2);line-height:1.6;margin-bottom:16px;display:flex;align-items:center;gap:10px">
        <?= icon('shield',16) ?> Diese Rolle hat <strong style="color:var(--red)">&nbsp;uneingeschränkten Vollzugriff</strong>. Einzelne Berechtigungen können nicht angepasst werden.
      </div>
      <button type="submit" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:7px">
        <?= icon('check',15) ?> Speichern
      </button>
    </form>

    <?php else: ?>
    <?php foreach ($groups as $group): $activePerms = array_filter(explode(',', $editRole['permissions'] ?? '')); ?>
    <div class="perm-group">
      <div class="perm-group-title"><?= $group ?></div>
      <?php foreach ($ALL_PERMISSIONS as $p): if ($p['group']!==$group) continue; $isActive = in_array($p['id'],$activePerms); ?>
      <div class="perm-item <?= $isActive?'active':'' ?>" style="cursor:default">
        <div class="perm-check"><?= $isActive ? icon('check',11) : '' ?></div>
        <span class="perm-label"><?= htmlspecialchars($p['label']) ?></span>
        <code class="perm-code"><?= $p['id'] ?></code>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<style>
.role-delete-btn {
  background: none; border: none; color: var(--text3); cursor: pointer;
  padding: 4px; border-radius: 6px; display: flex; align-items: center;
  transition: color .15s, background .15s; opacity: 0;
}
.role-item:hover .role-delete-btn { opacity: 1; }
.role-delete-btn:hover { color: var(--red); background: var(--red-bg); }
.draggable-item { transition: background .15s; }
.draggable-item.drag-over { background: var(--blue-bg); border-color: var(--blue-bd); }
.draggable-item.dragging { opacity: .4; }
</style>

<script>
// ── Permissions Toggle ─────────────────────────────────────────────
function togglePerm(el) {
  const active = el.classList.toggle('active');
  const check  = el.querySelector('.perm-check');
  check.innerHTML = active ? `<?= icon('check',11) ?>` : '';
  updatePermInput();
}
function updatePermInput() {
  const active = [...document.querySelectorAll('.perm-item.active')].map(el => el.dataset.perm);
  const inp = document.getElementById('permissions-input');
  if (inp) inp.value = active.join(',');
}

// ── Drag & Drop Sortierung ─────────────────────────────────────────
<?php if ($dbMode === 'db'): ?>
(function() {
  const list  = document.getElementById('role-sort-list');
  if (!list) return;
  let dragEl  = null;

  list.querySelectorAll('.draggable-item').forEach(item => {
    item.setAttribute('draggable', 'true');

    item.addEventListener('dragstart', e => {
      dragEl = item;
      item.classList.add('dragging');
      e.dataTransfer.effectAllowed = 'move';
    });
    item.addEventListener('dragend', () => {
      item.classList.remove('dragging');
      list.querySelectorAll('.drag-over').forEach(el => el.classList.remove('drag-over'));
      saveOrder();
    });
    item.addEventListener('dragover', e => {
      e.preventDefault();
      if (item === dragEl) return;
      list.querySelectorAll('.drag-over').forEach(el => el.classList.remove('drag-over'));
      item.classList.add('drag-over');
      const rect = item.getBoundingClientRect();
      const mid  = rect.top + rect.height / 2;
      if (e.clientY < mid) {
        list.insertBefore(dragEl, item);
      } else {
        list.insertBefore(dragEl, item.nextSibling);
      }
    });
    item.addEventListener('dragleave', () => item.classList.remove('drag-over'));
  });

  function saveOrder() {
    const ids = [...list.querySelectorAll('.draggable-item')].map(el => el.dataset.id);
    const fd  = new FormData();
    fd.append('_action', 'save_order');
    fd.append('order', JSON.stringify(ids));
    fetch('index.php?page=rollen', { method: 'POST', body: fd })
      .then(r => r.json())
      .then(() => {
        // kurz grün aufleuchten
        list.style.outline = '2px solid var(--green)';
        setTimeout(() => list.style.outline = '', 600);
      });
  }
})();
<?php endif; ?>
</script>

<?php
$content = ob_get_clean();
renderLayout('Rollen & Rechte', $content, 'rollen');
