<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
requireLogin();
requirePermission('akten.read');

$cfg      = loadConfig();
$dbMode   = $cfg['system']['db_mode'] ?? 'manual';
$canWrite = hasPermission('akten.write');
$canDel   = hasPermission('akten.delete');
$pdo      = $dbMode === 'db' ? getDB() : null;
$msg      = '';

// ── Determine sub-view ─────────────────────────────────────────────
$view      = $_GET['view'] ?? 'list';       // list | detail
$personId  = (int)($_GET['id'] ?? 0);

// ── Helper: max Sicherheitsstufe für aktuellen User ───────────────
function getMaxSicherheitsstufe(?PDO $pdo): int {
    if (!$pdo) return 5;
    $user = getCurrentUser();
    if (!$user) return 0;
    // Admin hat immer vollen Zugriff
    if (($user['permissions'] ?? '') === 'all') return 5;
    $stmt = $pdo->prepare("SELECT max_sicherheitsstufe FROM rollen WHERE id=?");
    $stmt->execute([$user['rollen_id'] ?? 0]);
    $val = $stmt->fetchColumn();
    return $val !== false ? (int)$val : 5;
}

// ── Helper: get gesetze ────────────────────────────────────────────
function getAllGesetze(?PDO $pdo): array {
    if (!$pdo) return [];
    return $pdo->query("SELECT * FROM gesetze WHERE aktiv=1 ORDER BY paragraph")->fetchAll();
}
function getLizenzTypen(?PDO $pdo): array {
    if (!$pdo) return [];
    return $pdo->query("SELECT * FROM lizenzen_typen ORDER BY name")->fetchAll();
}

// ── POST Actions ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canWrite && $pdo) {
    $action = $_POST['_action'] ?? '';

    // Save Person
    if ($action === 'save_person') {
        $id = (int)($_POST['id'] ?? 0);
        $d  = [
            'sicherheitsstufe' => (int)($_POST['sicherheitsstufe'] ?? 0),
            'vorname'    => trim($_POST['vorname'] ?? ''),
            'nachname'   => trim($_POST['nachname'] ?? ''),
            'geschlecht' => $_POST['geschlecht'] ?? 'Männlich',
            'geburtsdatum'=> $_POST['geburtsdatum'] ?? '',
            'groesse'    => (int)($_POST['groesse'] ?? 0) ?: null,
            'augenfarbe' => trim($_POST['augenfarbe'] ?? ''),
            'haarfarbe'  => trim($_POST['haarfarbe'] ?? ''),
            'telefon'    => trim($_POST['telefon'] ?? ''),
            'notizen'    => trim($_POST['notizen'] ?? ''),
            'erstellt_von'=> getCurrentUser()['name'] ?? '',
        ];
        if (!$d['vorname'] || !$d['nachname'] || !$d['geburtsdatum']) {
            $msg = 'error:Vor- und Nachname sowie Geburtsdatum sind Pflichtfelder.';
        } else {
            if ($id) {
                unset($d['erstellt_von']);
                $cols = implode(',', array_map(fn($k) => "`$k`=?", array_keys($d)));
                // Alte Werte holen für Log
                $old = $pdo->prepare("SELECT * FROM personen WHERE id=?");
                $old->execute([$id]); $old = $old->fetch();
                $pdo->prepare("UPDATE personen SET $cols WHERE id=?")->execute([...array_values($d), $id]);
                $changes = [];
                foreach (['vorname','nachname','geschlecht','geburtsdatum','groesse','augenfarbe','haarfarbe','telefon','sicherheitsstufe'] as $field) {
                    if (isset($old[$field]) && isset($d[$field]) && (string)$old[$field] !== (string)$d[$field]) {
                        $changes[] = "$field: '{$old[$field]}' → '{$d[$field]}'";
                    }
                }
                logAction('Person bearbeitet', 'Akten',
                    implode('; ', $changes) ?: 'Keine Änderungen',
                    "{$old['vorname']} {$old['nachname']}",
                    "{$d['vorname']} {$d['nachname']}",
                    (string)$id,
                    "{$d['vorname']} {$d['nachname']}"
                );
            } else {
                $cols = implode(',', array_map(fn($k) => "`$k`", array_keys($d)));
                $vals = implode(',', array_fill(0, count($d), '?'));
                $pdo->prepare("INSERT INTO personen ($cols) VALUES ($vals)")->execute(array_values($d));
                $id = (int)$pdo->lastInsertId();
                logAction('Person angelegt', 'Akten',
                    "Sicherheitsstufe: {$d['sicherheitsstufe']}, Geschlecht: {$d['geschlecht']}",
                    null, "{$d['vorname']} {$d['nachname']}", (string)$id, "{$d['vorname']} {$d['nachname']}"
                );
            }
            header("Location: index.php?page=akten&view=detail&id=$id&saved=1"); exit;
        }
    }

    // Save Waffeneintrag
    if ($action === 'save_waffe' && $personId) {
        $d = [
            'personen_id'  => $personId,
            'typ'          => trim($_POST['waffe_typ'] ?? ''),
            'seriennummer' => trim($_POST['seriennummer'] ?? ''),
            'kaliber'      => trim($_POST['kaliber'] ?? ''),
            'notiz'        => trim($_POST['waffe_notiz'] ?? ''),
            'registriert'  => $_POST['registriert'] ?: null,
        ];
        if ($d['typ']) {
            $pdo->prepare("INSERT INTO waffen (personen_id,typ,seriennummer,kaliber,notiz,registriert) VALUES (?,?,?,?,?,?)")
                ->execute([$d['personen_id'],$d['typ'],$d['seriennummer'],$d['kaliber'],$d['notiz'],$d['registriert']]);
            $pName = $pdo->prepare("SELECT vorname,nachname FROM personen WHERE id=?");
            $pName->execute([$personId]); $pName = $pName->fetch();
            logAction('Waffe eingetragen', 'Akten',
                "Typ: {$d['typ']}, SN: {$d['seriennummer']}, Kaliber: {$d['kaliber']}",
                null, $d['typ'], (string)$personId, "{$pName['vorname']} {$pName['nachname']}"
            );
        }
        header("Location: index.php?page=akten&view=detail&id=$personId&tab=waffen"); exit;
    }

    // Save Lizenz
    if ($action === 'save_lizenz' && $personId) {
        $lizId = (int)($_POST['lizenz_id'] ?? 0);
        if ($lizId) {
            $pdo->prepare("INSERT INTO personen_lizenzen (personen_id,lizenz_id,ausgestellt,ablauf,notiz) VALUES (?,?,?,?,?)")
                ->execute([$personId,$lizId,$_POST['ausgestellt']??null,$_POST['ablauf']??null,trim($_POST['lizenz_notiz']??'')]);
        }
        header("Location: index.php?page=akten&view=detail&id=$personId&tab=lizenzen"); exit;
    }

    // Save Akteneintrag
    if ($action === 'save_eintrag' && $personId) {
        $gesetzeIds = $_POST['gesetze_ids'] ?? [];
        $stvoPunkte = 0; $geldstrafe = 0; $haft = 0;
        if ($gesetzeIds && $pdo) {
            $placeholders = implode(',', array_fill(0, count($gesetzeIds), '?'));
            $rows = $pdo->prepare("SELECT * FROM gesetze WHERE id IN ($placeholders)");
            $rows->execute($gesetzeIds);
            foreach ($rows->fetchAll() as $g) {
                $stvoPunkte += (int)$g['stvo_punkte'];
                $geldstrafe += (int)$g['geldstrafe_min'];
                $haft       += (int)$g['haft_min'];
            }
        }
        $pdo->prepare("INSERT INTO akteneintraege (personen_id,titel,beschreibung,beamter,gesetze_ids,stvo_punkte,geldstrafe,haft_einheiten) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([
                $personId,
                trim($_POST['eintrag_titel'] ?? 'Neuer Eintrag'),
                trim($_POST['eintrag_beschreibung'] ?? ''),
                getCurrentUser()['name'] ?? '',
                implode(',', $gesetzeIds),
                $stvoPunkte, $geldstrafe, $haft
            ]);
        $pName2 = $pdo->prepare("SELECT vorname,nachname FROM personen WHERE id=?");
        $pName2->execute([$personId]); $pName2 = $pName2->fetch();
        logAction('Akteneintrag erstellt', 'Akten',
            "Titel: ".trim($_POST['eintrag_titel']??'').", Gesetze: ".implode(',',$gesetzeIds).", Strafe: {$geldstrafe}€, Haft: {$haft}",
            null, trim($_POST['eintrag_titel']??''), (string)$personId, "{$pName2['vorname']} {$pName2['nachname']}"
        );
        header("Location: index.php?page=akten&view=detail&id=$personId&tab=eintraege"); exit;
    }
}

