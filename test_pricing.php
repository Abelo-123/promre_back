<?php
// CLI synthetic tests only; .htaccess denies test_*.php on the web.
require_once __DIR__ . '/helpers/pricing.php';
function check($name, $actual, $expected) {
    if (abs($actual - $expected) > 0.000001) { fwrite(STDERR, "$name expected $expected got $actual\n"); exit(1); }
    echo "$name OK $actual\n";
}
check('0% customer', calculatePrimoraPrice(1, 0)['customer_price'], 1);
$r = calculatePrimoraPrice(1, 100);
check('100% customer', $r['customer_price'], 2);
check('100% reseller deduction', $r['reseller_balance_deduction'], 1);
check('100% withdrawable', $r['withdrawable_customer_payment'], 2);
check('90.909% customer', calculatePrimoraPrice(220, 90.9090909091)['customer_price'], 420);
check('discount 10% of profit', calculatePrimoraPrice(1, 100, 10)['customer_price'], 1.9);
check('discount 100% of profit floor cost', calculatePrimoraPrice(1, 100, 100)['customer_price'], 1);
check('discount amount greater profit floor cost', calculatePrimoraPrice(1, 100, 0, 5)['customer_price'], 1);
check('discount amount less profit', calculatePrimoraPrice(1, 100, 0, 0.25)['customer_price'], 1.75);
check('sell derived 100%', primoraSellMultiplierFromProfitPercent(220, 100), 440);
echo "All pricing tests passed\n";
