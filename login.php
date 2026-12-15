<?php
require __DIR__ . '/inc/boot.php';
if (!cfg()) { http_response_code(503); exit('Not configured: config.php is missing.'); }
if (me()) redirect(url());
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $un = strtolower(trim((string)($_POST['username'] ?? ''))); $pw = (string)($_POST['password'] ?? '');
    if (login_blocked($un)) $err = 'Too many attempts. Try again in 15 minutes.';
    else {
        $u = row('SELECT * FROM portal_users WHERE (username=? OR mobile=?) AND active=1', [$un, $un]);
        if (!$u || !password_verify($pw, $u['password_hash'])) {
            insert('portal_login_attempts', ['username' => $un, 'ip' => client_ip(), 'created_at' => now_str()]);
            $err = 'Wrong username or password.';
        } else {
            q('DELETE FROM portal_login_attempts WHERE username=?', [$un]);
            sess_start(); session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id']; $_SESSION['sv'] = (int)$u['sv'];
            q('UPDATE portal_users SET last_login=? WHERE id=?', [now_str(), $u['id']]);
            audit((int)$u['id'], 'login');
            $next = (string)($_GET['next'] ?? '');
            redirect(preg_match('#^[a-z]+\.php(\?[a-z=&0-9_]*)?$#', $next) ? url($next) : url());
        }
    }
}
page_head('Sign in');
$logo = esc(url('assets/logo-icon.png'));
echo '<section class="apanel"><a class="brand" href="' . esc(url()) . '"><span class="mark"><img src="' . $logo . '" alt=""></span><span>' . esc(setting('company_name', 'Loan in Wallet')) . '</span></a>'
   . '<div class="big-copy"><h2>One login for all Loan in Wallet apps</h2><ul class="alist">';
foreach (apps() as $k => $a) echo '<li>' . icon($a['icon']) . '<span>' . esc($a['name']) . '</span><span class="p">' . esc($a['path']) . '</span></li>';
echo '</ul></div></section><section class="aform"><div class="abox"><h1>Sign in</h1><p class="sub">Use your username or mobile number</p>';
if ($err) echo '<div class="msg err" role="alert">' . icon('alert') . '<span>' . esc($err) . '</span></div>';
echo '<form method="post" autocomplete="on">' . csrf_field()
   . '<div class="field"><label for="u">Username or mobile</label><input id="u" name="username" type="text" autocomplete="username" autocapitalize="none" autofocus required></div>'
   . '<div class="field"><label for="p">Password</label><div class="pw"><input id="p" name="password" type="password" autocomplete="current-password" required>'
   . '<button type="button" id="tp" aria-label="Show password">' . icon('eye') . '</button></div></div>'
   . '<button class="btn block">Sign in</button></form></div></section>';
echo '<script>document.getElementById("tp").onclick=function(){var p=document.getElementById("p");p.type=p.type==="password"?"text":"password";this.setAttribute("aria-label",p.type==="password"?"Show password":"Hide password")}</script>';
page_foot();
