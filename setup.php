<?php
// One-time setup. Works only while there are no users, and only with the setup_key from config.php.
require __DIR__ . '/inc/boot.php';
if (!cfg()) { http_response_code(503); exit('Create config.php first (copy config.example.php).'); }
if ((int)val('SELECT COUNT(*) FROM portal_users') > 0) { http_response_code(404); exit('Already set up.'); }
$key = (string)(cfg()['setup_key'] ?? '');
if (strlen($key) < 12) exit('Put a long random setup_key in config.php first.');
$err = ''; $done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $un = strtolower(trim((string)($_POST['username'] ?? ''))); $nm = trim((string)($_POST['name'] ?? '')); $pw = (string)($_POST['password'] ?? '');
    $mob = substr(preg_replace('/\D+/', '', (string)($_POST['mobile'] ?? '')), -10);
    if (!hash_equals($key, (string)($_POST['key'] ?? ''))) $err = 'Wrong setup key.';
    elseif (!preg_match('/^[a-z0-9._-]{3,40}$/', $un) || $nm === '') $err = 'Enter a name and a username (3-40 letters/numbers).';
    elseif ($e = password_ok($pw)) $err = $e;
    else {
        $id = insert('portal_users', ['username' => $un, 'name' => $nm, 'mobile' => $mob ?: null, 'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
            'is_owner' => 1, 'active' => 1, 'must_change' => 0, 'sv' => 0, 'created_at' => now_str()]);
        set_setting('company_name', 'Loan in Wallet'); audit($id, 'owner_created', $un); $done = true;
    }
}
page_head('Setup');
echo '<section class="apanel"><span class="brand"><span class="mark"><img src="' . esc(url('assets/logo-icon.png')) . '" alt=""></span><span>Loan in Wallet</span></span><div class="big-copy"><h2>First-time setup</h2></div></section><section class="aform"><div class="abox">';
if ($done) { echo '<h1>Done</h1><p class="sub">Owner account created. Now delete setup.php from the server.</p><a class="btn block" href="' . esc(url('login.php')) . '">Sign in</a></div></section>'; page_foot(); exit; }
echo '<h1>Create the owner</h1><p class="sub">Works only while there are no users</p>';
if ($err) echo '<div class="msg err" role="alert">' . icon('alert') . '<span>' . esc($err) . '</span></div>';
echo '<form method="post">' . csrf_field()
   . '<div class="field"><label>Setup key (from config.php)</label><input type="password" name="key" required></div>'
   . '<div class="field"><label>Your name</label><input type="text" name="name" required></div>'
   . '<div class="field"><label>Your username</label><input type="text" name="username" required autocapitalize="none"></div>'
   . '<div class="field"><label>Your mobile</label><input type="tel" name="mobile"></div>'
   . '<div class="field"><label>Password (8+ characters)</label><input type="password" name="password" autocomplete="new-password" required></div>'
   . '<button class="btn block">Create owner account</button></form></div></section>';
page_foot();