// DELETE
if (isset($_GET['delete_person']) && $canDel && $pdo) {
    $delId = (int)$_GET['delete_person'];
    $delRow = $pdo->prepare("SELECT vorname, nachname FROM personen WHERE id=?");
    $delRow->execute([$delId]); $delRow = $delRow->fetch();
    $pdo->prepare("DELETE FROM personen WHERE id=?")->execute([$delId]);
    logAction('Person gelöscht', 'Akten', null,
        "{$delRow['vorname']} {$delRow['nachname']}", null, (string)$delId, "{$delRow['vorname']} {$delRow['nachname']}"
    );
    setFlash('Person gelöscht.'); header('Location: index.php?page=akten'); exit;
}
if (isset($_GET['delete_waffe']) && $canWrite && $pdo) {
    $wid = (int)$_GET['delete_waffe'];
    $wRow = $pdo->prepare("SELECT typ,seriennummer FROM waffen WHERE id=?");
    $wRow->execute([$wid]); $wRow = $wRow->fetch();
    $pdo->prepare("DELETE FROM waffen WHERE id=?")->execute([$wid]);
    logAction('Waffe gelöscht', 'Akten', "Typ: {$wRow['typ']}, SN: {$wRow['seriennummer']}", $wRow['typ'], null, (string)$personId);
    header("Location: index.php?page=akten&view=detail&id=$personId&tab=waffen"); exit;
}
if (isset($_GET['delete_lizenz']) && $canWrite && $pdo) {
    $pdo->prepare("DELETE FROM personen_lizenzen WHERE id=?")->execute([(int)$_GET['delete_lizenz']]);
    header("Location: index.php?page=akten&view=detail&id=$personId&tab=lizenzen"); exit;
}
if (isset($_GET['delete_eintrag']) && $canDel && $pdo) {
    $eid2 = (int)$_GET['delete_eintrag'];
    $eRow = $pdo->prepare("SELECT titel FROM akteneintraege WHERE id=?");
    $eRow->execute([$eid2]); $eRow = $eRow->fetch();
    $pdo->prepare("DELETE FROM akteneintraege WHERE id=?")->execute([$eid2]);
    logAction('Akteneintrag gelöscht', 'Akten', "Titel: {$eRow['titel']}", $eRow['titel'], null, (string)$personId);
    header("Location: index.php?page=akten&view=detail&id=$personId&tab=eintraege"); exit;
}

