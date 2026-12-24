<?php
declare(strict_types=1);
/** CRM auto-sync: read the CRM, check it looks right, then send the loans to Ops Room and Mailer. */
require_once __DIR__ . '/crm_client.php';
require_once __DIR__ . '/crm_compare.php';

const CRM_MAX_CLOSE = 20;      // more than this many closings in one run stops it
const CRM_MAX_REOPEN = 20;
const CRM_MIN_SHARE = 0.8;     // open loans or collected money falling below this share stops it
const CRM_STALE_MIN = 120;     // no good run for this long: warn
const CRM_HISTORY_DAYS = 400;  // once a day: how far back closed and settled loans are read (the CRM link allows 400)
const CRM_RECENT_DAYS = 90;

/** A stop that needs the owner: nothing was changed. */
class CrmBrake extends RuntimeException {}

function crm_table(): void
{
    $sqlite = (cfg()['db_driver'] ?? 'mysql') === 'sqlite';
    db()->exec('CREATE TABLE IF NOT EXISTS portal_crm_runs (id ' . ($sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY')
        . ', run_id VARCHAR(40) NOT NULL, how VARCHAR(10) NOT NULL, started_at DATETIME NOT NULL, finished_at DATETIME NULL, ok TINYINT NOT NULL DEFAULT 0, open_count INT NOT NULL DEFAULT 0, detail TEXT NULL)' . ($sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'));
}
function crm_sync_on(): bool { return setting('crm_sync') === '1'; }

/** Signed call to one of our own apps. */
function app_call(string $app, string $action, array $body): array
{
    $c = cfg(); $secret = (string)($c['sync_secret'] ?? '');
    if (strlen($secret) < 32) throw new RuntimeException('sync_secret is not set in the portal config.php');
    $name = ['ops' => 'Ops Room', 'mailer' => 'Mailer'][$app];
    $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR); $ts = time();
    $ch = curl_init((string)($c['public_url'] ?? 'https://loaninwallet.in') . "/$app/api.php?action=$action");
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Sync-Ts: ' . $ts, 'X-Sync-Sig: ' . hash_hmac('sha256', $ts . '.' . hash('sha256', $json), $secret)]]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = json_decode((string)$raw, true);
    if ($code !== 200 || !is_array($j)) throw new RuntimeException("$name did not answer correctly (code $code)" . (is_array($j) && isset($j['error']) ? ': ' . $j['error'] : ''));
    return $j;
}
function app_rows(string $app): array
{
    $j = app_call($app, 'sync_export', ['what' => 'export']);
    if (!isset($j['rows'])) throw new RuntimeException(($app === 'ops' ? 'Ops Room' : 'Mailer') . ' did not send its list');
    return $j['rows'];
}
function crm_client(): CrmClient { $c = cfg(); return new CrmClient((string)($c['crm_url'] ?? ''), (string)($c['crm_sign_key'] ?? ''), (string)($c['crm_data_key'] ?? '')); }

/** Every open and recently closed loan, plus any of $appRows not in that list. Keyed by loan number. */
function crm_read(CrmClient $crm, array $appRows, int $closedDays = CRM_RECENT_DAYS): array
{
    $loans = []; $after = 0;
    for ($i = 0; $i < 200; $i++) {
        $d = $crm->call(['action' => 'loans', 'after' => $after, 'limit' => 200, 'closed_days' => $closedDays]);
        foreach ($d['loans'] as $l) $loans[] = $l;
        if (empty($d['next'])) break;
        $after = (int)$d['next'];
    }
    if (!empty($d['next'])) throw new RuntimeException('Too many loans to read in one run');
    $index = crm_index($loans); $ask = [];
    foreach ($appRows as $r) {
        $n = trim((string)$r['loan_no']);
        if ($n !== '' && strlen($n) <= 60 && !isset($index[crm_key($n)])) $ask[crm_key($n)] = $n;
    }
    foreach (array_chunk(array_values($ask), 200) as $chunk) foreach ($crm->call(['action' => 'loans', 'loan_nos' => $chunk])['loans'] as $l) $index[crm_key($l['loan_no'])] = $l;
    return $index;
}

/** Closed or settled, money received, due in the last 12 calendar months: belongs in Ops Room for the collection %. */
function crm_is_history(array $l): bool
{
    static $from = null; $from ??= date('Y-m-01', strtotime('first day of -11 months'));
    return in_array(crm_state((string)$l['case_status']), ['paid', 'settled'], true) && (string)($l['due_date'] ?? '') >= $from && (float)($l['collected'] ?? 0) > 0;
}

/** Reasons this CRM read must not be applied without the owner's say-so. */
function crm_brakes(array $index, array $ops, array $mail, int $open, int $lastOpen): array
{
    $why = [];
    if ($lastOpen > 0 && $open < CRM_MIN_SHARE * $lastOpen) $why[] = "Open loans in the CRM fell from $lastOpen to $open";
    $o = compare_ops($index, $ops); $m = compare_mailer($index, $mail);
    foreach ([['Ops Room', $o], ['Mailer', $m]] as [$n, $x]) {
        if (count($x['close']) > CRM_MAX_CLOSE) $why[] = count($x['close']) . " cases would close in $n in one go";
        if (count($x['reopen']) > CRM_MAX_REOPEN) $why[] = count($x['reopen']) . " cases would reopen in $n in one go";
    }
    $here = $crm = 0.0;
    foreach ($ops as $r) if (isset($index[$k = crm_key($r['loan_no'])])) { $here += array_sum(array_column($r['payments'], 'amount')); $crm += (float)$index[$k]['collected']; }
    if ($here > 0 && $crm < CRM_MIN_SHARE * $here) $why[] = 'Payments approved in the CRM (₹' . number_format($crm) . ') are far below what Ops Room has (₹' . number_format($here) . ')';
    return $why;
}

/** One run. $force: the owner approved going past the brakes, this once. $first: right after switching on. */
function crm_sync_run(string $how, bool $force = false, bool $first = false): array
{
    crm_table();
    $dir = __DIR__ . '/../storage'; if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $lock = fopen($dir . '/crm_sync.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return ['ok' => false, 'busy' => true, 'detail' => ['error' => 'Another run is still going']];
    set_time_limit(1800); ignore_user_abort(true); ini_set('memory_limit', '1024M');
    $run = date('ymd-His') . '-' . bin2hex(random_bytes(3));
    $id = insert('portal_crm_runs', ['run_id' => $run, 'how' => $how, 'started_at' => now_str()]);
    $open = 0; $out = ['ops' => [], 'mailer' => [], 'errors' => []]; $ok = false;
    try {
        $ops = app_rows('ops'); $mail = app_rows('mailer');
        // The first run of each day reads a year back; the rest only look up loans still open here.
        $full = $first || setting('crm_full_day') !== date('Y-m-d');
        $ask = array_merge($ops, $mail);
        if (!$full) $ask = array_values(array_filter($ask, fn($r) => mailer_state((string)$r['status']) === 'open'));
        $index = crm_read(crm_client(), $ask, $full ? CRM_HISTORY_DAYS : CRM_RECENT_DAYS);
        $isOpen = fn($l) => crm_state((string)$l['case_status']) === 'open';
        $open = count(array_filter($index, $isOpen));
        if ($open === 0) throw new CrmBrake('The CRM shows no open loans');
        if (!$force && ($why = crm_brakes($index, $ops, $mail, $open, (int)setting('crm_last_open', '0')))) throw new CrmBrake(implode('. ', $why));
        foreach (['ops' => $ops, 'mailer' => $mail] as $app => $rows) {
            $known = []; foreach ($rows as $r) $known[crm_key($r['loan_no'])] = true;
            $send = array_values(array_filter($index, fn($l) => $isOpen($l) || isset($known[crm_key($l['loan_no'])]) || ($app === 'ops' && crm_is_history($l))));
            // each app gets only what it uses
            $drop = array_flip($app === 'ops' ? ['pan'] : ['references', 'alt_numbers', 'payments']);
            foreach (array_chunk($send, 50) as $chunk) {
                // finished loans get no new numbers (nobody calls them); Ops Room keeps what it already has
                $trim = fn($l) => array_diff_key($l, $drop + ($isOpen($l) ? [] : ['references' => 1, 'alt_numbers' => 1]));
                $j = app_call($app, 'crm_apply', ['what' => 'crm_apply', 'run' => $run, 'first' => $first, 'loans' => array_map($trim, $chunk)]);
                if (empty($j['ok'])) throw new RuntimeException(($app === 'ops' ? 'Ops Room: ' : 'Mailer: ') . ($j['error'] ?? 'refused the data'));
                foreach ((array)$j['counts'] as $k => $n) $out[$app][$k] = ($out[$app][$k] ?? 0) + (int)$n;
                foreach ((array)$j['errors'] as $e) $out['errors'][] = ($app === 'ops' ? 'Ops Room ' : 'Mailer ') . $e;
            }
        }
        $ok = !$out['errors'];
        set_setting('crm_last_open', (string)$open);
        set_setting('crm_brake', '');
        if ($full) set_setting('crm_full_day', date('Y-m-d'));
    } catch (CrmBrake $e) {
        $out['brake'] = $e->getMessage(); set_setting('crm_brake', $e->getMessage());
        set_setting('crm_full_day', date('Y-m-d'));   // do not repeat the long read every 15 minutes while stopped
    } catch (Throwable $e) { $out['error'] = $e->getMessage(); }
    q('UPDATE portal_crm_runs SET finished_at=?, ok=?, open_count=?, detail=? WHERE id=?', [now_str(), $ok ? 1 : 0, $open, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $id]);
    if ($ok) set_setting('crm_last_good', now_str());
    q('DELETE FROM portal_crm_runs WHERE id < ?', [$id - 1000]);
    flock($lock, LOCK_UN);
    return ['ok' => $ok, 'detail' => $out, 'open' => $open];
}

/** Switch on: both apps back up their tables, then the first run. If that run fails, everything is switched back off. */
function crm_switch(bool $on): array
{
    if (!$on) {
        set_setting('crm_sync', '0'); $bad = [];
        foreach (['ops', 'mailer'] as $a) try { app_call($a, 'crm_mode', ['what' => 'crm_mode', 'on' => false]); } catch (Throwable $e) { $bad[] = $e->getMessage(); }
        return ['ok' => !$bad, 'detail' => $bad ? ['error' => implode('. ', $bad) . '. Click Switch off again.'] : []];
    }
    try { foreach (['ops', 'mailer'] as $a) if (empty(app_call($a, 'crm_mode', ['what' => 'crm_mode', 'on' => true])['on'])) throw new RuntimeException("$a did not switch on"); }
    catch (Throwable $e) { crm_switch(false); return ['ok' => false, 'detail' => ['error' => $e->getMessage()]]; }
    $r = crm_sync_run('first', true, true);
    if (isset($r['detail']['error']) || isset($r['detail']['brake']) || !empty($r['busy'])) { crm_switch(false); return $r; }
    set_setting('crm_sync', '1');
    return $r;
}

/** What the owner should know now, or null when all is well. */
function crm_warning(): ?string
{
    if (!crm_sync_on()) return null;
    if (($b = setting('crm_brake')) !== '') return 'CRM sync stopped itself: ' . $b . '. Nothing was changed.';
    $last = setting('crm_last_good');
    return $last === '' || time() - strtotime($last) > CRM_STALE_MIN * 60 ? 'CRM sync has had no good run since ' . ($last === '' ? 'it was switched on' : date('d M, g:i a', strtotime($last))) . '.' : null;
}
function crm_words(array $d): string
{
    if (isset($d['brake'])) return 'Stopped: ' . $d['brake'];
    if (isset($d['error'])) return 'Failed: ' . $d['error'];
    $w = ['added' => 'added', 'history' => 'closed/settled loans added', 'closed' => 'closed', 'reopened' => 'reopened', 'relabelled' => 'paid/settled corrected', 'pay_added' => 'with new payments', 'pay_fixed' => 'with payments corrected', 'pay_replaced' => 'with payments no longer counted', 'part_payment' => 'to part payment', 'details' => 'with details updated'];
    $o = [];
    foreach (['ops' => 'Ops Room', 'mailer' => 'Mailer'] as $a => $n) {
        $p = []; foreach ($w as $k => $t) if (!empty($d[$a][$k])) $p[] = $d[$a][$k] . ' ' . $t;
        if ($p) $o[] = "$n: " . implode(', ', $p);
    }
    $s = $o ? implode('. ', $o) : 'No changes';
    return !empty($d['errors']) ? $s . '. ' . count($d['errors']) . ' loan(s) not updated: ' . implode('; ', array_slice($d['errors'], 0, 5)) : $s;
}
