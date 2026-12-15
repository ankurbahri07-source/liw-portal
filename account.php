<?php
require __DIR__ . '/inc/boot.php';
$u = need_login(); $msg = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $old = (string)($_POST['old'] ?? ''); $new = (string)($_POST['new'] ?? '');
    if (!password_verify($old, $u['password_hash'])) $err = 'Current password is wrong.';
    elseif ($e = password_ok($new)) $err = $e;
    elseif ($new === $old) $err = 'Choose a different password.';
    else {
        q('UPDATE portal_users SET password_hash=?, must_change=0, sv=sv+1 WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        audit((int)$u['id'], 'password_changed');
        sess_start(); $_SESSION['sv'] = (int)$u['sv'] + 1;
        if (!empty($_GET['first'])) redirect(url());
        $msg = 'Password changed.';
    }
}
page_head($u['name'], $u, 'Username <span class="mono">' . esc($u['username']) . '</span>');
if (!empty($_GET['first'])) echo '<div class="msg info narrow">' . icon('info') . '<span>Please set your own password to continue.</span></div>';
if ($msg) echo '<div class="msg ok narrow">' . icon('check') . '<span>' . esc($msg) . '</span></div>'; if ($err) echo '<div class="msg err narrow" role="alert">' . icon('alert') . '<span>' . esc($err) . '</span></div>';
echo '<form method="post" class="card pad narrow">' . csrf_field()
   . '<div class="field"><label for="o">Current password</label><input id="o" type="password" name="old" autocomplete="current-password" required></div>'
   . '<div class="field"><label for="n">New password</label><input id="n" type="password" name="new" autocomplete="new-password" required><div class="hint">8 or more characters</div></div>'
   . '<div style="margin-top:24px"><button class="btn">Change password</button></div></form>';
page_foot($u);
