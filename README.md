# Police Management System — PHP/HTML

## Voraussetzungen
- PHP 8.0 oder neuer
- Apache oder Nginx mit PHP-FPM
- MySQL / MariaDB (optional — auch ohne Datenbank nutzbar)
- mod_rewrite aktiviert (Apache)

## Installation

### 1. Dateien hochladen
Lade den gesamten Ordner `polizei-system/` auf deinen Webserver.
Empfohlen: in das Webroot-Verzeichnis, z.B. `/var/www/html/polizei/`

### 2. Berechtigungen setzen
```bash
chmod 755 polizei-system/
chmod -R 644 polizei-system/**
chmod 777 polizei-system/   # damit config.ini angelegt werden kann
```

### 3. Im Browser öffnen
Rufe `http://deinserver.de/polizei/` auf.
Du wirst automatisch zum Setup-Wizard weitergeleitet.

---

## Setup-Wizard

### Schritt 1 — Systemname
Vergib einen Namen für dein System (z.B. "Revier Nord — Verwaltung").

### Schritt 2 — Datenbank
**Option A: Manuell (ohne Datenbank)**
- Ideal für Tests oder kleinere Installationen.
- Alle Daten werden als PHP-Arrays lokal gespeichert.
- Kein Datenpersistenz zwischen Sitzungen im Demo-Modus.
- Du kannst den SQL-Befehl exportieren und manuell ausführen.

**Option B: Datenbankverbindung**
- Gib Host, Port, Datenbankname, Benutzer und Passwort ein.
- Das System legt automatisch alle Tabellen an.
- Vollständige CRUD-Funktionen für alle Module.

### Schritt 3 — Module
Aktiviere oder deaktiviere:
- Aktensystem
- Gesetzesverwaltung
- Benutzerverwaltung
- Aktionsprotokoll

---

## Demo-Login (ohne Datenbank)

| Dienstnummer | Passwort    | Rolle              |
|-------------|-------------|---------------------|
| B-001       | admin       | Administrator       |
| B-002       | meier123    | Leitender Beamter   |
| B-003       | hoffmann123 | Beamter             |

---

## Dateistruktur

```
polizei-system/
├── index.php              ← Hauptrouter
├── .htaccess              ← Apache-Konfiguration
├── config.ini             ← Systemkonfiguration (auto-generiert)
├── .setup_done            ← Markierung für abgeschlossenes Setup
├── system.log             ← Aktionsprotokoll
├── includes/
│   ├── config.php         ← Konfiguration & DB-Verbindung
│   ├── auth.php           ← Authentifizierung & Rechte
│   └── layout.php         ← Sidebar & Layout-Template
├── pages/
│   ├── setup.php          ← Setup-Wizard
│   ├── login.php          ← Anmeldeseite
│   ├── dashboard.php      ← Übersicht
│   ├── akten.php          ← Aktensystem
│   ├── gesetze.php        ← Gesetzesverwaltung
│   ├── benutzer.php       ← Benutzerverwaltung
│   ├── rollen.php         ← Rollen & Rechte
│   └── einstellungen.php  ← Systemeinstellungen
└── assets/
    ├── css/main.css       ← Stylesheet
    └── js/app.js          ← JavaScript
```

---

## Berechtigungssystem

| Permission       | Beschreibung                     |
|-----------------|----------------------------------|
| akten.read      | Akten lesen                      |
| akten.write     | Akten erstellen/bearbeiten       |
| akten.delete    | Akten löschen                    |
| gesetze.read    | Gesetze lesen                    |
| gesetze.write   | Gesetze bearbeiten               |
| gesetze.delete  | Gesetze löschen                  |
| user.read       | Benutzer anzeigen                |
| user.write      | Benutzer erstellen/bearbeiten    |
| user.delete     | Benutzer löschen                 |
| rollen.manage   | Rollen verwalten                 |
| einstellungen   | Systemeinstellungen              |
| all             | Vollzugriff (Administrator)      |

---

## Nginx-Konfiguration (alternativ zu Apache)

```nginx
server {
    listen 80;
    server_name deinserver.de;
    root /var/www/html/polizei;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?page=$uri&$args;
    }
    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.1-fpm.sock;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }
    location ~ \.(ini|log|setup_done)$ { deny all; }
}
```
