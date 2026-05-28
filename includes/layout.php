<?php
// SVG Icons
function icon(string $name, int $size = 16): string {
    $icons = [
        'home'     => '<path stroke-linecap="round" stroke-linejoin="round" d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline stroke-linecap="round" stroke-linejoin="round" points="9 22 9 12 15 12 15 22"/>',
        'folder'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
        'scale'    => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3v18M3 6l4 8c0 2.21-1.79 4-4 4s-4-1.79-4-4l4-8M17 6l4 8c0 2.21-1.79 4-4 4s-4-1.79-4-4l4-8M3 6h18"/>',
        'users'    => '<path stroke-linecap="round" stroke-linejoin="round" d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle stroke-linecap="round" stroke-linejoin="round" cx="9" cy="7" r="4"/><path stroke-linecap="round" stroke-linejoin="round" d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'key'      => '<path stroke-linecap="round" stroke-linejoin="round" d="m21 2-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"/>',
        'settings' => '<circle stroke-linecap="round" stroke-linejoin="round" cx="12" cy="12" r="3"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'logout'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'plus'     => '<line stroke-linecap="round" stroke-linejoin="round" x1="12" y1="5" x2="12" y2="19"/><line stroke-linecap="round" stroke-linejoin="round" x1="5" y1="12" x2="19" y2="12"/>',
        'edit'     => '<path stroke-linecap="round" stroke-linejoin="round" d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path stroke-linecap="round" stroke-linejoin="round" d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>',
        'trash'    => '<polyline stroke-linecap="round" stroke-linejoin="round" points="3 6 5 6 21 6"/><path stroke-linecap="round" stroke-linejoin="round" d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6m5 0V4a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v2"/>',
        'search'   => '<circle stroke-linecap="round" stroke-linejoin="round" cx="11" cy="11" r="8"/><line stroke-linecap="round" stroke-linejoin="round" x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'eye'      => '<path stroke-linecap="round" stroke-linejoin="round" d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle stroke-linecap="round" stroke-linejoin="round" cx="12" cy="12" r="3"/>',
        'file'     => '<path stroke-linecap="round" stroke-linejoin="round" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline stroke-linecap="round" stroke-linejoin="round" points="14 2 14 8 20 8"/>',
        'shield'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'gun'      => '<path stroke-linecap="round" stroke-linejoin="round" d="M2 12h6l2-4h8l1 4h1a2 2 0 0 1 0 4h-2l-1 2H9l-1-2H2v-4z"/>',
        'id'       => '<rect stroke-linecap="round" stroke-linejoin="round" x="2" y="4" width="20" height="16" rx="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 12a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM11 12h6M11 16h6M7 16h.01"/>',
        'alert'    => '<path stroke-linecap="round" stroke-linejoin="round" d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line stroke-linecap="round" stroke-linejoin="round" x1="12" y1="9" x2="12" y2="13"/><line stroke-linecap="round" stroke-linejoin="round" x1="12" y1="17" x2="12.01" y2="17"/>',
        'check'    => '<polyline stroke-linecap="round" stroke-linejoin="round" points="20 6 9 17 4 12"/>',
        'x'        => '<line stroke-linecap="round" stroke-linejoin="round" x1="18" y1="6" x2="6" y2="18"/><line stroke-linecap="round" stroke-linejoin="round" x1="6" y1="6" x2="18" y2="18"/>',
        'chevron-right' => '<polyline stroke-linecap="round" stroke-linejoin="round" points="9 18 15 12 9 6"/>',
        'list'     => '<line stroke-linecap="round" stroke-linejoin="round" x1="8" y1="6" x2="21" y2="6"/><line stroke-linecap="round" stroke-linejoin="round" x1="8" y1="12" x2="21" y2="12"/><line stroke-linecap="round" stroke-linejoin="round" x1="8" y1="18" x2="21" y2="18"/><line stroke-linecap="round" stroke-linejoin="round" x1="3" y1="6" x2="3.01" y2="6"/><line stroke-linecap="round" stroke-linejoin="round" x1="3" y1="12" x2="3.01" y2="12"/><line stroke-linecap="round" stroke-linejoin="round" x1="3" y1="18" x2="3.01" y2="18"/>',
        'car'      => '<rect stroke-linecap="round" stroke-linejoin="round" x="1" y="3" width="15" height="13" rx="1"/><path stroke-linecap="round" stroke-linejoin="round" d="M16 8h4l3 3v5h-7V8zM5.5 18a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zM17.5 18a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z"/>',
        'person'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle stroke-linecap="round" stroke-linejoin="round" cx="12" cy="7" r="4"/>',
        'copy'     => '<rect stroke-linecap="round" stroke-linejoin="round" x="9" y="9" width="13" height="13" rx="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'db'       => '<ellipse stroke-linecap="round" stroke-linejoin="round" cx="12" cy="5" rx="9" ry="3"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
        'module'   => '<rect stroke-linecap="round" stroke-linejoin="round" x="3" y="3" width="7" height="7"/><rect stroke-linecap="round" stroke-linejoin="round" x="14" y="3" width="7" height="7"/><rect stroke-linecap="round" stroke-linejoin="round" x="14" y="14" width="7" height="7"/><rect stroke-linecap="round" stroke-linejoin="round" x="3" y="14" width="7" height="7"/>',
        'log'      => '<path stroke-linecap="round" stroke-linejoin="round" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><line stroke-linecap="round" stroke-linejoin="round" x1="16" y1="13" x2="8" y2="13"/><line stroke-linecap="round" stroke-linejoin="round" x1="16" y1="17" x2="8" y2="17"/><polyline stroke-linecap="round" stroke-linejoin="round" points="10 9 9 9 8 9"/>',
    ];
    $paths = $icons[$name] ?? '<circle cx="12" cy="12" r="10"/>';
    return '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" xmlns="http://www.w3.org/2000/svg">'.$paths.'</svg>';
}

