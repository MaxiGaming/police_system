<?php
define('APP_VERSION', '1.0.0');
define('CONFIG_FILE', __DIR__ . '/../config.ini');
define('SETUP_DONE_FILE', __DIR__ . '/../.setup_done');

function loadConfig(): array {
    if (!file_exists(CONFIG_FILE)) return [];
    return parse_ini_file(CONFIG_FILE, true) ?: [];
}

function saveConfig(array $data): void {
    $ini = '';
    foreach ($data as $section => $values) {
        if (is_array($values)) {
            $ini .= "[$section]\n";
            foreach ($values as $k => $v) $ini .= "$k = \"$v\"\n";
            $ini .= "\n";
        }
    }
    file_put_contents(CONFIG_FILE, $ini);
}

function isSetupDone(): bool { return file_exists(SETUP_DONE_FILE); }
function markSetupDone(): void { file_put_contents(SETUP_DONE_FILE, date('Y-m-d H:i:s')); }
function resetSetup(): void { if (file_exists(SETUP_DONE_FILE)) unlink(SETUP_DONE_FILE); }

function getDB(): ?PDO {
    $cfg = loadConfig();
    if (empty($cfg['database'])) return null;
    $db = $cfg['database'];
    try {
        return new PDO(
            "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4",
            $db['user'], $db['pass'],
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]
        );
    } catch (PDOException $e) { return null; }
}

function dbInstall(array $db): array {
    try {
        $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};charset=utf8mb4", $db['user'], $db['pass'],
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $n = preg_replace('/[^a-zA-Z0-9_]/', '_', $db['name']);
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `$n` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `$n`");
        foreach (explode(';', getInstallSQL()) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt) $pdo->exec($stmt);
        }
        return ['success'=>true];
    } catch (PDOException $e) { return ['success'=>false,'error'=>$e->getMessage()]; }
}

function getInstallSQL(): string {
    return "
CREATE TABLE IF NOT EXISTS `rollen` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `permissions` TEXT NOT NULL,
  `farbe` VARCHAR(10) DEFAULT '#4f8ef7',
  `beschreibung` TEXT,
  `max_sicherheitsstufe` TINYINT DEFAULT 5,
  `erstellt` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `benutzer` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(200) NOT NULL,
  `badge` VARCHAR(50) NOT NULL UNIQUE,
  `passwort` VARCHAR(255) NOT NULL,
  `rollen_id` INT DEFAULT NULL,
  `status` ENUM('aktiv','inaktiv','gesperrt') DEFAULT 'aktiv',
  `erstellt` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`rollen_id`) REFERENCES `rollen`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `personen` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `sicherheitsstufe` TINYINT DEFAULT 0,
  `vorname` VARCHAR(100) NOT NULL,
  `nachname` VARCHAR(100) NOT NULL,
  `geschlecht` ENUM('Männlich','Weiblich','Divers') NOT NULL,
  `geburtsdatum` DATE NOT NULL,
  `groesse` SMALLINT,
  `augenfarbe` VARCHAR(50),
  `haarfarbe` VARCHAR(50),
  `telefon` VARCHAR(50),
  `notizen` TEXT,
  `erstellt_von` VARCHAR(200),
  `erstellt` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `geaendert` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `lizenzen_typen` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(200) NOT NULL,
  `beschreibung` TEXT,
  `max_sicherheitsstufe` TINYINT DEFAULT 5,
  `erstellt` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `personen_lizenzen` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `personen_id` INT NOT NULL,
  `lizenz_id` INT NOT NULL,
  `ausgestellt` DATE,
  `ablauf` DATE,
  `notiz` VARCHAR(500),
  FOREIGN KEY (`personen_id`) REFERENCES `personen`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`lizenz_id`) REFERENCES `lizenzen_typen`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `waffen` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `personen_id` INT NOT NULL,
  `typ` VARCHAR(200) NOT NULL,
  `seriennummer` VARCHAR(200),
  `kaliber` VARCHAR(100),
  `notiz` VARCHAR(500),
  `registriert` DATE,
  FOREIGN KEY (`personen_id`) REFERENCES `personen`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `gesetze` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `paragraph` VARCHAR(50) NOT NULL,
  `titel` VARCHAR(300) NOT NULL,
  `kategorie` VARCHAR(100) DEFAULT 'Strafrecht',
  `inhalt` TEXT NOT NULL,
  `strafrahmen` VARCHAR(200),
  `stvo_punkte` TINYINT DEFAULT 0,
  `geldstrafe_min` INT DEFAULT 0,
  `geldstrafe_max` INT DEFAULT 0,
  `haft_min` INT DEFAULT 0,
  `haft_max` INT DEFAULT 0,
  `aktiv` TINYINT(1) DEFAULT 1,
  `erstellt` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `geaendert` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `akteneintraege` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `personen_id` INT NOT NULL,
  `titel` VARCHAR(300) NOT NULL,
  `beschreibung` TEXT,
  `beamter` VARCHAR(200),
  `gesetze_ids` TEXT,
  `stvo_punkte` INT DEFAULT 0,
  `geldstrafe` INT DEFAULT 0,
  `haft_einheiten` INT DEFAULT 0,
  `erstellt` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`personen_id`) REFERENCES `personen`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `fahndungen` (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `system_log` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `benutzer` VARCHAR(200),
  `aktion` VARCHAR(500),
  `modul` VARCHAR(100),
  `zeitpunkt` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO `rollen` (`name`,`permissions`,`farbe`,`beschreibung`,`max_sicherheitsstufe`) VALUES
  ('Administrator','all','#f05252','Vollzugriff auf alle Bereiche',5),
  ('Leitender Beamter','akten.read,akten.write,akten.delete,gesetze.read,gesetze.write,user.read,lizenzen.manage,fahndung.read,fahndung.write,fahndung.delete','#4f8ef7','Zugriff auf Akten und Gesetze',4),
  ('Beamter','akten.read,akten.write,gesetze.read,fahndung.read,fahndung.write','#22c97a','Standardbeamter',3),
  ('Ausbilder','akten.read,gesetze.read,fahndung.read','#f59e0b','Nur Lesezugriff',2);

INSERT IGNORE INTO `gesetze` (`paragraph`,`titel`,`kategorie`,`inhalt`,`stvo_punkte`,`geldstrafe_min`,`geldstrafe_max`,`haft_min`,`haft_max`) VALUES
  ('§ 242','Diebstahl','Strafrecht','Wer eine fremde bewegliche Sache wegnimmt, um sie sich rechtswidrig zuzueignen.',0,500,5000,0,60),
  ('§ 223','Körperverletzung','Strafrecht','Wer eine andere Person körperlich misshandelt oder an der Gesundheit schädigt.',0,1000,10000,0,120),
  ('§ 21 StVG','Fahren ohne Fahrerlaubnis','Verkehrsrecht','Wer ein Kraftfahrzeug führt, obwohl er die erforderliche Fahrerlaubnis nicht besitzt.',3,500,1500,0,0),
  ('§ 315c StGB','Gefährdung des Straßenverkehrs','Verkehrsrecht','Wer im Straßenverkehr ein Fahrzeug führt und dabei die Sicherheit des Verkehrs gefährdet.',2,300,3000,0,30);

INSERT IGNORE INTO `lizenzen_typen` (`name`,`beschreibung`) VALUES
  ('Führerschein Klasse B','PKW-Führerschein'),
  ('Waffenschein','Erlaubnis zum Führen einer Schusswaffe'),
  ('Jagdschein','Jagderlaubnis');
";
}
