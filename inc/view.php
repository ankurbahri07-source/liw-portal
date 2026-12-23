<?php
declare(strict_types=1);

/** Lucide line icons (16px, stroke 1.5), inlined so there is no extra request. */
function icon(string $name, int $size = 16): string
{
    static $p = [
        'grid' => '<rect width="7" height="7" x="3" y="3" rx="1"/><rect width="7" height="7" x="14" y="3" rx="1"/><rect width="7" height="7" x="14" y="14" rx="1"/><rect width="7" height="7" x="3" y="14" rx="1"/>',
        'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'activity' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
        'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'mail' => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'arrow' => '<path d="M7 7h10v10"/><path d="M7 17 17 7"/>',
        'plus' => '<path d="M5 12h14"/><path d="M12 5v14"/>',
        'chev' => '<path d="m6 9 6 6 6-6"/>',
        'alert' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        'xcircle' => '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/>',
        'check' => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/>',
        'sheet' => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M8 13h2"/><path d="M14 13h2"/><path d="M8 17h2"/><path d="M14 17h2"/>',
        'user' => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'copy' => '<rect width="14" height="14" x="8" y="8" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
        'eye' => '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'sync' => '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
        'info' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
    ];
    return '<svg class="ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}

function initials(string $name): string
{
    $w = preg_split('/\s+/', trim($name)) ?: [];
    $s = mb_substr($w[0] ?? '?', 0, 1) . (count($w) > 1 ? mb_substr(end($w), 0, 1) : '');
    return esc(mb_strtoupper($s));
}

function page_head(string $title, ?array $u = null, string $sub = ''): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    $company = esc(setting('company_name', 'Loan in Wallet'));
    $css = __DIR__ . '/../assets/portal.css';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#0F1219"><title>' . esc($title) . ' · ' . $company . '</title>'
        . '<link rel="icon" href="' . esc(url('favicon.ico')) . '" sizes="any">'
        . '<link rel="icon" type="image/svg+xml" href="' . esc(url('favicon.svg')) . '">'
        . '<link rel="icon" type="image/png" sizes="32x32" href="' . esc(url('favicon-32.png')) . '">'
        . '<link rel="apple-touch-icon" href="' . esc(url('apple-touch-icon.png')) . '">'
        . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600&family=Geist+Mono:wght@400;500&display=swap" rel="stylesheet">'
        . '<link rel="stylesheet" href="' . esc(url('assets/portal.css')) . '?v=' . (is_file($css) ? filemtime($css) : 4) . '"></head>';
    if (!$u) { echo '<body class="bare"><main class="auth">'; return; }

    $cur = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $owner = (int)$u['is_owner'];
    $items = [['index.php', 'Apps', 'grid']];
    if ($owner) { $items[] = ['crm-sync.php', 'CRM sync', 'sync']; $items[] = ['upload.php', 'Upload CRM file', 'upload']; $items[] = ['users.php', 'Users', 'users']; $items[] = ['audit.php', 'Activity log', 'activity']; }
    $logo = '<a class="brand" href="' . esc(url()) . '"><span class="mark"><img src="' . esc(url('assets/logo-icon.png')) . '" alt=""></span><span>' . $company . '</span></a>';
    $signout = '<form method="post" action="' . esc(url('logout.php')) . '" class="inl">' . csrf_field() . '<button class="iconbtn" title="Sign out" aria-label="Sign out">' . icon('logout') . '</button></form>';

    echo '<body><div class="shell"><aside class="side">' . $logo . '<nav class="nav" aria-label="Main">';
    foreach ($items as $i => [$f, $l, $ic]) {
        if ($owner && $i === 1) echo '<div class="navlbl">Admin</div>';
        echo '<a href="' . esc(url($f)) . '"' . ($cur === $f ? ' aria-current="page"' : '') . '>' . icon($ic) . '<span>' . esc($l) . '</span></a>';
    }
    echo '</nav><div class="me"><a class="who" href="' . esc(url('account.php')) . '"' . ($cur === 'account.php' ? ' aria-current="page"' : '') . '><span class="av">' . initials($u['name']) . '</span>'
        . '<span class="nm"><b>' . esc($u['name']) . '</b><i>' . ($owner ? 'Owner' : '@' . esc($u['username'])) . '</i></span></a>' . $signout . '</div></aside>';

    echo '<div class="col"><header class="mbar">' . $logo . '<div class="mright"><a class="iconbtn" href="' . esc(url('account.php')) . '" title="My account" aria-label="My account">' . icon('user') . '</a>' . $signout . '</div></header>';
    echo '<main class="page"><div class="phead"><div><h1>' . esc($title) . '</h1>' . ($sub !== '' ? '<p class="sub">' . $sub . '</p>' : '') . '</div><div class="pact" id="pact"></div></div>';
}
function page_foot(?array $u = null): void
{
    if ($u === null) { echo '</main></body></html>'; return; }
    $cur = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    echo '</main>';
    if ((int)$u['is_owner']) {
        echo '<nav class="tabs" aria-label="Main">';
        foreach ([['index.php', 'Apps', 'grid'], ['upload.php', 'Upload', 'upload'], ['users.php', 'Users', 'users'], ['audit.php', 'Log', 'activity']] as [$f, $l, $ic])
            echo '<a href="' . esc(url($f)) . '"' . ($cur === $f ? ' aria-current="page"' : '') . '>' . icon($ic, 20) . '<span>' . $l . '</span></a>';
        echo '</nav>';
    }
    echo '</div></div></body></html>';
}