// ── Detail View ────────────────────────────────────────────────────
if ($view === 'detail' && $personId && $pdo) {
    $person = $pdo->prepare("SELECT * FROM personen WHERE id=?");
    $person->execute([$personId]);
    $person = $person->fetch();
    if (!$person) { header('Location: index.php?page=akten'); exit; }
    // Sicherheitsstufe prüfen
    $maxStufe = getMaxSicherheitsstufe($pdo);
    if ((int)$person['sicherheitsstufe'] > $maxStufe) {
        setFlash('Zugriff verweigert: Sicherheitsstufe dieser Person liegt über deiner Berechtigung.','error');
        header('Location: index.php?page=akten'); exit;
    }

    $tab      = $_GET['tab'] ?? 'info';
    $waffen   = $pdo->prepare("SELECT * FROM waffen WHERE personen_id=? ORDER BY registriert DESC");
    $waffen->execute([$personId]); $waffen = $waffen->fetchAll();
    $lizenzen = $pdo->prepare("SELECT pl.*, lt.name as lizenz_name FROM personen_lizenzen pl JOIN lizenzen_typen lt ON lt.id=pl.lizenz_id WHERE pl.personen_id=?");
    $lizenzen->execute([$personId]); $lizenzen = $lizenzen->fetchAll();
    $eintraege = $pdo->prepare("SELECT * FROM akteneintraege WHERE personen_id=? ORDER BY erstellt DESC");
    $eintraege->execute([$personId]); $eintraege = $eintraege->fetchAll();
    $allGesetze  = getAllGesetze($pdo);
    $lizenzTypen = getLizenzTypen($pdo);

    // totals
    $totalStvo = array_sum(array_column($eintraege, 'stvo_punkte'));
    $totalGeld = array_sum(array_column($eintraege, 'geldstrafe'));
    $totalHaft = array_sum(array_column($eintraege, 'haft_einheiten'));

    $sicherheitColors = ['0'=>'gray','1'=>'green','2'=>'blue','3'=>'blue','4'=>'amber','5'=>'red'];

    ob_start();
    ?>
    <div class="page-header">
      <div style="display:flex;align-items:center;gap:14px">
        <a href="index.php?page=akten" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:6px">
          <?= icon('chevron-right',14) ?> Zurück
        </a>
        <div>
          <h1 class="page-title" style="margin:0"><?= htmlspecialchars($person['vorname'].' '.$person['nachname']) ?></h1>
          <span style="font-size:12px;color:var(--text3)">Person #<?= $personId ?> · Angelegt: <?= substr($person['erstellt'],0,10) ?></span>
        </div>
      </div>
      <?php if ($canWrite): ?>
      <div style="display:flex;gap:8px">
        <button class="btn btn-secondary btn-sm" onclick="openModal('modal-edit-person')" style="display:inline-flex;align-items:center;gap:6px">
          <?= icon('edit',14) ?> Bearbeiten
        </button>
        <?php if ($canDel): ?>
        <button onclick="confirmDelete('index.php?page=akten&delete_person=<?= $personId ?>','<?= htmlspecialchars($person['vorname'].' '.$person['nachname']) ?>')" class="btn btn-danger btn-sm" style="display:inline-flex;align-items:center;gap:6px">
          <?= icon('trash',14) ?> Löschen
        </button>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>

    <?php if (isset($_GET['saved'])): ?><div class="alert alert-success"><?= icon('check',14) ?> Gespeichert.</div><?php endif; ?>

    <?php
    // Fahndungs-Check
    $aktiveFahndung = null;
    try {
        $fq = $pdo->prepare("SELECT * FROM fahndungen WHERE personen_id=? AND status='Aktiv' ORDER BY FIELD(prioritaet,'Kritisch','Hoch','Mittel','Niedrig') LIMIT 1");
        $fq->execute([$personId]);
        $aktiveFahndung = $fq->fetch();
    } catch (Exception $e) {}
    ?>
    <?php if ($aktiveFahndung): ?>
    <div style="background:var(--red-bg);border:1px solid var(--red-bd);border-radius:var(--radius-lg);padding:16px 20px;margin-bottom:20px;display:flex;align-items:center;gap:14px">
      <span style="color:var(--red);flex-shrink:0"><?= icon('alert',24) ?></span>
      <div style="flex:1">
        <div style="font-size:15px;font-weight:700;color:var(--red);margin-bottom:2px">Person ist zur Fahndung ausgeschrieben</div>
        <div style="font-size:13px;color:var(--text2)"><?= htmlspecialchars($aktiveFahndung['grund']) ?> · Priorität: <strong><?= $aktiveFahndung['prioritaet'] ?></strong> · Ausgeschrieben von: <?= htmlspecialchars($aktiveFahndung['ausgeschrieben_von']??'') ?></div>
      </div>
      <a href="index.php?page=fahndung" class="btn btn-danger btn-sm" style="display:inline-flex;align-items:center;gap:6px;flex-shrink:0">
        <?= icon('eye',13) ?> Zur Fahndung
      </a>
    </div>
    <?php endif; ?>

    <!-- Stats -->
    <div style="display:grid;grid-template-columns:repeat(3,1fr) repeat(3,1fr);grid-template-columns:repeat(6,1fr);gap:14px;margin-bottom:24px">
      <div class="stat-card" style="color:var(--green)"><div class="stat-label">Akteneinträge</div><div class="stat-value"><?= count($eintraege) ?></div></div>

      <div class="stat-card" style="color:var(--amber)"><div class="stat-label">Lizenzen</div><div class="stat-value"><?= count($lizenzen) ?></div></div>
      <div class="stat-card" style="color:var(--amber)"><div class="stat-label">StVO Punkte</div><div class="stat-value"><?= $totalStvo ?></div></div>
      <div class="stat-card" style="color:var(--red)"><div class="stat-label">Geldstrafe</div><div class="stat-value" style="font-size:22px"><?= number_format($totalGeld,0,',','.') ?> €</div></div>
      <div class="stat-card" style="color:var(--blue)"><div class="stat-label">Hafteinheiten</div><div class="stat-value"><?= $totalHaft ?></div></div>
    </div>

    <!-- Tabs -->
    <div class="tab-bar">
      <?php foreach (['info'=>[icon('person',15),'Personendaten'],'eintraege'=>[icon('list',15),'Einträge ('.count($eintraege).')'],'lizenzen'=>[icon('id',15),'Lizenzen ('.count($lizenzen).')']] as $t=>[$ico,$lbl]): ?>
      <a href="index.php?page=akten&view=detail&id=<?= $personId ?>&tab=<?= $t ?>" class="tab-item <?= $tab===$t?'active':'' ?>"><?= $ico ?> <?= $lbl ?></a>
      <?php endforeach; ?>
    </div>

    <!-- TAB: Info -->
    <?php if ($tab === 'info'): ?>
    <div class="card">
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:0">
        <?php
        $sicherheitLabel = ['0'=>'Keine','1'=>'Stufe 1','2'=>'Stufe 2','3'=>'Stufe 3','4'=>'Stufe 4','5'=>'Stufe 5'];
        $sc = $sicherheitColors[(string)$person['sicherheitsstufe']] ?? 'gray';
        $fields = [
            ['Sicherheitsstufe', '<span class="badge badge-'.$sc.'">'.$sicherheitLabel[$person['sicherheitsstufe']].'</span>'],
            ['Geschlecht', htmlspecialchars($person['geschlecht'])],
            ['Geburtsdatum', htmlspecialchars($person['geburtsdatum'])],
            ['Größe', $person['groesse'] ? $person['groesse'].' cm' : '—'],
            ['Augenfarbe', htmlspecialchars($person['augenfarbe'] ?: '—')],
            ['Haarfarbe', htmlspecialchars($person['haarfarbe'] ?: '—')],
            ['Telefon', htmlspecialchars($person['telefon'] ?: '—')],
            ['Angelegt von', htmlspecialchars($person['erstellt_von'] ?: '—')],
            ['Zuletzt geändert', substr($person['geaendert'],0,16)],
        ];
        foreach ($fields as [$l,$v]): ?>
        <div style="padding:14px 16px;border-bottom:1px solid var(--border);border-right:1px solid var(--border)">
          <div style="font-size:11px;color:var(--text3);margin-bottom:4px;text-transform:uppercase;letter-spacing:.5px"><?= $l ?></div>
          <div style="font-size:14px;color:var(--text);font-weight:500"><?= $v ?></div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php if ($person['notizen']): ?>
      <div style="padding:16px;border-top:1px solid var(--border)">
        <div style="font-size:11px;color:var(--text3);margin-bottom:6px;text-transform:uppercase;letter-spacing:.5px">Notizen</div>
        <p style="font-size:14px;color:var(--text2);line-height:1.7;margin:0"><?= nl2br(htmlspecialchars($person['notizen'])) ?></p>
      </div>
      <?php endif; ?>
    </div>

    <!-- TAB: Einträge -->
    <?php elseif ($tab === 'eintraege'): ?>
    <?php if ($canWrite): ?>
    <div style="display:flex;justify-content:flex-end;margin-bottom:16px">
      <button class="btn btn-primary" onclick="openModal('modal-eintrag')" style="display:inline-flex;align-items:center;gap:7px">
        <?= icon('plus',16) ?> Neuer Eintrag
      </button>
    </div>
    <?php endif; ?>
    <?php if (!$eintraege): ?><p style="color:var(--text3);text-align:center;padding:32px">Keine Einträge vorhanden.</p><?php endif; ?>
    <?php
    $now = new DateTime();
    $aktuelleEintraege  = array_filter($eintraege, fn($e) => (new DateTime($e['erstellt']))->diff($now)->h < 24 && (new DateTime($e['erstellt']))->diff($now)->days === 0);
    $abgelaufeneEintraege = array_filter($eintraege, fn($e) => !((new DateTime($e['erstellt']))->diff($now)->h < 24 && (new DateTime($e['erstellt']))->diff($now)->days === 0));

    function renderEintrag($e, $pdo, $personId, $canDel): void { ?>
    <div class="card" style="margin-bottom:12px;<?= (new DateTime($e['erstellt']))->diff(new DateTime())->days > 0 || (new DateTime($e['erstellt']))->diff(new DateTime())->h >= 24 ? 'opacity:.55;filter:grayscale(.4)' : '' ?>">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px">
        <div>
          <div style="font-size:15px;font-weight:600;color:var(--text)"><?= htmlspecialchars($e['titel']) ?></div>
          <div style="font-size:12px;color:var(--text3);margin-top:2px"><?= htmlspecialchars($e['beamter']) ?> · <?= substr($e['erstellt'],0,16) ?></div>
        </div>
        <div style="display:flex;gap:8px;align-items:center">
          <?php if ($e['stvo_punkte']): ?><span class="badge badge-amber"><?= $e['stvo_punkte'] ?> Punkte</span><?php endif; ?>
          <?php if ($e['geldstrafe']): ?><span class="badge badge-red"><?= number_format($e['geldstrafe'],0,',','.') ?> €</span><?php endif; ?>
          <?php if ($e['haft_einheiten']): ?><span class="badge badge-blue"><?= $e['haft_einheiten'] ?> Hafteh.</span><?php endif; ?>
          <?php if ($canDel): ?>
          <button onclick="confirmDelete('index.php?page=akten&view=detail&id=<?= $personId ?>&tab=eintraege&delete_eintrag=<?= $e['id'] ?>','Eintrag')" class="btn btn-danger btn-sm" style="display:inline-flex;align-items:center;gap:4px">
            <?= icon('trash',13) ?>
          </button>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($e['beschreibung']): ?><p style="font-size:13.5px;color:var(--text2);margin:0 0 10px;line-height:1.6"><?= nl2br(htmlspecialchars($e['beschreibung'])) ?></p><?php endif; ?>
      <?php if ($e['gesetze_ids']): ?>
      <div style="display:flex;flex-wrap:wrap;gap:6px">
        <?php foreach (explode(',', $e['gesetze_ids']) as $gid):
          $g = $pdo->prepare("SELECT paragraph,titel FROM gesetze WHERE id=?");
          $g->execute([trim($gid)]); $g = $g->fetch();
          if ($g): ?>
        <span class="badge badge-blue"><?= htmlspecialchars($g['paragraph'].' '.$g['titel']) ?></span>
        <?php endif; endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
    <?php }
    ?>

    <?php foreach ($aktuelleEintraege as $e): renderEintrag($e, $pdo, $personId, $canDel); endforeach; ?>

    <?php if ($abgelaufeneEintraege): ?>
    <div style="display:flex;align-items:center;gap:12px;margin:20px 0 14px">
      <div style="flex:1;height:1px;background:var(--border)"></div>
      <span style="font-size:11px;color:var(--text3);text-transform:uppercase;letter-spacing:1.5px;white-space:nowrap;display:flex;align-items:center;gap:6px">
        <?= icon('alert',12) ?> Abgelaufen (älter als 24 Stunden)
      </span>
      <div style="flex:1;height:1px;background:var(--border)"></div>
    </div>
    <?php foreach ($abgelaufeneEintraege as $e): renderEintrag($e, $pdo, $personId, $canDel); endforeach; ?>
    <?php endif; ?>



    <!-- TAB: Lizenzen -->
    <?php elseif ($tab === 'lizenzen'): ?>
    <?php if ($canWrite): ?>
    <div style="display:flex;justify-content:flex-end;margin-bottom:16px">
      <button class="btn btn-primary" onclick="openModal('modal-lizenz')" style="display:inline-flex;align-items:center;gap:7px">
        <?= icon('plus',16) ?> Lizenz hinzufügen
      </button>
    </div>
    <?php endif; ?>
    <?php if (!$lizenzen): ?><p style="color:var(--text3);text-align:center;padding:32px">Keine Lizenzen vorhanden.</p><?php endif; ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:14px">
    <?php foreach ($lizenzen as $l): ?>
    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
        <div style="display:flex;align-items:center;gap:10px">
          <div style="width:36px;height:36px;background:var(--blue-bg);border:1px solid var(--blue-bd);border-radius:10px;display:flex;align-items:center;justify-content:center;color:var(--blue)"><?= icon('id',18) ?></div>
          <div>
            <div style="font-weight:600;color:var(--text);font-size:14px"><?= htmlspecialchars($l['lizenz_name']) ?></div>
            <span class="badge badge-green">Aktiv</span>
          </div>
        </div>
        <?php if ($canWrite): ?>
        <button onclick="confirmDelete('index.php?page=akten&view=detail&id=<?= $personId ?>&tab=lizenzen&delete_lizenz=<?= $l['id'] ?>','Lizenz')" class="btn btn-danger btn-sm"><?= icon('trash',13) ?></button>
        <?php endif; ?>
      </div>
      <?php if ($l['ausgestellt']): ?><div style="font-size:12.5px;color:var(--text2)">Ausgestellt: <?= $l['ausgestellt'] ?></div><?php endif; ?>
      <?php if ($l['notiz']): ?><div style="font-size:12.5px;color:var(--text2);margin-top:6px"><?= htmlspecialchars($l['notiz']) ?></div><?php endif; ?>
    </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- MODALS ──────────────────────────────────── -->
    <?php if ($canWrite): ?>

    <!-- Modal: Person bearbeiten -->
    <div class="modal-overlay" id="modal-edit-person" style="display:none">
      <div class="modal" style="max-width:640px">
        <div class="modal-header"><span class="modal-title">Person bearbeiten</span><button class="modal-close" onclick="closeModal('modal-edit-person')"><?= icon('x',16) ?></button></div>
        <form method="POST">
          <input type="hidden" name="_action" value="save_person">
          <input type="hidden" name="id" value="<?= $personId ?>">
          <?= personFormFields($person) ?>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('modal-edit-person')">Abbrechen</button>
            <button type="submit" class="btn btn-primary">Speichern</button>
          </div>
        </form>
      </div>
    </div>



    <!-- Modal: Lizenz -->
    <div class="modal-overlay" id="modal-lizenz" style="display:none">
      <div class="modal">
        <div class="modal-header"><span class="modal-title">Lizenz hinzufügen</span><button class="modal-close" onclick="closeModal('modal-lizenz')"><?= icon('x',16) ?></button></div>
        <form method="POST">
          <input type="hidden" name="_action" value="save_lizenz">
          <div class="form-group">
            <label class="form-label">Lizenztyp *</label>
            <select name="lizenz_id" class="form-control" required>
              <option value="">— Bitte wählen —</option>
              <?php foreach ($lizenzTypen as $lt): ?>
              <option value="<?= $lt['id'] ?>"><?= htmlspecialchars($lt['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Ausgestellt am</label>
            <input type="date" name="ausgestellt" class="form-control">
          </div>
          <div class="form-group"><label class="form-label">Notiz</label><input type="text" name="lizenz_notiz" class="form-control"></div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('modal-lizenz')">Abbrechen</button>
            <button type="submit" class="btn btn-primary">Hinzufügen</button>
          </div>
        </form>
      </div>
    </div>

    <!-- Modal: Akteneintrag -->
    <div class="modal-overlay" id="modal-eintrag" style="display:none">
      <div class="modal" style="max-width:700px">
        <div class="modal-header"><span class="modal-title">Neuer Akteneintrag</span><button class="modal-close" onclick="closeModal('modal-eintrag')"><?= icon('x',16) ?></button></div>
        <form method="POST" id="form-eintrag">
          <input type="hidden" name="_action" value="save_eintrag">
          <div class="form-group"><label class="form-label">Titel</label><input type="text" name="eintrag_titel" class="form-control" required placeholder="z.B. Verkehrskontrolle 18.05.2026"></div>
          <div class="form-group"><label class="form-label">Beschreibung</label><textarea name="eintrag_beschreibung" class="form-control" rows="2" placeholder="Sachverhalt, Bemerkungen..."></textarea></div>

          <div class="form-group">
            <label class="form-label">Gesetze / Verstöße suchen</label>
            <input type="text" id="gesetz-search" class="form-control" placeholder="Paragraph oder Titel suchen..." oninput="filterGesetze(this.value)" style="margin-bottom:8px">
            <div id="gesetz-list" style="border:1px solid var(--border2);border-radius:var(--radius);overflow:hidden;max-height:260px;overflow-y:auto">
              <?php foreach ($allGesetze as $g): ?>
              <div class="gesetz-select-item" id="gitem-<?= $g['id'] ?>"
                   data-search="<?= strtolower(htmlspecialchars($g['paragraph'].' '.$g['titel'].' '.$g['kategorie'])) ?>">
                <label style="display:flex;align-items:center;gap:12px;padding:11px 14px;cursor:pointer;border-bottom:1px solid var(--border)">
                  <input type="checkbox" name="gesetze_ids[]" value="<?= $g['id'] ?>"
                         data-stvo="<?= (int)$g['stvo_punkte'] ?>"
                         data-geld="<?= (int)$g['geldstrafe_min'] ?>"
                         data-haft="<?= (int)$g['haft_min'] ?>"
                         onchange="updateSummary()" style="flex-shrink:0;accent-color:var(--blue)">
                  <div style="flex:1">
                    <div style="font-size:13.5px;font-weight:600;color:var(--text)"><?= htmlspecialchars($g['paragraph']) ?> — <?= htmlspecialchars($g['titel']) ?></div>
                    <div style="display:flex;gap:8px;margin-top:3px;flex-wrap:wrap">
                      <span style="font-size:11px;color:var(--text3)"><?= htmlspecialchars($g['kategorie']) ?></span>
                      <?php if ($g['stvo_punkte']): ?><span style="font-size:11px;color:var(--amber)"><?= $g['stvo_punkte'] ?> Pkt.</span><?php endif; ?>
                      <?php if ($g['geldstrafe_min']): ?><span style="font-size:11px;color:var(--red)"><?= number_format($g['geldstrafe_min'],0,',','.') ?> €</span><?php endif; ?>
                      <?php if ($g['haft_min']): ?><span style="font-size:11px;color:var(--blue)"><?= $g['haft_min'] ?> Hafteh.</span><?php endif; ?>
                    </div>
                  </div>
                </label>
              </div>
              <?php endforeach; ?>
              <?php if (!$allGesetze): ?><p style="padding:16px;color:var(--text3);font-size:13px">Keine Gesetze vorhanden.</p><?php endif; ?>
            </div>
          </div>

          <!-- Live-Übersicht -->
          <div id="eintrag-summary" style="display:none;background:var(--bg3);border:1px solid var(--border2);border-radius:var(--radius);padding:14px;margin-top:4px">
            <div style="font-size:11px;color:var(--text3);text-transform:uppercase;letter-spacing:.5px;margin-bottom:10px">Übersicht für diesen Eintrag</div>
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;text-align:center">
              <div style="background:var(--amber-bg);border:1px solid rgba(245,158,11,.2);border-radius:8px;padding:12px">
                <div style="font-size:22px;font-weight:700;color:var(--amber)" id="sum-stvo">0</div>
                <div style="font-size:11px;color:var(--text3);margin-top:3px">StVO Punkte</div>
              </div>
              <div style="background:var(--red-bg);border:1px solid var(--red-bd);border-radius:8px;padding:12px">
                <div style="font-size:22px;font-weight:700;color:var(--red)" id="sum-geld">0 €</div>
                <div style="font-size:11px;color:var(--text3);margin-top:3px">Geldstrafe</div>
              </div>
              <div style="background:var(--blue-bg);border:1px solid var(--blue-bd);border-radius:8px;padding:12px">
                <div style="font-size:22px;font-weight:700;color:var(--blue)" id="sum-haft">0</div>
                <div style="font-size:11px;color:var(--text3);margin-top:3px">Hafteinheiten</div>
              </div>
            </div>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('modal-eintrag')">Abbrechen</button>
            <button type="submit" class="btn btn-primary">Eintrag speichern</button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>
    <script>
    function filterGesetze(q) {
      q = q.toLowerCase().trim();
      document.querySelectorAll('#gesetz-list .gesetz-select-item').forEach(el => {
        el.style.display = (!q || el.dataset.search.includes(q)) ? '' : 'none';
      });
    }
    function updateSummary() {
      let stvo = 0, geld = 0, haft = 0;
      document.querySelectorAll('#gesetz-list input[type=checkbox]:checked').forEach(cb => {
        stvo += parseInt(cb.dataset.stvo) || 0;
        geld += parseInt(cb.dataset.geld) || 0;
        haft += parseInt(cb.dataset.haft) || 0;
      });
      const any = document.querySelectorAll('#gesetz-list input[type=checkbox]:checked').length > 0;
      document.getElementById('eintrag-summary').style.display = any ? 'block' : 'none';
      document.getElementById('sum-stvo').textContent = stvo;
      document.getElementById('sum-geld').textContent = geld.toLocaleString('de-DE') + ' €';
      document.getElementById('sum-haft').textContent = haft;
    }
    </script>
    <?php
    $content = ob_get_clean();
    renderLayout('Akte: '.$person['vorname'].' '.$person['nachname'], $content, 'akten');
    exit;
}

// ── List View ──────────────────────────────────────────────────────
$search = trim($_GET['q'] ?? '');
$personen = [];
if ($pdo) {
    $maxStufe = getMaxSicherheitsstufe($pdo);
    if ($search) {
        $s = $pdo->prepare("SELECT * FROM personen WHERE vorname LIKE ? OR nachname LIKE ? OR telefon LIKE ? ORDER BY nachname,vorname");
        $s->execute(["%$search%","%$search%","%$search%"]);
    } else {
        $s = $pdo->query("SELECT * FROM personen ORDER BY nachname,vorname");
    }
    $personen = $s->fetchAll();
}

$sicherheitColors = ['0'=>'gray','1'=>'green','2'=>'blue','3'=>'blue','4'=>'amber','5'=>'red'];

ob_start(); ?>
<div class="page-header">
  <h1 class="page-title">Aktensystem</h1>
  <?php if ($canWrite && $pdo): ?>
  <div style="display:flex;gap:8px">
    <button class="btn btn-secondary" onclick="openModal('modal-masseneintrag')" style="display:inline-flex;align-items:center;gap:7px">
      <?= icon('list',16) ?> Masseneintrag
    </button>
    <button class="btn btn-primary" onclick="openModal('modal-new-person')" style="display:inline-flex;align-items:center;gap:7px">
      <?= icon('plus',16) ?> Person anlegen
    </button>
  </div>
  <?php endif; ?>
</div>

<?php if (!$pdo): ?><div class="alert alert-info"><?= icon('alert',14) ?> Datenbankverbindung erforderlich. Bitte im Setup eine Datenbank konfigurieren.</div><?php endif; ?>
<?php $flash=getFlash(); if($flash): ?><div class="alert alert-<?= $flash['type'] ?>"><?= icon($flash['type']==='error'?'alert':'check',14) ?> <?= htmlspecialchars($flash['msg']) ?></div><?php endif; ?>
<?php if ($msg): [$t,$m]=explode(':',$msg,2); echo '<div class="alert alert-'.($t==='error'?'error':'success').'">'.htmlspecialchars($m).'</div>'; endif; ?>

<div class="toolbar">
  <div style="position:relative;flex:1">
    <span style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text3);pointer-events:none"><?= icon('search',16) ?></span>
    <input type="text" id="akten-search" class="form-control" style="padding-left:40px" placeholder="Suche nach Name oder Telefon…" value="<?= htmlspecialchars($search) ?>" oninput="liveSearch(this.value)" autocomplete="off">
  </div>
</div>

<div class="table-wrap">
  <table>
    <thead><tr>
      <th>Sicherheit</th><th>Name</th><th>Geschlecht</th><th>Geburtsdatum</th><th>Telefon</th><th>Einträge</th><th>Angelegt</th><th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($personen as $p):
      $sc = $sicherheitColors[(string)$p['sicherheitsstufe']] ?? 'gray';
      $eCount = $pdo ? (int)$pdo->prepare("SELECT COUNT(*) FROM akteneintraege WHERE personen_id=?") && ($q=$pdo->prepare("SELECT COUNT(*) FROM akteneintraege WHERE personen_id=?")) && $q->execute([$p['id']]) ? $q->fetchColumn() : 0 : 0;
    ?>
    <tr class="person-row" data-search="<?= strtolower(htmlspecialchars($p['vorname'].' '.$p['nachname'].' '.($p['telefon']??''))) ?>">
      <td><span class="badge badge-<?= $sc ?>">Stufe <?= $p['sicherheitsstufe'] ?></span></td>
      <td style="font-weight:600;color:<?= (int)$p['sicherheitsstufe'] > $maxStufe ? 'var(--text3)' : 'var(--text)' ?>">
        <?php
        try {
            $fcheck = $pdo->prepare("SELECT id FROM fahndungen WHERE personen_id=? AND status='Aktiv' LIMIT 1");
            $fcheck->execute([$p['id']]);
            $isFahndung = $fcheck->fetchColumn();
        } catch(Exception $e) { $isFahndung = false; }
        ?>
        <div style="display:flex;align-items:center;gap:8px">
          <?php if ((int)$p['sicherheitsstufe'] > $maxStufe): ?>
          <span style="display:inline-flex;align-items:center;gap:5px">
            <?= icon('key',13) ?>
            <?= htmlspecialchars($p['vorname'].' '.$p['nachname']) ?>
          </span>
          <?php else: ?>
          <?= htmlspecialchars($p['vorname'].' '.$p['nachname']) ?>
          <?php endif; ?>
          <?php if ($isFahndung): ?>
          <span class="badge badge-red" style="display:inline-flex;align-items:center;gap:4px;font-size:10px">
            <?= icon('alert',10) ?> GESUCHT
          </span>
          <?php endif; ?>
        </div>
      </td>
      <td><?= htmlspecialchars($p['geschlecht']) ?></td>
      <td style="color:var(--text3)"><?= $p['geburtsdatum'] ?></td>
      <td style="color:var(--text3)"><?= htmlspecialchars($p['telefon'] ?: '—') ?></td>
      <td><?php
        $q2 = $pdo->prepare("SELECT COUNT(*) FROM akteneintraege WHERE personen_id=?");
        $q2->execute([$p['id']]);
        $cnt = $q2->fetchColumn();
        echo $cnt > 0 ? '<span class="badge badge-red">'.$cnt.'</span>' : '<span style="color:var(--text3)">0</span>';
      ?></td>
      <td style="color:var(--text3)"><?= substr($p['erstellt'],0,10) ?></td>
      <td>
        <div style="display:flex;gap:6px">
          <?php if ((int)$p['sicherheitsstufe'] <= $maxStufe): ?>
          <a href="index.php?page=akten&view=detail&id=<?= $p['id'] ?>" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:5px"><?= icon('eye',13) ?> Öffnen</a>
          <?php else: ?>
          <button onclick="showAccessDenied(<?= $p['sicherheitsstufe'] ?>)" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:5px;opacity:.6;cursor:not-allowed" title="Sicherheitsstufe zu hoch">
            <?= icon('key',13) ?> Öffnen
          </button>
          <?php endif; ?>
          <?php if ($canDel): ?>
          <button onclick="confirmDelete('index.php?page=akten&delete_person=<?= $p['id'] ?>','<?= htmlspecialchars(addslashes($p['vorname'].' '.$p['nachname'])) ?>')" class="btn btn-danger btn-sm" style="display:inline-flex;align-items:center;gap:4px"><?= icon('trash',13) ?></button>
          <?php endif; ?>
        </div>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$personen): ?><tr><td colspan="8" style="text-align:center;color:var(--text3);padding:32px">Keine Personen vorhanden.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>

