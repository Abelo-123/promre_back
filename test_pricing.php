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
check('discount 10% off gross', calculatePrimoraPrice(5, 100, 10)['customer_price'], 9);
check('discount 10% profit left', calculatePrimoraPrice(5, 100, 10)['profit_after_discount'], 4);
check('discount 50% off gross floor cost', calculatePrimoraPrice(5, 100, 50)['customer_price'], 5);
check('discount 50% profit zero', calculatePrimoraPrice(5, 100, 50)['profit_after_discount'], 0);
check('discount 60% capped floor cost', calculatePrimoraPrice(5, 100, 60)['customer_price'], 5);
check('discount 60% effective 50', calculatePrimoraPrice(5, 100, 60)['effective_discount_percent'], 50);
check('max discount profit 100', primoraMaxCustomerDiscountPercent(100), 50);
check('profit 20 gross', calculatePrimoraPrice(5, 20, 0)['gross_customer_price'], 6);
check('profit 20 discount 50 capped floor', calculatePrimoraPrice(5, 20, 50)['customer_price'], 5);
check('profit 20 max discount', primoraMaxCustomerDiscountPercent(20), 16.6666666667);
check('profit 20 effective discount', calculatePrimoraPrice(5, 20, 50)['effective_discount_percent'], 16.6666666667);
check('discount 100% floor cost', calculatePrimoraPrice(1, 100, 100)['customer_price'], 1);
check('discount amount greater profit floor cost', calculatePrimoraPrice(1, 100, 0, 5)['customer_price'], 1);
check('discount amount less profit', calculatePrimoraPrice(1, 100, 0, 0.25)['customer_price'], 1.75);
check('sell derived 100%', primoraSellMultiplierFromProfitPercent(220, 100), 440);
echo "All pricing tests passed\n";
