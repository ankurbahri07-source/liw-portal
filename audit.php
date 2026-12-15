<?php
require __DIR__ . '/inc/boot.php';
$u = need_owner();
page_head('Activity log', $u, 'Last 200 events: sign-ins, access changes, password resets');
echo '<div class="card tbl"><table><thead><tr><th>When</th><th>Who</th><th>What</th><th>Detail</th></tr></thead><tbody>';
foreach (rows('SELECT a.*, u.name FROM portal_audit a LEFT JOIN portal_users u ON u.id=a.actor_id ORDER BY a.id DESC LIMIT 200') as $r)
    echo '<tr><td class="when">' . esc($r['created_at']) . '</td><td class="who2">' . esc($r['name'] ?? '—') . '</td><td class="act2"><span class="tag">' . esc($r['action']) . '</span></td><td class="det">' . esc($r['detail']) . '</td></tr>';
echo '</tbody></table></div>';
page_foot($u);