<!-- Access Denied Modal -->
<div class="modal-overlay" id="modal-access-denied" style="display:none">
  <div class="modal" style="max-width:400px;text-align:center">
    <div style="font-size:48px;margin-bottom:16px;color:var(--red)"><?= icon('key',48) ?></div>
    <h3 style="color:var(--text);font-size:18px;margin-bottom:8px">Zugriff verweigert</h3>
    <p style="color:var(--text2);font-size:13.5px;margin-bottom:8px;line-height:1.7">
      Diese Akte hat <strong id="denied-stufe" style="color:var(--red)"></strong> und liegt über deiner Zugriffsberechtigung.
    </p>
    <p style="color:var(--text3);font-size:12px;margin-bottom:24px">Wende dich an einen Administrator um Zugriff zu erhalten.</p>
    <button onclick="closeModal('modal-access-denied')" class="btn btn-secondary" style="width:100%;justify-content:center">Schließen</button>
  </div>
</div>

<script>
// ── Live-Suche ─────────────────────────────────────────────────────
function liveSearch(q) {
  q = q.toLowerCase().trim();
  document.querySelectorAll('.person-row').forEach(row => {
    const search = row.dataset.search || '';
    row.style.display = (!q || search.includes(q)) ? '' : 'none';
  });
}

// ── Zugriff verweigert ─────────────────────────────────────────────
function showAccessDenied(stufe) {
  document.getElementById('denied-stufe').textContent = 'Sicherheitsstufe ' + stufe;
  openModal('modal-access-denied');
}

