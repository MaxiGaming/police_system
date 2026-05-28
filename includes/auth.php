<?php
require_once __DIR__ . '/config.php';

function sessionStart(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_name('POLIZEI_SYS');
        session_start();
    }
}

// ── Flash Messages ────────────────────────────────────────────────
function setFlash(string $msg, string $type = 'success'): void {
    sessionStart();
    $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
}

function getFlash(): ?array {
    sessionStart();
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function isLoggedIn(): bool {
    sessionStart();
    return !empty($_SESSION['user_id']);
}

function getCurrentUser(): ?array {
    if (!isLoggedIn()) return null;
    return $_SESSION['user'] ?? null;
}

function login(string $badge, string $password): bool {
    $cfg = loadConfig();
    $dbMode = $cfg['system']['db_mode'] ?? 'local';

    if ($dbMode === 'db') {
        $pdo = getDB();
        if (!$pdo) return false;
        $stmt = $pdo->prepare("SELECT b.*, r.name as rolle_name, r.permissions, r.farbe as rolle_farbe
                               FROM benutzer b LEFT JOIN rollen r ON b.rollen_id = r.id
                               WHERE b.badge = ? AND b.status = 'aktiv'");
        $stmt->execute([$badge]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['passwort'])) return false;
    } else {
        // Lokaler Modus: zuerst konfigurierten Admin prüfen, dann Demo-User
        $adminCfg = $cfg["admin"] ?? [];
        if (!empty($adminCfg) && ($adminCfg["badge"] ?? "") === $badge && ($adminCfg["pass"] ?? "") === $password) {
            $user = [
                "id"         => 1,
                "name"       => $adminCfg["name"],
                "badge"      => $adminCfg["badge"],
                    "rollen_id"  => 1,
                "rolle_name" => "Administrator",
                "permissions"=> "all",
                "rolle_farbe"=> "#E24B4A",
                "status"     => "aktiv",
            ];
        } else {
            $localUsers = getLocalUsers();
            $user = null;
            foreach ($localUsers as $u) {
                if ($u["badge"] === $badge) { $user = $u; break; }
            }
            if (!$user || $password !== ($user["plain_pass"] ?? "admin")) return false;
        }
    }

    sessionStart();
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user'] = $user;
    logAction('Login', 'Auth', 'Erfolgreicher Login', null, null, (string)$user['id'], $user['name']);
    return true;
}

function logout(): void {
    sessionStart();
    session_destroy();
}

function hasPermission(string $perm): bool {
    $user = getCurrentUser();
    if (!$user) return false;
    $perms = $user['permissions'] ?? '';
    if ($perms === 'all' || strpos($perms, 'all') !== false) return true;
    return in_array($perm, explode(',', $perms));
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        header('Location: /index.php?page=login');
        exit;
    }
}

function requirePermission(string $perm): void {
    requireLogin();
    if (!hasPermission($perm)) {
        http_response_code(403);
        die('<div style="color:red;padding:2rem">Zugriff verweigert: Fehlende Berechtigung <code>' . htmlspecialchars($perm) . '</code></div>');
    }
}

