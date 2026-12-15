<?php
require __DIR__ . '/inc/boot.php';
$me = need_owner(); $msg = ''; $err = ''; $shown = null;

function norm_mobile(string $m): string { $d = preg_replace('/\D+/', '', $m); return strlen($d) >= 10 ? substr($d, -10) : ''; }
function temp_password(): string { $c = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $p = ''; for ($i = 0; $i < 10; $i++) $p .= $c[random_int(0, strlen($c) - 1)]; return $p; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $act = (string)($_POST['act'] ?? '');
    $uid = (int)($_POST['uid'] ?? 0);
    $t = $uid ? row('SELECT * FROM portal_users WHERE id=?', [$uid]) : null;
    if ($act === 'add') {
        $un = strtolower(trim((string)($_POST['username'] ?? ''))); $nm = trim((string)($_POST['name'] ?? '')); $mob = norm_mobile((string)($_POST['mobile'] ?? ''));
        if (!preg_match('/^[a-z0-9._-]{3,40}$/', $un)) $err = 'Username: 3-40 letters, numbers, dot, dash.';
        elseif ($nm === '') $err = 'Name is required.';
        elseif (val('SELECT COUNT(*) FROM portal_users WHERE username=?', [$un])) $err = 'That username already exists.';
        elseif ($mob !== '' && val('SELECT COUNT(*) FROM portal_users WHERE mobile=?', [$mob])) $err = 'That mobile is already used by another person.';
        else {
            $pw = temp_password();
            $id = insert('portal_users', ['username' => $un, 'name' => $nm, 'mobile' => $mob ?: null, 'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
                'is_owner' => 0, 'active' => 1, 'must_change' => 1, 'sv' => 0, 'created_at' => now_str()]);
            audit((int)$me['id'], 'user_added', "$un ($nm)");
            $shown = ['name' => $nm, 'username' => $un, 'pw' => $pw]; $msg = 'User added. Now tick the apps they can open below.';
        }
    } elseif ($t && $act === 'save') {
        $nm = trim((string)($_POST['name'] ?? '')); $mob = norm_mobile((string)($_POST['mobile'] ?? ''));
        if ($nm === '') $err = 'Name is required.';
        elseif ($mob !== '' && val('SELECT COUNT(*) FROM portal_users WHERE mobile=? AND id<>?', [$mob, $t['id']])) $err = 'That mobile is used by another person.';
        else {
            $active = (int)$t['is_owner'] ? 1 : (empty($_POST['active']) ? 0 : 1);
            q('UPDATE portal_users SET name=?, mobile=?, active=? WHERE id=?', [$nm, $mob ?: null, $active, $t['id']]);
            $log = [];
            if (!(int)$t['is_owner']) {
                foreach (apps() as $k => $app) {
                    $on = !empty($_POST["app_$k"]); $role = (string)($_POST["role_$k"] ?? '');
                    $perms = array_values(array_intersect(array_keys($app['perms']), (array)($_POST["perm_$k"] ?? [])));
                    $had = row('SELECT * FROM portal_access WHERE user_id=? AND app=?', [$t['id'], $k]);
                    if ($on && isset($app['roles'][$role])) {
                        $ps = $role === 'admin' ? implode(',', $perms) : '';
                        if ($had) q('UPDATE portal_access SET role=?, perms=? WHERE id=?', [$role, $ps, $had['id']]);
                        else insert('portal_access', ['user_id' => $t['id'], 'app' => $k, 'role' => $role, 'perms' => $ps]);
                        if (!$had || $had['role'] !== $role || $had['perms'] !== $ps) $log[] = "$k=$role" . ($ps ? "[$ps]" : '');
                    } elseif ($had) { q('DELETE FROM portal_access WHERE id=?', [$had['id']]); $log[] = "$k removed"; }
                }
                // access changed or switched off: end their portal sessions so it takes effect now
                q('UPDATE portal_users SET sv=sv+1 WHERE id=?', [$t['id']]);
            }
            audit((int)$me['id'], 'user_saved', $t['username'] . ($log ? ': ' . implode(', ', $log) : '') . ($active ? '' : ' (disabled)'));
            $msg = 'Saved ' . $nm . '.';
        }
    } elseif ($t && $act === 'reset') {
        $pw = temp_password();
        q('UPDATE portal_users SET password_hash=?, must_change=1, sv=sv+1 WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), $t['id']]);
        audit((int)$me['id'], 'password_reset', $t['username']);
        $shown = ['name' => $t['name'], 'username' => $t['username'], 'pw' => $pw];
    } elseif ($t && $act === 'signout') {
        q('UPDATE portal_users SET sv=sv+1 WHERE id=?', [$t['id']]);
        audit((int)$me['id'], 'force_signout', $t['username']); $msg = $t['name'] . ' is signed out of the portal.';
    }
}

$people = rows('SELECT * FROM portal_users ORDER BY is_owner DESC, active DESC, name');
page_head('Users and access', $me, 'You decide who can open which app, and what an admin may do. Changes take effect the next time that person opens an app');
if ($msg) echo '<div class="msg ok">' . icon('check') . '<span>' . esc($msg) . '</span></div>';
if ($err) echo '<div class="msg err" role="alert">' . icon('alert') . '<span>' . esc($err) . '</span></div>';
if ($shown) echo '<div class="msg ok"><span style="display:contents">' . icon('check') . '</span><div><b>' . esc($shown['name']) . '</b> can sign in with these details. Shown only once.'
    . '<div class="cred"><dl><dt>Username</dt><dd>' . esc($shown['username']) . '</dd></dl><code id="tpw">' . esc($shown['pw']) . '</code>'
    . '<button type="button" class="btn sec sm" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById(\'tpw\').textContent);this.lastChild.textContent=\'Copied\'">' . icon('copy') . '<span>Copy</span></button></div>'
    . '<div class="sm" style="margin-top:8px">Send it to them privately. They must choose their own password at first sign-in.</div></div></div>';

echo '<details class="card addp"' . (($err && ($_POST['act'] ?? '') === 'add') ? ' open' : '') . '><summary>' . icon('plus') . 'Add a person' . icon('chev') . '</summary><div class="body"><form method="post">' . csrf_field() . '<input type="hidden" name="act" value="add"><div class="form2">'
   . '<div><label for="an">Full name</label><input id="an" type="text" name="name" required maxlength="120"></div>'
   . '<div><label for="au">Username</label><input id="au" type="text" name="username" required maxlength="40" autocapitalize="none"><div class="hint">They type this to sign in</div></div>'
   . '<div><label for="am">Mobile</label><input id="am" type="tel" name="mobile" maxlength="15"><div class="hint">10 digits, needed for Attendance</div></div></div>'
   . '<div style="margin-top:16px"><button class="btn">Add person</button></div></form></div></details>';

echo '<div class="toolbar"><span class="count">' . count($people) . ' people</span></div><div class="card people">';
foreach ($people as $t) {
    $acc = access_for($t);
    $open = ($shown && $shown['username'] === $t['username']) || (($_POST['uid'] ?? 0) == $t['id']);
    echo '<details class="person"' . ($open ? ' open' : '') . '><summary><span class="pav">' . initials($t['name']) . '</span>'
       . '<span class="pname"><b>' . esc($t['name']) . ((int)$t['is_owner'] ? '<span class="tag ok">Owner</span>' : (!(int)$t['active'] ? '<span class="tag bad">Disabled</span>' : '')) . '</b>'
       . '<span class="u">@' . esc($t['username']) . ($t['mobile'] ? ' · ' . esc($t['mobile']) : '') . '</span></span><span class="acc">';
    foreach ($acc as $k => $a) echo '<span class="a">' . icon(apps()[$k]['icon'], 14) . esc(apps()[$k]['name']) . '</span>';
    if (!$acc) echo '<span class="none">No apps</span>';
    echo '</span>' . icon('chev') . '</summary>';
    echo '<div class="edit"><form method="post">' . csrf_field() . '<input type="hidden" name="act" value="save"><input type="hidden" name="uid" value="' . (int)$t['id'] . '">'
       . '<div class="top"><div><label>Name</label><input type="text" name="name" value="' . esc($t['name']) . '" required></div>'
       . '<div><label>Mobile</label><input type="tel" name="mobile" value="' . esc($t['mobile']) . '"></div>';
    if (!(int)$t['is_owner']) echo '<label class="act"><input type="checkbox" name="active" value="1"' . ((int)$t['active'] ? ' checked' : '') . '> Active (can sign in)</label>';
    echo '</div>';
    if ((int)$t['is_owner']) echo '<p class="t3 sm" style="margin-top:16px">The owner always has every app and every permission.</p>';
    else {
        echo '<div class="appgrid">';
        foreach (apps() as $k => $app) {
            $a = $acc[$k] ?? null;
            echo '<div class="ablock" data-role="' . esc($a['role'] ?? array_key_first($app['roles'])) . '"><label class="hd"><input class="on" type="checkbox" name="app_' . $k . '" value="1"' . ($a ? ' checked' : '') . '>' . icon($app['icon']) . esc($app['name']) . '</label>'
               . '<div class="opts"><select name="role_' . $k . '" aria-label="Role in ' . esc($app['name']) . '">';
            foreach ($app['roles'] as $rk => $rl) echo '<option value="' . $rk . '"' . (($a['role'] ?? '') === $rk ? ' selected' : '') . '>' . esc($rl) . '</option>';
            echo '</select>';
            if ($app['perms']) {
                echo '<div class="perms"><span class="cap">If Admin, they may</span>';
                foreach ($app['perms'] as $pk => $pl) echo '<label><input type="checkbox" name="perm_' . $k . '[]" value="' . $pk . '"' . (in_array($pk, $a['perms'] ?? [], true) ? ' checked' : '') . '> ' . esc($pl) . '</label>';
                echo '</div>';
            }
            echo '</div></div>';
        }
        echo '</div>';
    }
    $rf = 'rf' . (int)$t['id'];
    echo '<div class="efoot"><button class="btn">Save</button><span class="sp"></span>';
    if (!(int)$t['is_owner']) echo '<button class="btn sec sm" form="' . $rf . '" name="act" value="reset">Reset password</button><button class="btn sec sm" form="' . $rf . '" name="act" value="signout">Sign out everywhere</button>';
    echo '</div></form>';
    if (!(int)$t['is_owner']) echo '<form method="post" id="' . $rf . '" onsubmit="return confirm(\'Reset the password for ' . esc(addslashes($t['name'])) . '?\')">' . csrf_field() . '<input type="hidden" name="uid" value="' . (int)$t['id'] . '"></form>';
    echo '</div></details>';
}
echo '</div>';
?>
<script>
document.querySelectorAll('.ablock select').forEach(function(s){ s.addEventListener('change', function(){ s.closest('.ablock').dataset.role = s.value; }); });
</script>
<?php page_foot($me);
