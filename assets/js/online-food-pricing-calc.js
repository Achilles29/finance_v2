(function (root, factory) {
  const api = factory();
  if (typeof module === 'object' && module.exports) module.exports = api;
  if (root) root.OnlineFoodPricingCalc = api;
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
  'use strict';

  function evaluate(listPrice, feePercent, feeBasis, promos, buyerFeePercent) {
    let remaining = Math.max(0, Number(listPrice) || 0);
    let merchantDiscount = 0;
    let totalDiscount = 0;
    for (const promo of promos || []) {
      const value = Math.max(0, Number(promo.value) || 0);
      const discount = promo.kind === 'PERCENT'
        ? remaining * Math.min(100, value) / 100
        : Math.min(remaining, value);
      const funded = Math.min(100, Math.max(0, Number(promo.merchant) || 0)) / 100;
      remaining -= discount;
      totalDiscount += discount;
      merchantDiscount += discount * funded;
    }
    const feeBase = feeBasis === 'AFTER_PROMO' ? remaining : Math.max(0, Number(listPrice) || 0);
    const commission = feeBase * Math.min(100, Math.max(0, Number(feePercent) || 0)) / 100;
    return {
      net: Math.max(0, (Number(listPrice) || 0) - merchantDiscount - commission),
      buyerTotal: remaining * (1 + Math.max(0, Number(buyerFeePercent) || 0) / 100),
      discount: totalDiscount,
      merchantDiscount,
      commission,
    };
  }

  function solvePrice(targetNet, feePercent, feeBasis, promos, step) {
    const target = Math.max(0, Number(targetNet) || 0);
    const roundTo = Math.max(1, Number(step) || 1);
    let low = 0;
    let high = Math.max(target * 2, 1000);
    while (evaluate(high, feePercent, feeBasis, promos).net < target && high < 1e12) high *= 2;
    if (evaluate(high, feePercent, feeBasis, promos).net < target) return null;
    for (let i = 0; i < 64; i++) {
      const mid = (low + high) / 2;
      if (evaluate(mid, feePercent, feeBasis, promos).net >= target) high = mid;
      else low = mid;
    }
    return Math.ceil((high - 1e-8) / roundTo) * roundTo;
  }

  function roundUp(value, step) {
    const roundTo = Math.max(1, Number(step) || 1);
    return Math.ceil((Math.max(0, Number(value) || 0) - 1e-8) / roundTo) * roundTo;
  }

  return { evaluate, solvePrice, roundUp };
});
