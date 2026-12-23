<?php
// Owner only: switch the CRM sync on or off, run it now, see the last runs.
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/crm_sync.php';
$u = need_owner();
crm_table();
$msg = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'on' && !crm_sync_on()) {
        if (empty($_POST['sure'])) $msg = [false, 'Tick the box first.'];
        else { $r = crm_switch(true); $msg = [crm_sync_on(), (crm_sync_on() ? 'CRM sync is on. ' : 'CRM sync stays off. ') . crm_words($r['detail'])]; }
    } elseif ($do === 'off') { $r = crm_switch(false); $msg = [$r['ok'], $r['ok'] ? 'CRM sync is off. Ops Room and Mailer take payments and closings by hand again.' : crm_words($r['detail'])]; }
    elseif (($do === 'run' || $do === 'force') && crm_sync_on()) { $r = crm_sync_run($do === 'force' ? 'approved' : 'manual', $do === 'force'); $msg = [$r['ok'], crm_words($r['detail'])]; }
    if ($msg) audit((int)$u['id'], 'crm_sync_' . $do, $msg[1]);
}
$on = crm_sync_on(); $brake = setting('crm_brake'); $seen = setting('crm_cron_seen'); $good = setting('crm_last_good');
$t = fn($s) => $s === '' ? 'never' : date('d M, g:i a', strtotime($s));
page_head('CRM sync', $u, 'The CRM updates Ops Room and Mailer every 15 minutes');
if ($msg) echo '<div class="msg ' . ($msg[0] ? 'ok' : 'err') . '" role="status">' . icon($msg[0] ? 'check' : 'alert') . '<span>' . esc($msg[1]) . '</span></div>';
$btn = fn($do, $label, $cls = 'btn', $extra = '') => '<form method="post" style="display:inline-block;margin:0 8px 8px 0" onsubmit="var b=this.querySelector(\'button\');setTimeout(function(){b.disabled=true;b.textContent=\'Working…\'},0)">' . csrf_field() . '<input type="hidden" name="do" value="' . $do . '">' . $extra . '<button class="' . $cls . '" type="submit">' . esc($label) . '</button></form>';
echo '<div class="card pad" style="margin-bottom:16px"><h2 style="margin-top:0">' . ($on ? 'On' : 'Off') . '</h2>'
    . '<p class="sm t2" style="margin-bottom:12px">Last good run: ' . esc($t($good)) . '<br>Timer on the server last seen: ' . esc($t($seen)) . ($seen === '' ? ' (the 15-minute cron job is not set up yet)' : '') . '</p>';
if ($on) {
    if ($brake !== '') echo '<div class="msg err">' . icon('alert') . '<span>The last run stopped itself and changed nothing. ' . esc($brake) . '. If that is right in the CRM, approve it once.</span></div>' . $btn('force', 'It is right, run once');
    echo $btn('run', 'Sync now', $brake !== '' ? 'btn sec' : 'btn') . $btn('off', 'Switch off', 'btn sec');
} else echo '<p class="sm" style="margin-bottom:12px">Switching on copies the current Ops Room and Mailer data as a backup, then brings both in line with the CRM. From then on payments, closing and settling are done in the CRM only. <a href="' . esc(url('crm-trial.php')) . '">See what would change</a></p>'
    . $btn('on', 'Switch on', 'btn', '<label style="display:block;margin-bottom:12px"><input type="checkbox" name="sure" value="1"> I have checked the trial run</label>');
echo '</div><h2>Last runs</h2><div class="card pad" style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:13px"><tr>';
foreach (['Time', 'Started by', 'Open loans', 'Result'] as $h) echo '<th style="text-align:left;padding:4px 12px 4px 0">' . $h . '</th>';
echo '</tr>';
foreach (rows('SELECT * FROM portal_crm_runs ORDER BY id DESC LIMIT 50') as $r) {
    echo '<tr>';
    foreach ([$t($r['started_at']), ['cron' => 'Timer', 'manual' => 'You', 'approved' => 'You (approved)', 'first' => 'Switch on'][$r['how']] ?? $r['how'], $r['open_count'] ?: '–', $r['finished_at'] ? crm_words((array)json_decode((string)$r['detail'], true)) : 'Did not finish'] as $v)
        echo '<td style="padding:6px 12px 6px 0;border-top:1px solid var(--line);vertical-align:top">' . esc($v) . '</td>';
    echo '</tr>';
}
echo '</table></div>';
page_foot($u);
