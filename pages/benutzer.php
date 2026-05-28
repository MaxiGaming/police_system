<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
requireLogin();
requirePermission('user.read');

$cfg      = loadConfig();
$dbMode   = $cfg['system']['db_mode'] ?? 'manual';
$canWrite = hasPermission('user.write');
$canDelete= hasPermission('user.delete');
$isAdmin  = hasPermission('all') || hasPermission('rollen.manage');
$pdo      = $dbMode === 'db' ? getDB() : null;
$msg      = '';

// ── DB: Gruppen-Tabelle sicherstellen ─────────────────────────────
if ($pdo) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `benutzer_gruppen` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(200) NOT NULL,
            `filter` VARCHAR(100) NOT NULL,
            `beschreibung` TEXT,
            `sortierung` INT DEFAULT 0,
            `erstellt` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB");
    } catch (Exception $e) {}
}

function getUsers(string $dbMode, ?PDO $pdo, string $filter = ''): array {
    if ($dbMode === 'db' && $pdo) {
        if ($filter !== '') {
            $stmt = $pdo->prepare("SELECT b.*, r.name as rolle_name, r.farbe as rolle_farbe
                FROM benutzer b LEFT JOIN rollen r ON b.rollen_id=r.id
                WHERE b.badge LIKE ? ORDER BY b.name");
            $stmt->execute(["%$filter%"]);
        } else {
            $stmt = $pdo->query("SELECT b.*, r.name as rolle_name, r.farbe as rolle_farbe
                FROM benutzer b LEFT JOIN rollen r ON b.rollen_id=r.id ORDER BY b.name");
        }
        return $stmt->fetchAll();
    }
    return getLocalUsers();
}
function getRoles(string $dbMode, ?PDO $pdo): array {
    if ($dbMode === 'db' && $pdo) return $pdo->query("SELECT * FROM rollen ORDER BY sortierung,id")->fetchAll();
    return getLocalRoles();
}
function getGruppen(?PDO $pdo): array {
    if (!$pdo) return [];
    return $pdo->query("SELECT * FROM benutzer_gruppen ORDER BY sortierung,id")->fetchAll();
}

function getRoleSortierung(int $roleId, ?PDO $pdo): int {
    if (!$pdo) return 999;
    $stmt = $pdo->prepare("SELECT sortierung FROM rollen WHERE id=?");
    $stmt->execute([$roleId]);
    return (int)($stmt->fetchColumn() ?? 999);
}

function generatePassword(int $len = 10): string {
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789!@#';
    $pass = '';
    for ($i = 0; $i < $len; $i++) $pass .= $chars[random_int(0, strlen($chars)-1)];
    return $pass;
}

// ── POST Actions ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    $action = $_POST['_action'] ?? 'save';

    // Gruppe speichern
    if ($action === 'save_gruppe' && $canWrite) {
        $gid   = (int)($_POST['gruppe_id'] ?? 0);
        $gname = trim($_POST['gruppe_name'] ?? '');
        $gfilt = trim($_POST['gruppe_filter'] ?? '');
        $gdesc = trim($_POST['gruppe_beschreibung'] ?? '');
        if (!$gname) { $msg = 'error:Gruppenname ist erforderlich.'; goto render; }
        if ($gid) {
            $pdo->prepare("UPDATE benutzer_gruppen SET name=?,filter=?,beschreibung=? WHERE id=?")
                ->execute([$gname,$gfilt,$gdesc,$gid]);
            logAction('Gruppe bearbeitet', 'Benutzer', "Name: $gname, Filter: $gfilt");
        } else {
            $maxSort = (int)$pdo->query("SELECT COALESCE(MAX(sortierung),0) FROM benutzer_gruppen")->fetchColumn();
            $pdo->prepare("INSERT INTO benutzer_gruppen (name,filter,beschreibung,sortierung) VALUES (?,?,?,?)")
                ->execute([$gname,$gfilt,$gdesc,$maxSort+1]);
            logAction('Gruppe erstellt', 'Benutzer', "Name: $gname, Filter: $gfilt");
        }
        setFlash("Gruppe gespeichert.");
        header('Location: index.php?page=benutzer'); exit;
    }

    // Gruppe löschen
    if ($action === 'delete_gruppe' && $canWrite) {
        $gid = (int)($_POST['gruppe_id'] ?? 0);
        $pdo->prepare("DELETE FROM benutzer_gruppen WHERE id=?")->execute([$gid]);
        setFlash('Gruppe gelöscht.');
        header('Location: index.php?page=benutzer'); exit;
    }

    // Passwort zurücksetzen
    if ($action === 'reset_pass' && $isAdmin) {
        $uid    = (int)($_POST['uid'] ?? 0);
        $newPass = generatePassword();
        $pdo->prepare("UPDATE benutzer SET passwort=? WHERE id=?")->execute([password_hash($newPass, PASSWORD_BCRYPT), $uid]);
        $badgeRow = $pdo->prepare("SELECT badge FROM benutzer WHERE id=?");
        $badgeRow->execute([$uid]);
        $resetBadge = $badgeRow->fetchColumn() ?: '';
        $_SESSION['last_created_badge'] = $resetBadge;
        logAction('Passwort zurückgesetzt', 'Benutzer', "Badge: $resetBadge", null, null, (string)$uid, $resetBadge);
        $msg = 'success:Passwort zurückgesetzt. Passwort: ' . $newPass;
        goto render;
    }

    // Benutzer speichern
    if ($canWrite) {
        $id     = (int)($_POST['id'] ?? 0);
        $name   = trim($_POST['name'] ?? '');
        $badge  = trim($_POST['badge'] ?? '');
        $roleId = (int)($_POST['rollen_id'] ?? 1);
        $status = $_POST['status'] ?? 'aktiv';
        if (!$name || !$badge) { $msg = 'error:Name und Dienstnummer sind Pflichtfelder.'; goto render; }

        // Sicherheitsprüfung: Rolle nicht höher als eigene vergeben (außer Admin)
        $currentUser = getCurrentUser();
        $myPerms = $currentUser['permissions'] ?? '';
        if ($myPerms !== 'all') {
            $mySort     = getRoleSortierung((int)($currentUser['rollen_id'] ?? 0), $pdo);
            $targetSort = getRoleSortierung($roleId, $pdo);
            // Niedrigere sortierung = höhere Position (sortierung 0 = ganz oben)
            if ($targetSort < $mySort) {
                $msg = 'error:Du kannst keine Rolle vergeben die höher ist als deine eigene.';
                goto render;
            }
            // Auch beim Bearbeiten: eigene Rolle nicht ändern
            if ($id === (int)$currentUser['id']) {
                $msg = 'error:Du kannst deine eigene Rolle nicht ändern.';
                goto render;
            }
        }
        if ($id) {
            $oldU = $pdo->prepare("SELECT * FROM benutzer WHERE id=?"); $oldU->execute([$id]); $oldU = $oldU->fetch();
            $pdo->prepare("UPDATE benutzer SET name=?,badge=?,rollen_id=?,status=? WHERE id=?")->execute([$name,$badge,$roleId,$status,$id]);
            $chg = [];
            if ($oldU['name']!==$name) $chg[] = "Name: '{$oldU['name']}' → '$name'";
            if ($oldU['badge']!==$badge) $chg[] = "Badge: '{$oldU['badge']}' → '$badge'";
            if ((int)$oldU['rollen_id']!==$roleId) $chg[] = "Rolle geändert";
            if ($oldU['status']!==$status) $chg[] = "Status: '{$oldU['status']}' → '$status'";
            logAction('Benutzer bearbeitet', 'Benutzer', implode('; ',$chg)?:'Keine Änderungen', $oldU['name'], $name, (string)$id, $name);
            $msg = 'success:Benutzer gespeichert.';
        } else {
            $newPass = generatePassword();
            $pdo->prepare("INSERT INTO benutzer (name,badge,passwort,rollen_id,status) VALUES (?,?,?,?,?)")
                ->execute([$name,$badge,password_hash($newPass, PASSWORD_BCRYPT),$roleId,$status]);
            logAction('Benutzer angelegt', 'Benutzer', "Badge: $badge", null, $name, null, $name);
            $_SESSION['last_created_badge'] = $badge;
            $msg = 'success:Benutzer angelegt. Passwort: ' . $newPass;
        }
    }
}

if (isset($_GET['delete']) && $canDelete && $pdo) {
    $id = (int)$_GET['delete'];
    if ($id !== (int)getCurrentUser()['id']) $pdo->prepare("DELETE FROM benutzer WHERE id=?")->execute([$id]);
    setFlash('Benutzer gelöscht.');
    header('Location: index.php?page=benutzer'); exit;
}

render:
$gruppen      = getGruppen($pdo);
$roles        = getRoles($dbMode, $pdo);
$activeGruppe = (int)($_GET['gruppe'] ?? 0);
$filterStr    = '';
if ($activeGruppe && $pdo) {
    $gRow = $pdo->prepare("SELECT filter FROM benutzer_gruppen WHERE id=?");
    $gRow->execute([$activeGruppe]);
    $filterStr = $gRow->fetchColumn() ?: '';
}
$users = getUsers($dbMode, $pdo, $filterStr);
$editUser = null; // Edit per JS Modal

function initials(string $n): string {
    $p = explode(' ', trim($n));
    return strtoupper(implode('', array_map(fn($x) => $x[0] ?? '', array_slice($p,0,2))));
}

ob_start(); ?>
<div class="page-header">
  <h1 class="page-title">Benutzerverwaltung</h1>
  <div style="display:flex;gap:8px">
    <?php if ($canWrite && $dbMode==='db'): ?>
    <button class="btn btn-secondary" onclick="openModal('modal-gruppe')" style="display:inline-flex;align-items:center;gap:7px">
      <?= icon('module',15) ?> Gruppe verwalten
    </button>
    <button class="btn btn-primary" onclick="newUserModal()" style="display:inline-flex;align-items:center;gap:7px">
      <?= icon('plus',16) ?> Benutzer anlegen
    </button>
    <?php endif; ?>
  </div>
</div>

<?php if ($dbMode !== 'db'): ?>
<div class="alert alert-info"><?= icon('alert',14) ?> Im lokalen Modus können Benutzer nur angezeigt werden.</div>
<?php endif; ?>

<?php $flash = getFlash(); if ($flash): ?>
<div class="alert alert-<?= $flash['type'] ?>"><?= icon($flash['type']==='error'?'alert':'check',14) ?> <?= htmlspecialchars($flash['msg']) ?></div>
<?php endif; ?>

<?php if ($msg):
  [$type,$text] = explode(':', $msg, 2);
  $isNewUser = str_contains($text, 'Passwort:') && str_contains($text, 'angelegt');
  $isResetPass = str_contains($text, 'Passwort:') && str_contains($text, 'zurückgesetzt');
?>
<?php if ($isNewUser || $isResetPass):
  preg_match('/Passwort: (\S+)/', $text, $passMatch);
  $shownPass  = $passMatch[1] ?? '';
  $shownBadge = $_SESSION['last_created_badge'] ?? '';
  $cfg2       = loadConfig();
  $website    = ($cfg2['system']['website'] ?? 'test.rheinlandnetzwerk.de');
?>
<div class="alert alert-success no-autohide" id="creds-card" style="flex-direction:column;align-items:flex-start;gap:12px">
  <div style="display:flex;align-items:center;gap:8px;font-weight:600">
    <?= icon('check',15) ?> <?= $isResetPass ? 'Passwort zurückgesetzt' : 'Benutzer erfolgreich angelegt' ?>
  </div>
  <div style="background:rgba(0,0,0,0.3);border:1px solid rgba(255,255,255,0.15);border-radius:10px;padding:16px 20px;width:100%;font-family:var(--font-mono);font-size:14px;line-height:2">
    <div><span style="color:var(--text3)">Dienstnummer:</span> <strong style="color:#fff;font-size:15px"><?= htmlspecialchars($shownBadge) ?></strong></div>
    <div><span style="color:var(--text3)">Passwort:</span> <strong style="color:#fff;font-size:15px;letter-spacing:1px"><?= htmlspecialchars($shownPass) ?></strong></div>
    <div style="margin-top:6px;padding-top:10px;border-top:1px solid rgba(255,255,255,0.1)"><span style="color:var(--text3)">Website:</span> <span style="color:var(--blue)"><?= htmlspecialchars($website) ?></span></div>
  </div>
  <div style="display:flex;gap:10px">
    <button id="copy-creds-btn" onclick="copyCredentials('<?= htmlspecialchars(addslashes($shownBadge)) ?>','<?= htmlspecialchars(addslashes($shownPass)) ?>','<?= htmlspecialchars(addslashes($website)) ?>')"
            style="display:inline-flex;align-items:center;gap:8px;padding:9px 18px;background:var(--blue);border:none;border-radius:8px;color:#fff;cursor:pointer;font-family:var(--font);font-size:13px;font-weight:600">
      <?= icon('copy',15) ?> Alles kopieren
    </button>
    <button onclick="document.getElementById('creds-card').remove()"
            style="display:inline-flex;align-items:center;gap:8px;padding:9px 18px;background:var(--bg3);border:1px solid var(--border2);border-radius:8px;color:var(--text2);cursor:pointer;font-family:var(--font);font-size:13px;font-weight:600">
      <?= icon('check',15) ?> Fertig
    </button>
  </div>
</div>
<?php else: ?>
<div class="alert alert-<?= $type==='error'?'error':'success' ?>">
  <?= icon($type==='error'?'alert':'check', 14) ?> <?= htmlspecialchars($text) ?>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- Gruppen-Tabs -->
<?php if ($gruppen): ?>
<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:20px;padding-bottom:16px;border-bottom:1px solid var(--border)">
  <a href="index.php?page=benutzer" class="btn <?= !$activeGruppe?'btn-primary':'btn-secondary' ?> btn-sm" style="display:inline-flex;align-items:center;gap:6px">
    <?= icon('users',13) ?> Alle
  </a>
  <?php foreach ($gruppen as $g): ?>
  <a href="index.php?page=benutzer&gruppe=<?= $g['id'] ?>"
     class="btn <?= $activeGruppe==$g['id']?'btn-primary':'btn-secondary' ?> btn-sm"
     style="display:inline-flex;align-items:center;gap:6px">
    <?= icon('users',13) ?> <?= htmlspecialchars($g['name']) ?>
    <?php if ($g['filter']): ?>
    <span style="opacity:.6;font-size:10px"><?= htmlspecialchars(strtoupper($g['filter'])) ?></span>
    <?php endif; ?>
  </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Benutzer Grid -->
<div class="user-grid">
<?php foreach ($users as $u):
  $roleColor = htmlspecialchars($u['rolle_farbe'] ?? '#4f8ef7');
  $roleName  = htmlspecialchars($u['rolle_name'] ?? 'Unbekannt');
?>
<div class="user-card">
  <div class="user-card-head">
    <div class="user-card-avatar" style="border-color:<?= $roleColor ?>;color:<?= $roleColor ?>;background:<?= $roleColor ?>22">
      <?= initials($u['name']) ?>
    </div>
    <div style="flex:1">
      <div class="user-card-name"><?= htmlspecialchars($u['name']) ?></div>
      <div class="user-card-badge"><?= htmlspecialchars($u['badge']) ?></div>
    </div>
    <span class="badge <?= $u['status']==='aktiv'?'badge-green':($u['status']==='gesperrt'?'badge-red':'badge-gray') ?>">
      <?= htmlspecialchars($u['status']) ?>
    </span>
  </div>
  <div class="user-card-meta" style="display:flex;align-items:center;gap:6px">
    <?= icon('key',13) ?> <span style="color:<?= $roleColor ?>"><?= $roleName ?></span>
  </div>
  <?php if ($canWrite && $dbMode==='db'): ?>
  <div class="user-card-actions">
    <button onclick="editUserModal(<?= $u['id'] ?>,'<?= htmlspecialchars(addslashes($u['name'])) ?>','<?= htmlspecialchars(addslashes($u['badge'])) ?>',<?= (int)$u['rollen_id'] ?>,'<?= $u['status'] ?>')"
            class="btn btn-secondary btn-sm" style="flex:1;justify-content:center;display:inline-flex;align-items:center;gap:5px">
      <?= icon('edit',13) ?> Bearbeiten
    </button>
    <?php if ($isAdmin && $u['id'] !== (int)getCurrentUser()['id']): ?>
    <button onclick="resetPassConfirm(<?= $u['id'] ?>,'<?= htmlspecialchars(addslashes($u['name'])) ?>')"
            class="btn btn-secondary btn-sm" style="flex:1;justify-content:center;display:inline-flex;align-items:center;gap:5px">
      <?= icon('key',13) ?> Passwort
    </button>
    <?php endif; ?>
    <?php if ($canDelete && $u['id'] !== (int)getCurrentUser()['id']): ?>
    <button onclick="confirmDelete('index.php?page=benutzer&delete=<?= $u['id'] ?>','<?= htmlspecialchars(addslashes($u['name'])) ?>')"
            class="btn btn-danger btn-sm" style="display:inline-flex;align-items:center;gap:5px">
      <?= icon('trash',13) ?>
    </button>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<?php endforeach; ?>
<?php if (!$users): ?>
<div style="grid-column:1/-1;text-align:center;padding:32px;color:var(--text3)">
  <?= icon('users',28) ?><p style="margin-top:10px">Keine Benutzer in dieser Gruppe.</p>
</div>
<?php endif; ?>
</div>

<!-- Modal: Benutzer anlegen / bearbeiten -->
<?php if ($canWrite && $dbMode==='db'): ?>
<div class="modal-overlay" id="modal-user" style="display:none">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title" id="modal-user-title">Neuen Benutzer anlegen</span>
      <button class="modal-close" onclick="closeModal('modal-user')"><?= icon('x',16) ?></button>
    </div>
    <form method="POST">
      <input type="hidden" name="_action" value="save">
      <input type="hidden" name="id" id="user-id" value="0">
      <div class="form-grid">
        <div class="form-group full">
          <label class="form-label">Name *</label>
          <input type="text" name="name" id="user-name" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">Dienstnummer *</label>
          <input type="text" name="badge" id="user-badge" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">Rolle</label>
          <select name="rollen_id" id="user-rolle" class="form-control">
            <?php
            $currentUserForRoles = getCurrentUser();
            $myPermsForRoles = $currentUserForRoles['permissions'] ?? '';
            $mySortForRoles  = $myPermsForRoles === 'all' ? -1 : getRoleSortierung((int)($currentUserForRoles['rollen_id'] ?? 0), $pdo);
            $allowedRoles = array_filter($roles, fn($r) => $myPermsForRoles === 'all' || (int)$r['sortierung'] >= $mySortForRoles);
            $defaultRoleId = $allowedRoles ? end($allowedRoles)['id'] : ($roles ? end($roles)['id'] : 1);
            foreach ($allowedRoles as $r): ?>
            <option value="<?= $r['id'] ?>" <?= $defaultRoleId==$r['id']?'selected':'' ?>><?= htmlspecialchars($r['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group full">
          <label class="form-label">Status</label>
          <select name="status" id="user-status" class="form-control">
            <?php foreach (['aktiv','inaktiv','gesperrt'] as $s): ?>
            <option value="<?= $s ?>"><?= $s ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="alert alert-info" id="pass-hint" style="margin-top:4px">
        <?= icon('key',14) ?> Das Passwort wird automatisch generiert und nach dem Speichern angezeigt.
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-user')">Abbrechen</button>
        <button type="submit" class="btn btn-primary" id="user-submit-btn">Benutzer anlegen</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Gruppe verwalten -->
<div class="modal-overlay" id="modal-gruppe" style="display:none">
  <div class="modal" style="max-width:520px">
    <div class="modal-header">
      <span class="modal-title">Gruppen verwalten</span>
      <button class="modal-close" onclick="closeModal('modal-gruppe')"><?= icon('x',16) ?></button>
    </div>

    <!-- Bestehende Gruppen -->
    <?php if ($gruppen): ?>
    <div style="margin-bottom:20px">
      <div style="font-size:11px;color:var(--text3);text-transform:uppercase;letter-spacing:.5px;margin-bottom:10px">Bestehende Gruppen</div>
      <?php foreach ($gruppen as $g): ?>
      <div style="display:flex;align-items:center;gap:10px;padding:10px 14px;background:var(--bg3);border:1px solid var(--border);border-radius:var(--radius);margin-bottom:8px">
        <div style="flex:1">
          <div style="font-size:13.5px;font-weight:600;color:var(--text)"><?= htmlspecialchars($g['name']) ?></div>
          <div style="font-size:11.5px;color:var(--text3)">Filter: <code style="color:var(--blue)"><?= htmlspecialchars($g['filter']) ?: '(alle)' ?></code>
          <?php if ($g['beschreibung']): ?> · <?= htmlspecialchars($g['beschreibung']) ?><?php endif; ?></div>
        </div>
        <button onclick="editGruppeModal(<?= $g['id'] ?>,'<?= htmlspecialchars(addslashes($g['name'])) ?>','<?= htmlspecialchars(addslashes($g['filter'])) ?>','<?= htmlspecialchars(addslashes($g['beschreibung']??'')) ?>')"
                class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:4px">
          <?= icon('edit',12) ?>
        </button>
        <form method="POST" style="margin:0" onsubmit="return confirm('Gruppe löschen?')">
          <input type="hidden" name="_action" value="delete_gruppe">
          <input type="hidden" name="gruppe_id" value="<?= $g['id'] ?>">
          <button type="submit" class="btn btn-danger btn-sm" style="display:inline-flex;align-items:center;gap:4px">
            <?= icon('trash',12) ?>
          </button>
        </form>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Neue / Bearbeiten -->
    <div style="border-top:1px solid var(--border);padding-top:16px">
      <div style="font-size:11px;color:var(--text3);text-transform:uppercase;letter-spacing:.5px;margin-bottom:12px" id="gruppe-form-title">Neue Gruppe erstellen</div>
      <form method="POST">
        <input type="hidden" name="_action" value="save_gruppe">
        <input type="hidden" name="gruppe_id" id="gruppe-id" value="0">
        <div class="form-group">
          <label class="form-label">Gruppenname *</label>
          <input type="text" name="gruppe_name" id="gruppe-name" class="form-control" required placeholder="z.B. LSSD Führung">
        </div>
        <div class="form-group">
          <label class="form-label">Filter (Dienstnummer enthält…)</label>
          <input type="text" name="gruppe_filter" id="gruppe-filter" class="form-control" placeholder="z.B. SD — leer = alle Benutzer">
          <div style="font-size:11.5px;color:var(--text3);margin-top:5px">Alle Benutzer deren Dienstnummer diesen Text enthält werden in der Gruppe angezeigt. Leer lassen für alle.</div>
        </div>
        <div class="form-group">
          <label class="form-label">Beschreibung <span style="color:var(--text3);font-size:11px">(optional)</span></label>
          <input type="text" name="gruppe_beschreibung" id="gruppe-beschreibung" class="form-control" placeholder="Kurze Beschreibung">
        </div>
        <div class="modal-footer" style="padding-top:0;border-top:none">
          <button type="button" class="btn btn-secondary" onclick="resetGruppeForm()">Zurücksetzen</button>
          <button type="submit" class="btn btn-primary" id="gruppe-submit-btn">Gruppe erstellen</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal: Passwort zurücksetzen -->
<?php if ($isAdmin): ?>
<div class="modal-overlay" id="modal-reset-pass" style="display:none">
  <div class="modal" style="max-width:420px">
    <div class="modal-header">
      <span class="modal-title">Passwort zurücksetzen</span>
      <button class="modal-close" onclick="closeModal('modal-reset-pass')"><?= icon('x',16) ?></button>
    </div>
    <p style="color:var(--text2);font-size:13.5px;margin-bottom:20px;line-height:1.6">
      Ein neues zufälliges Passwort wird für <strong id="reset-user-name" style="color:var(--text)"></strong> generiert.
    </p>
    <form method="POST">
      <input type="hidden" name="_action" value="reset_pass">
      <input type="hidden" name="uid" id="reset-uid" value="">
      <div class="modal-footer" style="padding-top:0;border-top:none">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-reset-pass')">Abbrechen</button>
        <button type="submit" class="btn btn-danger" style="display:inline-flex;align-items:center;gap:7px">
          <?= icon('key',15) ?> Passwort zurücksetzen
        </button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php endif; ?>

<script>
// ── User Modal ────────────────────────────────────────────────────
function newUserModal() {
  document.getElementById('modal-user-title').textContent = 'Neuen Benutzer anlegen';
  document.getElementById('user-id').value    = '0';
  document.getElementById('user-name').value  = '';
  document.getElementById('user-badge').value = '';
  document.getElementById('user-status').value = 'aktiv';
  document.getElementById('user-submit-btn').textContent = 'Benutzer anlegen';
  const hint = document.getElementById('pass-hint');
  if (hint) hint.style.display = 'flex';
  openModal('modal-user');
}
function editUserModal(id, name, badge, roleId, status) {
  document.getElementById('modal-user-title').textContent = 'Benutzer bearbeiten';
  document.getElementById('user-id').value    = id;
  document.getElementById('user-name').value  = name;
  document.getElementById('user-badge').value = badge;
  document.getElementById('user-rolle').value = roleId;
  document.getElementById('user-status').value = status;
  document.getElementById('user-submit-btn').textContent = 'Speichern';
  const hint = document.getElementById('pass-hint');
  if (hint) hint.style.display = 'none';
  openModal('modal-user');
}

// ── Gruppe Modal ──────────────────────────────────────────────────
function editGruppeModal(id, name, filter, desc) {
  document.getElementById('gruppe-form-title').textContent = 'Gruppe bearbeiten';
  document.getElementById('gruppe-id').value           = id;
  document.getElementById('gruppe-name').value         = name;
  document.getElementById('gruppe-filter').value       = filter;
  document.getElementById('gruppe-beschreibung').value = desc;
  document.getElementById('gruppe-submit-btn').textContent = 'Speichern';
}
function resetGruppeForm() {
  document.getElementById('gruppe-form-title').textContent = 'Neue Gruppe erstellen';
  document.getElementById('gruppe-id').value           = '0';
  document.getElementById('gruppe-name').value         = '';
  document.getElementById('gruppe-filter').value       = '';
  document.getElementById('gruppe-beschreibung').value = '';
  document.getElementById('gruppe-submit-btn').textContent = 'Gruppe erstellen';
}

// ── Passwort Reset ────────────────────────────────────────────────
function resetPassConfirm(uid, name) {
  document.getElementById('reset-uid').value = uid;
  document.getElementById('reset-user-name').textContent = name;
  openModal('modal-reset-pass');
}

// ── Credentials Copy ──────────────────────────────────────────────
function copyCredentials(badge, pass, website) {
  const text = `Dienstnummer: ${badge}\nPasswort: ${pass}\n\nWebsite: ${website}`;
  navigator.clipboard.writeText(text).then(() => {
    const btn = document.getElementById('copy-creds-btn');
    if (!btn) return;
    const orig = btn.innerHTML;
    btn.textContent = '✓ Kopiert!';
    btn.style.background = 'var(--green)';
    setTimeout(() => { btn.innerHTML = orig; btn.style.background = ''; }, 2000);
  });
}
</script>

<?php
$content = ob_get_clean();
renderLayout('Benutzerverwaltung', $content, 'benutzer');
