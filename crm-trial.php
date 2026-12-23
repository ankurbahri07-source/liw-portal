<?php
// Owner only. Reads the CRM, Ops Room and Mailer and lists the differences. Changes nothing.
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/crm_client.php';
require __DIR__ . '/inc/crm_compare.php';
$u = need_owner();
$c = cfg();
$secret = (string)($c['sync_secret'] ?? '');
$base = (string)($c['public_url'] ?? 'https://loaninwallet.in');
$ops = $mail = null; $err = []; $loans = []; $openCount = 0; $notDue = 0;

function app_export(string $url, string $secret, string $what): array
{
    $body = json_encode(['what' => 'export']); $ts = time();
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Sync-Ts: ' . $ts, 'X-Sync-Sig: ' . hash_hmac('sha256', $ts . '.' . hash('sha256', $body), $secret)]]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = json_decode((string)$raw, true);
    if ($code !== 200 || !isset($j['rows'])) throw new RuntimeException("$what did not send its list (code $code)");
    return $j['rows'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    set_time_limit(180);
    try {
        if (strlen($secret) < 32) throw new RuntimeException('sync_secret is not set in the portal config.php');
        $crm = new CrmClient((string)($c['crm_url'] ?? ''), (string)($c['crm_sign_key'] ?? ''), (string)($c['crm_data_key'] ?? ''));
        $after = 0;
        for ($i = 0; $i < 60; $i++) {
            $d = $crm->call(['action' => 'loans', 'after' => $after, 'limit' => 200]);
            foreach ($d['loans'] as $l) $loans[] = $l;
            if (empty($d['next'])) break;
            $after = (int)$d['next'];
        }
        if (!empty($d['next'])) throw new RuntimeException('Too many loans to read in one run');
        $opsRows = $mailRows = null;
        try { $opsRows = app_export($base . '/ops/api.php?action=sync_export', $secret, 'Ops Room'); } catch (Throwable $e) { $err[] = $e->getMessage(); }
        try { $mailRows = app_export($base . '/mailer/api.php?action=sync_export', $secret, 'Mailer'); } catch (Throwable $e) { $err[] = $e->getMessage(); }
        // Loans the apps know that were not in the CRM's list (older closed ones): ask for them by number.
        $index = crm_index($loans); $ask = [];
        foreach (array_merge($opsRows ?? [], $mailRows ?? []) as $r) {
            $n = trim((string)$r['loan_no']);
            if ($n !== '' && strlen($n) <= 60 && !isset($index[crm_key($n)])) $ask[crm_key($n)] = $n;
        }
        foreach (array_chunk(array_values($ask), 200) as $chunk) foreach ($crm->call(['action' => 'loans', 'loan_nos' => $chunk])['loans'] as $l) $loans[] = $l;
        $index = crm_index($loans);
        foreach ($index as $l) if (crm_state((string)$l['case_status']) === 'open') { $openCount++; if ($l['due_date'] && $l['due_date'] > date('Y-m-d')) $notDue++; }
        if ($opsRows !== null) $ops = compare_ops($index, $opsRows);
        if ($mailRows !== null) $mail = compare_mailer($index, $mailRows);
        audit((int)$u['id'], 'crm_trial', 'open ' . $openCount);
    } catch (Throwable $e) { $err[] = $e->getMessage(); }
}

page_head('CRM trial run', $u, 'Compares the CRM with Ops Room and Mailer. Nothing is changed.');
foreach ($err as $m) echo '<div class="msg err" role="alert">' . icon('alert') . '<span>' . esc($m) . '</span></div>';
echo '<form method="post" style="margin:0 0 16px">' . csrf_field() . '<button class="btn" type="submit">Run trial</button></form>';

$money = fn($v) => is_float($v) ? number_format($v, 2) : (string)$v;
$section = function (string $title, array $rows, array $heads) use ($money) {
    echo '<details class="card pad" style="margin-bottom:8px"><summary style="cursor:pointer">' . esc($title) . ': <b>' . number_format(count($rows)) . '</b></summary>';
    if ($rows) {
        echo '<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;margin-top:12px;font-size:13px"><tr>';
        foreach ($heads as $h) echo '<th style="text-align:left;padding:4px 12px 4px 0">' . esc($h) . '</th>';
        echo '</tr>';
        foreach (array_slice($rows, 0, 200) as $r) { echo '<tr>'; foreach ($r as $v) echo '<td style="padding:4px 12px 4px 0;border-top:1px solid var(--line)">' . esc($money($v)) . '</td>'; echo '</tr>'; }
        echo '</table></div>';
        if (count($rows) > 200) echo '<p class="sm t2">First 200 shown.</p>';
    }
    echo '</details>';
};

if ($ops || $mail) echo '<div class="card pad" style="margin-bottom:16px">Open loans in CRM: <b>' . number_format($openCount) . '</b> · of these, not yet due: <b>' . number_format($notDue) . '</b></div>';
if ($ops) {
    echo '<h2>Ops Room</h2><p class="sm t2" style="margin-bottom:8px">Cases that fully match: ' . number_format($ops['same']) . ' · payments matched: ' . number_format($ops['matched']) . '</p>';
    $n = ['Loan', 'Name'];
    $section('Open in CRM, missing here', $ops['missing'], [...$n, 'Due date']);
    $section('Would be closed (CRM says closed or settled)', $ops['close'], [...$n, 'CRM']);
    $section('Would be reopened (CRM says still open)', $ops['reopen'], [...$n, 'Here', 'CRM']);
    $section('Closed differently', $ops['status_other'], [...$n, 'Here', 'CRM']);
    $section('Due amount differs', $ops['due'], [...$n, 'Here', 'CRM']);
    $section('Due date differs', $ops['date'], [...$n, 'Here', 'CRM']);
    $section('Paid total per loan, where payments differ (CRM total would be used)', $ops['totals'], [...$n, 'Here', 'CRM', 'Paid here', 'Paid CRM', 'Change', 'Payments here', 'Approved in CRM', 'Not approved in CRM']);
    $section('Payments in CRM, not here', $ops['crm_only'], [...$n, 'Amount', 'Date']);
    $section('Payments here, not approved in CRM', $ops['app_only'], [...$n, 'Amount', 'Date']);
    $section('Here but not found in CRM', $ops['unknown'], [...$n, 'Status']);
}
if ($mail) {
    echo '<h2 style="margin-top:16px">Mailer</h2>';
    $n = ['Loan', 'Name'];
    $section('Overdue in CRM, missing here', $mail['missing'], [...$n, 'Due date']);
    $section('Still being chased, but closed or settled in CRM', $mail['close'], [...$n, 'Here', 'CRM']);
    $section('Closed here, but open in CRM', $mail['reopen'], [...$n, 'Here', 'CRM']);
    $section('Overdue amount differs (some is daily interest)', $mail['overdue'], [...$n, 'Here', 'CRM']);
    $section('Total collected differs', $mail['collected'], [...$n, 'Here', 'CRM']);
    $section('Here but not found in CRM', $mail['unknown'], [...$n, 'Status']);
}
page_foot($u);