// Initiale Suche falls URL-Parameter vorhanden
document.addEventListener('DOMContentLoaded', () => {
  const q = document.getElementById('akten-search')?.value;
  if (q) liveSearch(q);
});
</script>

<!-- Modal: Neue Person -->
<?php if ($canWrite && $pdo): ?>
<div class="modal-overlay" id="modal-new-person" style="display:none">
  <div class="modal" style="max-width:640px">
    <div class="modal-header">
      <span class="modal-title">Person anlegen</span>
      <button class="modal-close" onclick="closeModal('modal-new-person')"><?= icon('x',16) ?></button>
    </div>
    <form method="POST">
      <input type="hidden" name="_action" value="save_person">
      <input type="hidden" name="id" value="0">
      <?= personFormFields() ?>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-new-person')">Abbrechen</button>
        <button type="submit" class="btn btn-primary">Person anlegen</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Modal: Masseneintrag -->
<?php if ($canWrite && $pdo):
  $allGesetzeList = getAllGesetze($pdo);
?>
<div class="modal-overlay" id="modal-masseneintrag" style="display:none">
  <div class="modal" style="max-width:720px">
    <div class="modal-header">
      <span class="modal-title"><?= icon('list',18) ?> Masseneintrag</span>
      <button class="modal-close" onclick="closeModal('modal-masseneintrag')"><?= icon('x',16) ?></button>
    </div>
    <form method="POST" id="form-masseneintrag">
      <input type="hidden" name="_action" value="save_masseneintrag">

      <!-- Personensuche -->
      <div class="form-group">
        <label class="form-label">Personen auswählen *</label>
        <div style="position:relative">
          <span style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text3);pointer-events:none"><?= icon('search',15) ?></span>
          <input type="text" id="massen-search-input" class="form-control" style="padding-left:38px"
                 placeholder="Name eingeben und Person hinzufügen…"
                 oninput="massenSearchPersonen(this.value)" autocomplete="off">
        </div>
        <div id="massen-dropdown" style="display:none;position:relative;background:var(--bg2);border:1px solid var(--border2);border-radius:var(--radius);z-index:100;max-height:180px;overflow-y:auto;margin-top:4px;box-shadow:var(--shadow-lg)"></div>
        <!-- Ausgewählte Personen -->
        <div id="massen-selected-list" style="display:flex;flex-wrap:wrap;gap:8px;margin-top:10px"></div>
        <div id="massen-empty-hint" style="font-size:12px;color:var(--text3);margin-top:6px">Noch keine Personen ausgewählt.</div>
      </div>

      <div class="form-group">
        <label class="form-label">Titel</label>
        <input type="text" name="massen_titel" class="form-control" placeholder="z.B. Verkehrskontrolle 23.05.2026">
      </div>
      <div class="form-group">
        <label class="form-label">Beschreibung</label>
        <textarea name="massen_beschreibung" class="form-control" rows="2" placeholder="Sachverhalt, Bemerkungen..."></textarea>
      </div>

      <!-- Gesetz-Suche -->
      <div class="form-group">
        <label class="form-label">Gesetze / Verstöße</label>
        <input type="text" id="massen-gesetz-search" class="form-control" placeholder="Paragraph oder Titel suchen…"
               oninput="filterMassenGesetze(this.value)" style="margin-bottom:8px">
        <div id="massen-gesetz-list" style="border:1px solid var(--border2);border-radius:var(--radius);overflow:hidden;max-height:240px;overflow-y:auto">
          <?php foreach ($allGesetzeList as $g): ?>
          <div class="gesetz-select-item" id="mgitem-<?= $g['id'] ?>"
               data-search="<?= strtolower(htmlspecialchars($g['paragraph'].' '.$g['titel'].' '.$g['kategorie'])) ?>">
            <label style="display:flex;align-items:center;gap:12px;padding:11px 14px;cursor:pointer;border-bottom:1px solid var(--border)">
              <input type="checkbox" name="massen_gesetze_ids[]" value="<?= $g['id'] ?>"
                     data-stvo="<?= (int)$g['stvo_punkte'] ?>"
                     data-geld="<?= (int)$g['geldstrafe_min'] ?>"
                     data-haft="<?= (int)$g['haft_min'] ?>"
                     onchange="updateMassenSummary()" style="flex-shrink:0;accent-color:var(--blue)">
              <div style="flex:1">
                <div style="font-size:13.5px;font-weight:600;color:var(--text)"><?= htmlspecialchars($g['paragraph']) ?> — <?= htmlspecialchars($g['titel']) ?></div>
                <div style="display:flex;gap:8px;margin-top:3px;flex-wrap:wrap">
                  <span style="font-size:11px;color:var(--text3)"><?= htmlspecialchars($g['kategorie']) ?></span>
                  <?php if ($g['stvo_punkte']): ?><span style="font-size:11px;color:var(--amber)"><?= $g['stvo_punkte'] ?> Pkt.</span><?php endif; ?>
                  <?php if ($g['geldstrafe_min']): ?><span style="font-size:11px;color:var(--red)"><?= number_format($g['geldstrafe_min'],0,',','.') ?> €</span><?php endif; ?>
                  <?php if ($g['haft_min']): ?><span style="font-size:11px;color:var(--blue)"><?= $g['haft_min'] ?> Hafteh.</span><?php endif; ?>
                </div>
              </div>
            </label>
          </div>
          <?php endforeach; ?>
          <?php if (!$allGesetzeList): ?><p style="padding:16px;color:var(--text3);font-size:13px">Keine Gesetze vorhanden.</p><?php endif; ?>
        </div>
      </div>

      <!-- Live-Übersicht -->
      <div id="massen-summary" style="display:none;background:var(--bg3);border:1px solid var(--border2);border-radius:var(--radius);padding:14px;margin-top:4px">
        <div style="font-size:11px;color:var(--text3);text-transform:uppercase;letter-spacing:.5px;margin-bottom:10px">Übersicht pro Person</div>
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;text-align:center">
          <div style="background:var(--amber-bg);border:1px solid rgba(245,158,11,.2);border-radius:8px;padding:12px">
            <div style="font-size:22px;font-weight:700;color:var(--amber)" id="massen-sum-stvo">0</div>
            <div style="font-size:11px;color:var(--text3);margin-top:3px">StVO Punkte</div>
          </div>
          <div style="background:var(--red-bg);border:1px solid var(--red-bd);border-radius:8px;padding:12px">
            <div style="font-size:22px;font-weight:700;color:var(--red)" id="massen-sum-geld">0 €</div>
            <div style="font-size:11px;color:var(--text3);margin-top:3px">Geldstrafe</div>
          </div>
          <div style="background:var(--blue-bg);border:1px solid var(--blue-bd);border-radius:8px;padding:12px">
            <div style="font-size:22px;font-weight:700;color:var(--blue)" id="massen-sum-haft">0</div>
            <div style="font-size:11px;color:var(--text3);margin-top:3px">Hafteinheiten</div>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-masseneintrag')">Abbrechen</button>
        <button type="submit" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:7px" id="massen-submit-btn" disabled>
          <?= icon('list',15) ?> Eintrag für <span id="massen-count">0</span> Person(en) speichern
        </button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
