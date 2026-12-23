<?php
// Hostinger cron, every 15 minutes: php /home/<user>/domains/loaninwallet.in/public_html/crm-cron.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/crm_sync.php';
set_setting('crm_cron_seen', now_str());
if (!crm_sync_on()) { echo "CRM sync is off\n"; exit; }
$r = crm_sync_run('cron');
echo date('Y-m-d H:i ') . crm_words($r['detail']) . "\n";
exit($r['ok'] ? 0 : 1);
