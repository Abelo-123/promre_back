<?php
// Percent-first price calculation.
// Profit % is added to base cost to make the gross customer price.
// Discount % is a real percent off that gross customer price, capped at
// the profit amount: final price floors at base cost and profit floors
// at 0. Example: base 5, profit 100%, gross 10, discount 50% -> final 5.
// Reseller balance deduction is always base_cost, never customer price.
function primoraMaxCustomerDiscountPercent($profitPercent) {
    $profitPercent = max(0.0, min(1000.0, (float)$profitPercent));
    return $profitPercent > 0 ? ($profitPercent / (100 + $profitPercent)) * 100 : 0.0;
}

function primoraEffectiveCustomerDiscountPercent($profitPercent, $discountPercent) {
    $requested = max(0.0, min(100.0, (float)$discountPercent));
    return min($requested, primoraMaxCustomerDiscountPercent($profitPercent));
}

function calculatePrimoraPrice($baseCost, $profitPercent, $discountPercent = 0, $discountAmount = null) {
    $baseCost = max(0.0, (float)$baseCost);
    $profitPercent = max(0.0, min(1000.0, (float)$profitPercent));
    $requestedDiscountPercent = max(0.0, min(100.0, (float)$discountPercent));
    $profit = $baseCost * $profitPercent / 100;
    $gross = $baseCost + $profit;
    $requestedDiscount = $discountAmount !== null
        ? max(0.0, (float)$discountAmount)
        : $gross * $requestedDiscountPercent / 100;
    $discount = min($requestedDiscount, $profit);
    $final = max($baseCost, $gross - $discount);
    $effectiveDiscountPercent = $gross > 0 ? ($discount / $gross) * 100 : 0.0;
    return [
        'base_cost' => $baseCost,
        'profit_percent' => $profitPercent,
        'profit_before_discount' => $profit,
        'gross_customer_price' => $gross,
        'discount_percent' => $requestedDiscountPercent,
        'effective_discount_percent' => $effectiveDiscountPercent,
        'max_discount_percent' => primoraMaxCustomerDiscountPercent($profitPercent),
        'discount_capped' => $requestedDiscount > $discount + 0.000000001,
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
