<?php
// Percent-first price calculation. Discount percent is percent of the
// profit portion only (10% discount on 1 ETB profit = 0.10 ETB off), capped
// at profit: final price floors at base cost and profit floors at 0.
// Reseller balance deduction is always base_cost, never the customer price.
function calculatePrimoraPrice($baseCost, $profitPercent, $discountPercent = 0, $discountAmount = null) {
    $baseCost = max(0.0, (float)$baseCost);
    $profitPercent = max(0.0, min(1000.0, (float)$profitPercent));
    $profit = $baseCost * $profitPercent / 100;
    $gross = $baseCost + $profit;
    $requestedDiscount = $discountAmount !== null
        ? max(0.0, (float)$discountAmount)
        : $profit * max(0.0, min(100.0, (float)$discountPercent)) / 100;
    $discount = min($requestedDiscount, $profit);
    $final = max($baseCost, $gross - $discount);
    return [
        'base_cost' => $baseCost,
        'profit_percent' => $profitPercent,
        'profit_before_discount' => $profit,
        'gross_customer_price' => $gross,
        'discount_requested' => $requestedDiscount,
        'discount_amount' => $discount,
        'customer_price' => $final,
        'profit_after_discount' => max(0.0, $final - $baseCost),
        'reseller_balance_deduction' => $baseCost,
        'withdrawable_customer_payment' => $final,
    ];
}

function primoraSellMultiplierFromProfitPercent($baseMultiplier, $profitPercent) {
    $baseMultiplier = is_numeric($baseMultiplier) && (float)$baseMultiplier > 0 ? (float)$baseMultiplier : 220.0;
    $profitPercent = max(0.0, min(1000.0, (float)$profitPercent));
    return $baseMultiplier * (1 + $profitPercent / 100);
}
