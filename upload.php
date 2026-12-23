<?php
// One CRM Excel upload that updates BOTH Mailer and Ops Room. Owner only.
require __DIR__ . '/inc/boot.php';
$u = need_owner();
$secret = (string)(cfg()['sync_secret'] ?? '');
$base = (string)(cfg()['public_url'] ?? ((is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '')));
$res = null; $err = '';

function sign_headers(string $secret, string $bodyHash): array {
    $ts = time();
    return ['X-Sync-Ts: ' . $ts, 'X-Sync-Sig: ' . hash_hmac('sha256', $ts . '.' . $bodyHash, $secret)];
}
function call(string $url, $post, array $headers): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_HTTPHEADER => $headers]);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$code, json_decode((string)$r, true)];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $f = $_FILES['file'] ?? null;
    if (setting('crm_sync') === '1') $err = 'CRM sync is on, so files are not needed. Switch it off on the CRM sync page before uploading one.';
    elseif (strlen($secret) < 32) $err = 'sync_secret is not set in the portal config.php yet.';
    elseif (!$f || $f['error'] !== UPLOAD_ERR_OK) $err = 'Choose an .xls or .xlsx file first.';
    elseif (!in_array(strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)), ['xls', 'xlsx'], true)) $err = 'Only .xls or .xlsx files are accepted.';
    else {
        $cf = new CURLFile($f['tmp_name'], 'application/octet-stream', $f['name']);
        [$c1, $m] = call($base . '/mailer/api.php?action=portal_upload', ['file' => $cf], sign_headers($secret, hash_file('sha256', $f['tmp_name'])));
        if ($c1 !== 200 || !is_array($m) || empty($m['ok'])) {
            $err = 'Mailer did not accept the file' . (is_array($m) && !empty($m['msg']) ? ': ' . $m['msg'] : ' (code ' . $c1 . ')') . '. Nothing was changed in Ops Room.';
        } else {
            $body = json_encode(['rows' => $m['ops_rows'] ?? []], JSON_UNESCAPED_UNICODE);
            [$c2, $o] = call($base . '/ops/api.php?action=portal_import', $body, array_merge(['Content-Type: application/json'], sign_headers($secret, hash('sha256', $body))));
            $res = ['mailer' => $m, 'ops' => ($c2 === 200 && is_array($o) && isset($o['inserted'])) ? $o : null, 'ops_code' => $c2];
            audit((int)$u['id'], 'crm_upload', $f['name'] . ' · Mailer ' . ($m['inserted'] ?? 0) . ' new/' . ($m['updated'] ?? 0) . ' upd · Ops ' . ($res['ops'] ? ($o['inserted'] . ' new/' . $o['updated'] . ' upd') : 'FAILED'));
        }
    }
}

page_head('Upload CRM file', $u, 'One file updates both Mailer and Ops Room');
$n = fn($x) => number_format((int)$x);
if ($err) echo '<div class="msg err" role="alert">' . icon('alert') . '<span>' . esc($err) . '</span></div>';
if ($res) {
    $m = $res['mailer']; $o = $res['ops'];
    echo '<div class="results"><div class="card res"><div class="hd">' . icon('mail') . 'Mailer<span class="tag ok">Updated</span></div><div class="nums">'
        . '<div><span class="v">' . $n($m['inserted']) . '</span><span class="l">New</span></div><div><span class="v">' . $n($m['updated']) . '</span><span class="l">Updated</span></div><div><span class="v">' . $n($m['skipped']) . '</span><span class="l">Skipped</span></div></div>'
        . (!empty($m['now_zero']) ? '<div class="note">' . icon('alert') . '<span>' . esc($m['now_zero']) . ' active account(s) now show ₹0 overdue. Check if they should be marked Settled or Closed.</span></div>' : '') . '</div>';
    if ($o) echo '<div class="card res"><div class="hd">' . icon('phone') . 'Ops Room<span class="tag ok">Updated</span></div><div class="nums">'
        . '<div><span class="v">' . $n($o['inserted']) . '</span><span class="l">New cases</span></div><div><span class="v">' . $n($o['updated']) . '</span><span class="l">Updated</span></div><div><span class="v">' . $n($o['skipped']) . '</span><span class="l">Skipped</span></div></div></div>';
    else echo '<div class="card res fail"><div class="hd">' . icon('phone') . 'Ops Room<span class="tag bad">Not updated</span></div>'
        . '<p class="sm t2">Ops Room did not take the data (code ' . esc($res['ops_code']) . '). Mailer is updated. Upload the same file again once Ops Room is fixed; nothing doubles up.</p></div>';
    echo '</div>';
    if (!empty($m['skipped_rows'])) {
        echo '<div class="card skips"><h2>Skipped rows</h2><p>No due date and ₹0 overdue</p><ul>';
        foreach (array_slice($m['skipped_rows'], 0, 30) as $r) echo '<li><span>' . esc($r['name']) . '</span><span class="mono">' . esc($r['loan_no']) . '</span></li>';
        echo '</ul></div>';
    }
}
echo '<form method="post" enctype="multipart/form-data" class="up" id="upf">' . csrf_field()
    . '<div><label class="drop" id="drop"><input type="file" name="file" accept=".xls,.xlsx" required id="file"><span class="dico">' . icon('sheet', 20) . '</span>'
    . '<span class="t" id="dt">Choose the CRM Excel file</span><span class="s" id="ds">or drop it here · .xls or .xlsx</span></label>'
    . '<div class="upfoot"><div class="flow"><span class="step"><span class="n">1</span>Mailer imports</span><span class="sep"></span><span class="step"><span class="n">2</span>Ops Room receives the rows</span></div>'
    . '<button class="btn" type="submit" id="go">' . icon('upload') . 'Upload to both apps</button></div></div>'
    . '<aside class="card pad facts"><div><h2>Safe to repeat</h2><ul><li>' . icon('check') . '<span>Existing loans are updated, never duplicated</span></li><li>' . icon('check') . '<span>If Ops Room fails, Mailer keeps its update and you can upload the same file again</span></li></ul></div></aside></form>';
?>
<script>
(function(){
  var f = document.getElementById('file'), d = document.getElementById('drop');
  function show(){ if (!f.files.length) return; d.classList.add('has'); document.getElementById('dt').textContent = f.files[0].name; document.getElementById('ds').textContent = (f.files[0].size / 1024 < 1024 ? Math.round(f.files[0].size / 1024) + ' KB' : (f.files[0].size / 1048576).toFixed(1) + ' MB') + ' · click to choose another'; }
  f.addEventListener('change', show);
  ['dragenter', 'dragover'].forEach(function(e){ d.addEventListener(e, function(){ d.classList.add('over'); }); });
  ['dragleave', 'drop'].forEach(function(e){ d.addEventListener(e, function(){ d.classList.remove('over'); }); });
  document.getElementById('upf').addEventListener('submit', function(){ var b = document.getElementById('go'); setTimeout(function(){ b.disabled = true; b.lastChild.textContent = 'Uploading'; }, 0); });
})();
</script>
<?php page_foot($u);