// ── Massensuche ────────────────────────────────────────────────────
let massenSelected = {}; // id -> name
let massenSearchTimer = null;

function massenSearchPersonen(q) {
  clearTimeout(massenSearchTimer);
  const dd = document.getElementById('massen-dropdown');
  if (!q || q.length < 2) { dd.style.display = 'none'; return; }
  massenSearchTimer = setTimeout(() => {
    fetch('index.php?page=akten&ajax_search=' + encodeURIComponent(q))
      .then(r => r.json())
      .then(data => {
        dd.innerHTML = '';
        if (!data.length) {
          dd.innerHTML = '<div style="padding:12px 14px;color:var(--text3);font-size:13px">Keine Person gefunden</div>';
        } else {
          data.forEach(p => {
            if (massenSelected[p.id]) return; // bereits ausgewählt
            const el = document.createElement('div');
            el.style.cssText = 'padding:10px 14px;cursor:pointer;border-bottom:1px solid var(--border);font-size:13px;color:var(--text)';
            el.innerHTML = `<strong>${p.vorname} ${p.nachname}</strong> <span style="color:var(--text3);font-size:11px">geb. ${p.geburtsdatum||'—'}</span>`;
            el.onmouseover = () => el.style.background = 'var(--bg3)';
            el.onmouseout  = () => el.style.background = '';
            el.onclick = () => {
              massenAddPerson(p.id, p.vorname + ' ' + p.nachname);
              document.getElementById('massen-search-input').value = '';
              dd.style.display = 'none';
            };
            dd.appendChild(el);
          });
        }
        dd.style.display = 'block';
      });
  }, 250);
}

