<?php
// Owner-only check of the read-only CRM link. Shows counts and labels only, never customer data.
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/crm_client.php';
$u = need_owner();
$c = cfg();
$url = (string)($c['crm_url'] ?? '');
$sign = (string)($c['crm_sign_key'] ?? '');
$data = (string)($c['crm_data_key'] ?? '');
$isKey = fn(string $k) => (bool)preg_match('/^[0-9a-f]{64}$/D', $k);
$ready = $url !== '' && $isKey($sign) && $isKey($data) && $sign !== $data;
$keys = null; $ping = null; $vals = null; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['do'] ?? '') === 'keys') {
        $keys = [bin2hex(random_bytes(32)), bin2hex(random_bytes(32))];   // shown once, never stored or logged
    } elseif ($ready) {
        try {
            $crm = new CrmClient($url, $sign, $data);
            $ping = $crm->call(['action' => 'ping']);
            $vals = $crm->call(['action' => 'values']);
        } catch (Throwable $e) { $err = $e->getMessage(); }
        audit((int)$u['id'], 'crm_test', $err === '' ? 'ok' : $err);
    }
}

page_head('CRM link test', $u, 'Checks the read-only connection. No customer details are shown.');
$n = fn($x) => number_format((int)$x);
$button = fn(string $do, string $label, string $cls = 'btn') => '<form method="post" style="margin:0 0 16px">' . csrf_field()
    . '<input type="hidden" name="do" value="' . $do . '"><button class="' . $cls . '" type="submit">' . $label . '</button></form>';

echo '<div class="card pad" style="margin-bottom:16px"><h2>Settings in config.php</h2><ul>';
foreach (['crm_url' => $url !== '', 'crm_sign_key' => $isKey($sign), 'crm_data_key' => $isKey($data)] as $name => $ok)
    echo '<li><span class="mono">' . $name . '</span> — ' . ($ok ? 'set' : '<b>missing or wrong</b>') . '</li>';
if ($sign !== '' && $sign === $data) echo '<li><b>The two keys must be different.</b></li>';
echo '</ul></div>';

if ($keys) {
    echo '<div class="msg warn">' . icon('alert') . '<span>Copy these now. They are not saved and will not be shown again. Do not send them to anyone, including in a chat.</span></div>'
        . '<div class="card pad" style="margin-bottom:16px;overflow-wrap:anywhere"><p>Sign key</p><p class="mono">' . esc($keys[0]) . '</p><p style="margin-top:12px">Data key</p><p class="mono">' . esc($keys[1]) . '</p></div>';
}
if ($ready) echo $button('test', 'Test connection');
else echo $button('keys', 'Make two new keys', 'btn sec');

if ($err !== '') echo '<div class="msg err" role="alert">' . icon('alert') . '<span>' . esc($err)
    . (str_contains($err, 'refused') ? '. On GoDaddy, open liw_sync_private/access.log: the last line gives the reason. If there is no new line, the address or the upload folder is wrong.' : '') . '</span></div>';

if ($ping) {
    echo '<div class="msg ok">' . icon('check') . '<span>Connected. The CRM answered.</span></div>'
        . '<div class="card pad" style="margin-bottom:16px"><ul>'
        . '<li>Open loans: <b>' . $n($ping['open_loans'] ?? 0) . '</b></li>'
        . '<li>CRM date today: <b>' . esc($ping['today'] ?? '') . '</b></li>'
        . '<li>PHP on CRM server: <b>' . esc($ping['php'] ?? '') . '</b></li>'
        . '<li>Time taken: <b>' . $n($ping['ms'] ?? 0) . ' ms</b></li>'
        . '<li>This server\'s address (for allow_ips): <b class="mono">' . esc($ping['caller'] ?? '') . '</b></li></ul></div>';
}
if ($vals) {
    foreach (['alt_types' => 'Extra-number labels', 'loan_case_status' => 'Loan case statuses', 'payment_approval' => 'Payment approval statuses', 'loan_type' => 'Loan types'] as $k => $title) {
        echo '<div class="card pad" style="margin-bottom:16px"><h2>' . $title . '</h2><ul>';
        foreach ((array)($vals[$k] ?? []) as $r) echo '<li><span class="mono">' . esc($r['label']) . '</span> — ' . $n($r['count']) . '</li>';
        if (empty($vals[$k])) echo '<li>None found</li>';
        echo '</ul></div>';
    }
}
page_foot($u);
