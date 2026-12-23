<?php
require __DIR__ . '/inc/boot.php';
$u = need_login();
$acc = access_for($u);
$roleLabel = fn(string $r) => ucfirst(str_replace('_', ' ', $r));
page_head('Apps', $u, array_filter($acc, fn($a) => sees_stats($u, $a)) ? 'Numbers on the tiles are for today and refresh every minute' : 'Choose an app to open');
if ((int)$u['is_owner']) { require __DIR__ . '/inc/crm_sync.php'; if ($w = crm_warning()) echo '<div class="msg err" role="alert">' . icon('alert') . '<span>' . esc($w) . ' <a href="' . esc(url('crm-sync.php')) . '">Open CRM sync</a></span></div>'; }
if (!$acc) echo '<div class="card empty">You do not have access to any app yet. Ask Ankur to give you access.</div>';
echo '<div class="grid">';
foreach ($acc as $k => $a) {
    $app = apps()[$k];
    echo '<a class="card tile" href="' . esc(url('go.php?app=' . $k)) . '"><div class="thead"><div class="tico">' . icon($app['icon'], 20) . '</div>'
       . '<div><div class="tname">' . esc($app['name']) . '</div><div class="tdesc">' . esc($app['desc']) . '</div></div><span class="go">' . icon('arrow', 18) . '</span></div>'
       . (sees_stats($u, $a) ? '<div class="stats" data-app="' . esc($k) . '"><span class="skel lg"></span><span class="skel row"></span><span class="skel row s"></span><span class="skel row"></span></div>' : '')
       . '<div class="tfoot"><span class="role">' . esc($roleLabel($a['role'])) . '</span>' . (sees_stats($u, $a) ? '<span class="live off" data-live="' . esc($k) . '">Loading</span>' : '<span>Open ' . esc($app['name']) . '</span>') . '</div></a>';
}
echo '</div>';
?>
<script>
// Each app returns short text chips like "Collected today ₹4,12,300". Split the number from the words so it can be set as a figure.
function split(t){
  const m = t.match(/(₹\s?[\d,.]+|\d[\d,.:]*%?)/);
  if (!m) return {v: '', l: t};
  const l = (t.slice(0, m.index) + ' ' + t.slice(m.index + m[0].length)).replace(/\s+/g, ' ').trim();
  return {v: m[1].replace(/\s/g, ''), l: l.charAt(0).toUpperCase() + l.slice(1)};
}
function line(cls, v, l, tone){
  const d = document.createElement('div'); d.className = cls;
  const a = document.createElement('span'), b = document.createElement('span');
  if (cls === 'big') { a.className = 'v ' + tone; a.textContent = v; b.className = 'l'; b.textContent = l; d.append(a, b); }
  else { b.className = 'l'; b.textContent = l; a.className = 'v ' + tone; a.textContent = v; d.append(b, a); }
  return d;
}
function empty(el, text){
  el.innerHTML = ''; const d = document.createElement('div'); d.className = 'stat-empty'; d.textContent = text; el.appendChild(d);
  const f = document.querySelector('[data-live="' + el.dataset.app + '"]'); if (f) { f.className = 'live off'; f.textContent = 'Not available'; }
}
fetch(<?= json_encode(url('summary.php')) ?>, {credentials: 'same-origin'}).then(r => r.json()).then(j => {
  document.querySelectorAll('.stats').forEach(el => {
    const s = (j.apps || {})[el.dataset.app];
    if (!s || !s.chips || !s.chips.length) return empty(el, 'No numbers right now');
    el.innerHTML = '';
    s.chips.forEach((c, i) => {
      const p = split(c.text);
      if (!p.v) { const d = document.createElement('div'); d.className = 'srow'; d.innerHTML = '<span class="l"></span>'; d.firstChild.textContent = c.text; el.appendChild(d); return; }
      el.appendChild(line(i === 0 ? 'big' : 'srow', p.v, p.l, c.tone || ''));
    });
    const f = document.querySelector('[data-live="' + el.dataset.app + '"]'); if (f) { f.className = 'live'; f.textContent = 'Live today'; }
  });
}).catch(() => document.querySelectorAll('.stats').forEach(el => empty(el, 'No numbers right now')));
</script>
<?php page_foot($u);
