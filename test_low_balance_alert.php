<?php
// CLI synthetic tests only; .htaccess denies test_*.php on the web.
require_once __DIR__ . '/helpers/low_balance_alert.php';
function checkLb($name, $actual, $expected) {
    if ($actual !== $expected) { fwrite(STDERR, "$name expected $expected got $actual\n"); exit(1); }
    echo "$name OK\n";
}
$now = 1700000000;
checkLb('cross below 100 alerts', primoraLowBalanceDecision(true, 100, 99.5, [], $now), 'alert');
checkLb('at 100 no alert', primoraLowBalanceDecision(true, 100, 100, [], $now), 'none');
checkLb('already alerted deduped', primoraLowBalanceDecision(true, 100, 50, ['alerted' => true], $now), 'none');
checkLb('rise above resets', primoraLowBalanceDecision(true, 100, 150, ['alerted' => true], $now), 'reset');
checkLb('failed attempt cooldown', primoraLowBalanceDecision(true, 100, 50, ['alerted' => false, 'last_attempt_at' => $now - 60], $now), 'cooldown');
checkLb('cooldown expires retries', primoraLowBalanceDecision(true, 100, 50, ['alerted' => false, 'last_attempt_at' => $now - 3601], $now), 'alert');
checkLb('disabled never alerts', primoraLowBalanceDecision(false, 100, 1, [], $now), 'none');
$msg = primoraLowBalanceMessage('Primora', 42.5, 100);
foreach (['Primora', '42.50 ETB', '100.00 ETB', 'top up'] as $needle) {
    if (strpos($msg, $needle) === false) { fwrite(STDERR, "message missing $needle\n"); exit(1); }
}
echo "message OK\nAll low balance alert tests passed\n";