function massenAddPerson(id, name) {
  if (massenSelected[id]) return;
  massenSelected[id] = name;
  renderMassenSelected();
}

function massenRemovePerson(id) {
  delete massenSelected[id];
  renderMassenSelected();
}

function renderMassenSelected() {
  const list = document.getElementById('massen-selected-list');
  const hint = document.getElementById('massen-empty-hint');
  const count = Object.keys(massenSelected).length;
  list.innerHTML = '';

  // Hidden inputs entfernen
  document.querySelectorAll('input[name="massen_personen_ids[]"]').forEach(el => el.remove());

  Object.entries(massenSelected).forEach(([id, name]) => {
    // Hidden input
    const inp = document.createElement('input');
    inp.type = 'hidden'; inp.name = 'massen_personen_ids[]'; inp.value = id;
    document.getElementById('form-masseneintrag').appendChild(inp);
    // Tag
    const tag = document.createElement('div');
    tag.style.cssText = 'display:inline-flex;align-items:center;gap:6px;padding:5px 10px;background:var(--blue-bg);border:1px solid var(--blue-bd);border-radius:20px;font-size:12.5px;color:var(--blue)';
    tag.innerHTML = `${name} <button type="button" onclick="massenRemovePerson(${id})" style="background:none;border:none;color:var(--blue);cursor:pointer;font-size:14px;line-height:1;padding:0">×</button>`;
    list.appendChild(tag);
  });

  hint.style.display = count === 0 ? 'block' : 'none';
  const btn = document.getElementById('massen-submit-btn');
  btn.disabled = count === 0;
  document.getElementById('massen-count').textContent = count;
}

