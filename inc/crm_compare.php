<?php
/** Trial run: what differs between the CRM and the two apps. Pure functions, nothing is written. */

function crm_key($loanNo): string { return strtoupper(trim((string)$loanNo)); }
/** open | paid | settled | other */
function crm_state(string $s): string
{
    return ['disbursed' => 'open', 'part payment' => 'open', 'closed' => 'paid', 'settlement' => 'settled'][strtolower(trim($s))] ?? 'other';
}
function ops_state(string $s): string { return ['Open' => 'open', 'Paid' => 'paid', 'Settled' => 'settled', 'Closed' => 'closed'][$s] ?? 'other'; }
function mailer_state(string $s): string
{
    $s = strtolower(trim($s));
    if (in_array($s, ['closed', 'paid'], true)) return 'paid';
    return $s === 'settled' ? 'settled' : 'open';
}
function crm_index(array $loans): array { $o = []; foreach ($loans as $l) $o[crm_key($l['loan_no'])] = $l; return $o; }

/** One-to-one: same amount (within ₹1), dates within 3 days. Returns [matched, crmOnly[], appOnly[]]. */
function match_payments(array $crm, array $app): array
{
    $crm = array_values(array_filter($crm, fn($p) => !empty($p['approved'])));
    $used = []; $appOnly = []; $matched = 0;
    $day = fn($d) => $d ? strtotime(substr((string)$d, 0, 10)) : null;
    foreach ($app as $a) {
        $best = null; $gap = null;
        foreach ($crm as $i => $c) {
            if (isset($used[$i]) || abs((float)$c['amount'] - (float)$a['amount']) >= 1) continue;
            $x = $day($c['date'] ?? $c['entered_at'] ?? null); $y = $day($a['date']);
            if ($x === null || $y === null) continue;
            $g = abs($x - $y) / 86400;
            if ($g <= 3.01 && ($gap === null || $g < $gap)) { $best = $i; $gap = $g; }
        }
        if ($best === null) $appOnly[] = $a; else { $used[$best] = true; $matched++; }
    }
    $crmOnly = [];
    foreach ($crm as $i => $c) if (!isset($used[$i])) $crmOnly[] = $c;
    return [$matched, $crmOnly, $appOnly];
}

function compare_ops(array $crm, array $cases): array
{
    $r = ['missing' => [], 'close' => [], 'reopen' => [], 'status_other' => [], 'due' => [], 'date' => [], 'crm_only' => [], 'app_only' => [], 'unknown' => [], 'totals' => [], 'matched' => 0, 'same' => 0];
    $seen = [];
    foreach ($cases as $c) {
        $k = crm_key($c['loan_no']); $who = [$c['loan_no'] ?: '(no loan no.)', $c['name']];
        if (!isset($crm[$k])) { $r['unknown'][] = array_merge($who, [$c['status']]); continue; }
        $seen[$k] = true; $l = $crm[$k]; $clean = true;
        $cs = crm_state((string)$l['case_status']); $os = ops_state((string)$c['status']);
        if ($cs === 'open' && $os !== 'open') { $r['reopen'][] = array_merge($who, [$c['status'], $l['case_status']]); $clean = false; }
        elseif (($cs === 'paid' || $cs === 'settled') && $os === 'open') { $r['close'][] = array_merge($who, [$l['case_status']]); $clean = false; }
        elseif ($cs !== 'other' && $os !== $cs && $os !== 'open' && $cs !== 'open') { $r['status_other'][] = array_merge($who, [$c['status'], $l['case_status']]); $clean = false; }
        if ($l['due_amount'] !== null && abs((float)$l['due_amount'] - (float)$c['due_amount']) > 1) { $r['due'][] = array_merge($who, [(float)$c['due_amount'], (float)$l['due_amount']]); $clean = false; }
        if ($l['due_date'] && $c['repay_date'] !== $l['due_date']) { $r['date'][] = array_merge($who, [$c['repay_date'] ?: '—', $l['due_date']]); $clean = false; }
        [$m, $crmOnly, $appOnly] = match_payments($l['payments'] ?? [], $c['payments'] ?? []);
        $r['matched'] += $m;
        foreach ($crmOnly as $p) { $r['crm_only'][] = array_merge($who, [(float)$p['amount'], $p['date'] ?: '—']); $clean = false; }
        foreach ($appOnly as $p) { $r['app_only'][] = array_merge($who, [(float)$p['amount'], $p['date']]); $clean = false; }
        if ($crmOnly || $appOnly) {
            // CRM wins on payments: this is how the loan's paid total would change.
            $list = fn($ps) => implode(', ', array_map(fn($p) => number_format((float)$p['amount'], 0) . ' (' . substr((string)($p['date'] ?? '—'), 5, 5) . ')', $ps)) ?: '—';
            $ok = array_values(array_filter($l['payments'] ?? [], fn($p) => !empty($p['approved'])));
            $no = array_values(array_filter($l['payments'] ?? [], fn($p) => empty($p['approved'])));
            $app = $c['payments'] ?? [];
            $h = (float)array_sum(array_column($app, 'amount')); $t = (float)array_sum(array_column($ok, 'amount'));
            $r['totals'][] = array_merge($who, [$c['status'], (string)$l['case_status'], $h, $t, $t - $h, $list($app), $list($ok), $list($no)]);
        }
        if ($clean) $r['same']++;
    }
    foreach ($crm as $k => $l) if (!isset($seen[$k]) && crm_state((string)$l['case_status']) === 'open') $r['missing'][] = [$l['loan_no'], $l['name'], (string)$l['due_date']];
    return $r;
}

function compare_mailer(array $crm, array $rows): array
{
    $r = ['missing' => [], 'close' => [], 'reopen' => [], 'overdue' => [], 'collected' => [], 'unknown' => []];
    $seen = [];
    foreach ($rows as $b) {
        $k = crm_key($b['loan_no']); $who = [$b['loan_no'], $b['name']];
        if (!isset($crm[$k])) { $r['unknown'][] = array_merge($who, [$b['status']]); continue; }
        $seen[$k] = true; $l = $crm[$k];
        $cs = crm_state((string)$l['case_status']); $ms = mailer_state((string)$b['status']);
        if ($cs === 'open' && $ms !== 'open') $r['reopen'][] = array_merge($who, [$b['status'], $l['case_status']]);
        if (($cs === 'paid' || $cs === 'settled') && $ms === 'open') $r['close'][] = array_merge($who, [$b['status'], $l['case_status']]);
        if ($cs === 'open' && $l['remaining'] !== null && abs(max(0, (float)$l['remaining']) - (float)$b['overdue_amount']) > 1) $r['overdue'][] = array_merge($who, [(float)$b['overdue_amount'], (float)$l['remaining']]);
        if (abs((float)$l['collected'] - (float)$b['total_collected']) > 1) $r['collected'][] = array_merge($who, [(float)$b['total_collected'], (float)$l['collected']]);
    }
    // Mailer is for overdue borrowers, so only loans past their due date count as missing.
    foreach ($crm as $k => $l) if (!isset($seen[$k]) && crm_state((string)$l['case_status']) === 'open' && $l['due_date'] && $l['due_date'] < date('Y-m-d')) $r['missing'][] = [$l['loan_no'], $l['name'], $l['due_date']];
    return $r;
}