function renderLayout(string $pageTitle, string $content, string $activePage = ''): void {
    $cfg = loadConfig();
    $systemName = htmlspecialchars($cfg['system']['name'] ?? 'Polizei System');
    $user = getCurrentUser();
    $userName    = htmlspecialchars($user['name'] ?? '');
    $userBadge   = htmlspecialchars($user['badge'] ?? '');
    $roleName    = htmlspecialchars($user['rolle_name'] ?? '');
    $roleColor   = htmlspecialchars($user['rolle_farbe'] ?? '#4f8ef7');
    $userInitials = this_initials($user['name'] ?? 'AD');
    $logoutIcon  = icon('logout', 16);

    $navItems = [
        ['id'=>'dashboard',    'label'=>'Dashboard',          'icon'=>'home',     'perm'=>null],
        ['id'=>'akten',        'label'=>'Aktensystem',        'icon'=>'folder',   'perm'=>'akten.read',   'module'=>'akten'],
        ['id'=>'fahndung',     'label'=>'Fahndung',           'icon'=>'alert',    'perm'=>'fahndung.read'],
        ['id'=>'gesetze',      'label'=>'Gesetze',            'icon'=>'scale',    'perm'=>'gesetze.read', 'module'=>'gesetze'],
        ['id'=>'benutzer',     'label'=>'Benutzerverwaltung', 'icon'=>'users',    'perm'=>'user.read',    'module'=>'benutzer'],
        ['id'=>'rollen',       'label'=>'Rollen & Rechte',    'icon'=>'key',      'perm'=>'rollen.manage'],
        ['id'=>'lizenzen',     'label'=>'Lizenztypen',        'icon'=>'id',       'perm'=>'lizenzen.manage'],
        ['id'=>'log',          'label'=>'Aktionsprotokoll',   'icon'=>'log',       'perm'=>null],
        ['id'=>'update',       'label'=>'System-Updates',     'icon'=>'copy',     'perm'=>'einstellungen'],
        ['id'=>'einstellungen','label'=>'Einstellungen',      'icon'=>'settings', 'perm'=>'einstellungen'],
    ];

    $navHtml = '';
    foreach ($navItems as $item) {
        if (!empty($item['perm']) && !hasPermission($item['perm'])) continue;
        if (!empty($item['module'])) {
            if (($cfg['system']['modul_'.$item['module']] ?? 'true') !== 'true') continue;
        }
        $isActive = $activePage === $item['id'] ? 'active' : '';
        $ico = icon($item['icon'], 17);
        $navHtml .= "<a href=\"index.php?page={$item['id']}\" class=\"nav-item $isActive\"><i aria-hidden=\"true\">$ico</i><span>{$item['label']}</span></a>";
    }

    echo <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$pageTitle} — {$systemName}</title>
<link rel="stylesheet" href="/assets/css/main.css">
<link rel="icon" type="image/png" href="/assets/favicon.png">
<link rel="icon" type="image/svg+xml" href="assets/favicon.svg">
</head>
<body>
<div class="layout">
  <aside class="sidebar">
    <div class="sidebar-brand">
      <span class="brand-label">Polizei System</span>
      <span class="brand-name">{$systemName}</span>
    </div>
    <nav class="sidebar-nav">{$navHtml}</nav>
    <div class="sidebar-user">
      <div class="user-avatar" style="border-color:{$roleColor};color:{$roleColor}">{$userInitials}</div>
      <div class="user-info">
        <span class="user-name">{$userName}</span>
        <span class="user-badge">{$userBadge}</span>
        <span class="user-role" style="color:{$roleColor}">{$roleName}</span>
      </div>
      <a href="index.php?action=logout" class="logout-btn" title="Abmelden">{$logoutIcon}</a>
    </div>
  </aside>
  <main class="main-content">{$content}<div style="margin-top:48px;padding-top:16px;border-top:1px solid var(--border);text-align:center;font-size:12px;color:var(--text3)">Made with ♥ by Maxi</div></main>
</div>
<script src="/assets/js/app.js"></script>
</body>
</html>
HTML;
}

function this_initials(string $name): string {
    $parts = explode(' ', trim($name));
    $i = '';
    foreach (array_slice($parts, 0, 2) as $p) $i .= strtoupper($p[0] ?? '');
    return htmlspecialchars($i ?: 'XX');
}

function flash(string $msg, string $type = 'success'): string {
    return "<div class=\"alert alert-{$type}\">" . htmlspecialchars($msg) . "</div>";
}