function filterMassenGesetze(q) {
  q = q.toLowerCase().trim();
  document.querySelectorAll('#massen-gesetz-list .gesetz-select-item').forEach(el => {
    el.style.display = (!q || el.dataset.search.includes(q)) ? '' : 'none';
  });
}

function updateMassenSummary() {
  let stvo = 0, geld = 0, haft = 0;
  document.querySelectorAll('#massen-gesetz-list input[type=checkbox]:checked').forEach(cb => {
    stvo += parseInt(cb.dataset.stvo) || 0;
    geld += parseInt(cb.dataset.geld) || 0;
    haft += parseInt(cb.dataset.haft) || 0;
  });
  const any = document.querySelectorAll('#massen-gesetz-list input[type=checkbox]:checked').length > 0;
  document.getElementById('massen-summary').style.display = any ? 'block' : 'none';
  document.getElementById('massen-sum-stvo').textContent = stvo;
  document.getElementById('massen-sum-geld').textContent = geld.toLocaleString('de-DE') + ' €';
  document.getElementById('massen-sum-haft').textContent = haft;
}

document.addEventListener('click', e => {
  const dd = document.getElementById('massen-dropdown');
  if (dd && !dd.contains(e.target) && e.target.id !== 'massen-search-input') dd.style.display = 'none';
});
</script>

<?php
$content = ob_get_clean();
renderLayout('Aktensystem', $content, 'akten');

// ── Form helper ─────────────────────────────────────────────────────
function personFormFields(?array $p = null): string {
    $v = fn($k) => htmlspecialchars($p[$k] ?? '');
    $sel = fn($k,$opt) => $p[$k]??''===$opt ? 'selected' : '';
    $s = $p['sicherheitsstufe'] ?? 0;
    return '
    <div class="form-grid">
      <div class="form-group full">
        <label class="form-label">Sicherheitsstufe</label>
        <div style="display:flex;gap:8px">
          '.implode('', array_map(fn($i) => '<label style="display:flex;align-items:center;gap:5px;cursor:pointer;padding:7px 14px;border-radius:8px;border:1px solid '.($s==$i?'var(--blue)':'var(--border)').';background:'.($s==$i?'var(--blue-bg)':'transparent').'"><input type="radio" name="sicherheitsstufe" value="'.$i.'" '.($s==$i?'checked':'').' style="accent-color:var(--blue)"><span style="font-size:13px;color:'.($s==$i?'var(--blue)':'var(--text2)').'">'.$i.'</span></label>', range(0,5))).'
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Vorname *</label>
        <input type="text" name="vorname" class="form-control" required value="'.$v('vorname').'">
      </div>
      <div class="form-group">
        <label class="form-label">Nachname *</label>
        <input type="text" name="nachname" class="form-control" required value="'.$v('nachname').'">
      </div>
      <div class="form-group">
        <label class="form-label">Geschlecht *</label>
        <select name="geschlecht" class="form-control" required>
          <option value="Männlich" '.($p&&$p['geschlecht']==='Männlich'?'selected':'').'>Männlich</option>
          <option value="Weiblich" '.($p&&$p['geschlecht']==='Weiblich'?'selected':'').'>Weiblich</option>
          <option value="Divers" '.($p&&$p['geschlecht']==='Divers'?'selected':'').'>Divers</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Geburtsdatum *</label>
        <input type="date" name="geburtsdatum" class="form-control" required value="'.$v('geburtsdatum').'">
      </div>
      <div class="form-group">
        <label class="form-label">Größe (cm)</label>
        <input type="number" name="groesse" class="form-control" min="50" max="250" value="'.$v('groesse').'">
      </div>
      <div class="form-group">
        <label class="form-label">Augenfarbe</label>
        <input type="text" name="augenfarbe" class="form-control" value="'.$v('augenfarbe').'" placeholder="z.B. Blau">
      </div>
      <div class="form-group">
        <label class="form-label">Haarfarbe</label>
        <input type="text" name="haarfarbe" class="form-control" value="'.$v('haarfarbe').'" placeholder="z.B. Braun">
      </div>
      <div class="form-group">
        <label class="form-label">Telefonnummer</label>
        <input type="text" name="telefon" class="form-control" value="'.$v('telefon').'">
      </div>
      <div class="form-group full">
        <label class="form-label">Notizen</label>
        <textarea name="notizen" class="form-control" rows="3">'.$v('notizen').'</textarea>
      </div>
    </div>';
}