function logAction(
    string $aktion,
    string $modul,
    ?string $details = null,
    ?string $altWert = null,
    ?string $neuWert = null,
    ?string $zielId = null,
    ?string $zielName = null
): void {
    $cfg = loadConfig();
    $user = getCurrentUser();
    $userId    = $user['id'] ?? null;
    $userName  = $user['name'] ?? 'System';
    $userBadge = $user['badge'] ?? null;
    if (($cfg['system']['db_mode'] ?? 'local') === 'db') {
        $pdo = getDB();
        if ($pdo) {
            try {
                $pdo->prepare("INSERT INTO system_log
                    (benutzer_id, benutzer_name, benutzer_badge, aktion, modul, details, alt_wert, neu_wert, ziel_id, ziel_name)
                    VALUES (?,?,?,?,?,?,?,?,?,?)")
                    ->execute([$userId, $userName, $userBadge, $aktion, $modul, $details, $altWert, $neuWert, $zielId, $zielName]);
            } catch (Exception $e) {}
        }
    }
    $logFile = __DIR__ . '/../system.log';
    $line = date('Y-m-d H:i:s') . " [$modul] [$userName] $aktion" . ($details ? " | $details" : '') . "\n";
    file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}

// Lokale Demo-Daten (wenn keine DB)
function getLocalUsers(): array {
    return [
        ['id'=>1,'name'=>'Admin','badge'=>'B-001','email'=>'admin@polizei.de','rollen_id'=>1,'rolle_name'=>'Administrator','permissions'=>'all','rolle_farbe'=>'#E24B4A','status'=>'aktiv','plain_pass'=>'admin'],
        ['id'=>2,'name'=>'Klaus Meier','badge'=>'B-002','email'=>'k.meier@polizei.de','rollen_id'=>2,'rolle_name'=>'Leitender Beamter','permissions'=>'akten.read,akten.write,akten.delete,gesetze.read,gesetze.write,user.read','rolle_farbe'=>'#378ADD','status'=>'aktiv','plain_pass'=>'meier123'],
        ['id'=>3,'name'=>'Sandra Hoffmann','badge'=>'B-003','email'=>'s.hoffmann@polizei.de','rollen_id'=>3,'rolle_name'=>'Beamter','permissions'=>'akten.read,akten.write,gesetze.read','rolle_farbe'=>'#1D9E75','status'=>'aktiv','plain_pass'=>'hoffmann123'],
    ];
}

function getLocalRoles(): array {
    return [
        ['id'=>1,'name'=>'Administrator','permissions'=>'all','farbe'=>'#E24B4A','beschreibung'=>'Vollzugriff'],
        ['id'=>2,'name'=>'Leitender Beamter','permissions'=>'akten.read,akten.write,akten.delete,gesetze.read,gesetze.write,user.read','farbe'=>'#378ADD','beschreibung'=>'Akten und Gesetze'],
        ['id'=>3,'name'=>'Beamter','permissions'=>'akten.read,akten.write,gesetze.read','farbe'=>'#1D9E75','beschreibung'=>'Standardbeamter'],
        ['id'=>4,'name'=>'Ausbilder','permissions'=>'akten.read,gesetze.read','farbe'=>'#BA7517','beschreibung'=>'Nur Lesezugriff'],
    ];
}

function getLocalAkten(): array {
    return [
        ['id'=>'AK-2024-001','typ'=>'Person','name'=>'Max Mustermann','geburtsdatum'=>'1985-03-12','status'=>'Offen','prioritaet'=>'Mittel','sachbearbeiter'=>'Admin','erstellt'=>'2024-11-01','beschreibung'=>'Verdächtige Person im Zusammenhang mit Einbruchsserie.','tags'=>'Einbruch,Wiederholungstäter'],
        ['id'=>'AK-2024-002','typ'=>'Vorfall','name'=>'Einbruch Hauptstraße 14','geburtsdatum'=>'','status'=>'Geschlossen','prioritaet'=>'Hoch','sachbearbeiter'=>'Klaus Meier','erstellt'=>'2024-11-03','beschreibung'=>'Einbruch in Wohngebäude. Sachschaden ca. 3.500 EUR.','tags'=>'Einbruch,Eigentum'],
        ['id'=>'AK-2024-003','typ'=>'Dokument','name'=>'Zeugenaussage Zeuge A','geburtsdatum'=>'','status'=>'In Bearbeitung','prioritaet'=>'Niedrig','sachbearbeiter'=>'Sandra Hoffmann','erstellt'=>'2024-11-05','beschreibung'=>'Zeuge beobachtete verdächtige Person am 01.11.2024.','tags'=>'Zeuge'],
    ];
}

function getLocalGesetze(): array {
    return [
        ['id'=>1,'paragraph'=>'§ 242','titel'=>'Diebstahl','kategorie'=>'Strafrecht','inhalt'=>'Wer eine fremde bewegliche Sache einem anderen in der Absicht wegnimmt, die Sache sich oder einem Dritten rechtswidrig zuzueignen, wird mit Freiheitsstrafe bis zu fünf Jahren oder mit Geldstrafe bestraft.','strafrahmen'=>'Bis zu 5 Jahre / Geldstrafe','aktiv'=>1],
        ['id'=>2,'paragraph'=>'§ 223','titel'=>'Körperverletzung','kategorie'=>'Strafrecht','inhalt'=>'Wer eine andere Person körperlich misshandelt oder an der Gesundheit schädigt, wird mit Freiheitsstrafe bis zu fünf Jahren oder mit Geldstrafe bestraft.','strafrahmen'=>'Bis zu 5 Jahre / Geldstrafe','aktiv'=>1],
        ['id'=>3,'paragraph'=>'§ 263','titel'=>'Betrug','kategorie'=>'Strafrecht','inhalt'=>'Wer in der Absicht, sich oder einem Dritten einen rechtswidrigen Vermögensvorteil zu verschaffen, das Vermögen eines anderen dadurch beschädigt, dass er durch Vorspiegelung falscher Tatsachen einen Irrtum erregt oder unterhält.','strafrahmen'=>'Bis zu 5 Jahre / Geldstrafe','aktiv'=>1],
    ];
}
