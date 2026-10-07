'use strict';

const assert = require('node:assert/strict');
const calc = require('../../assets/js/online-food-pricing-calc.js');

const targetNet = 30000 + 1500;
const ideal = calc.solvePrice(targetNet, 10, 'LIST', [], 500);
assert.equal(ideal, 35000, 'Rp31,500 target at a 10% fee rounds to Rp35,000');
assert.equal(calc.evaluate(ideal, 10, 'LIST', []).net, 31500);
assert.equal(calc.evaluate(35500, 10, 'LIST', []).net, 31950, 'Grab sample merchant payout matches');
assert.equal(calc.evaluate(35500, 10, 'LIST', [], 10).buyerTotal, 39050, 'buyer-side fee is separate from merchant payout');
assert.equal(calc.roundUp(31500 * 1.12, 500), 35500, '12% markup with Rp500 rounding matches the desired listing price');
assert.equal(calc.solvePrice(10000, 10, 'LIST', [], 500), 11500, 'safe BEP listing price rounds above HPP after commission');
const promoBeforeFee = calc.evaluate(40000, 10, 'LIST', [{ kind: 'PERCENT', value: 20, merchant: 100 }]);
const promoAfterFee = calc.evaluate(40000, 10, 'AFTER_PROMO', [{ kind: 'PERCENT', value: 20, merchant: 100 }]);
assert.equal(promoBeforeFee.net, 28000);
assert.equal(promoAfterFee.net, 28800, 'fee basis changes cash payout when a merchant-funded promo is active');
const merchantPromo30 = [{ kind: 'PERCENT', value: 30, merchant: 100 }];
const promoPrice30 = calc.solvePrice(31500, 10, 'LIST', merchantPromo30, 500);
assert.equal(promoPrice30, 52500, '30% merchant-funded promo plus 10% effective deduction preserves Rp31,500 net');
assert.equal(calc.evaluate(promoPrice30, 10, 'LIST', merchantPromo30).net, 31500);
const promoPrice30AfterFee = calc.solvePrice(31500, 10, 'AFTER_PROMO', merchantPromo30, 500);
assert.equal(promoPrice30AfterFee, 50000, 'fee charged after promo uses the after-discount basis');
assert.equal(calc.evaluate(promoPrice30AfterFee, 10, 'AFTER_PROMO', merchantPromo30).net, 31500);

const stackedPromo = [
  { kind: 'PERCENT', value: 20, merchant: 50 },
  { kind: 'FIXED', value: 2000, merchant: 100 },
];
const promoResult = calc.evaluate(40000, 10, 'AFTER_PROMO', stackedPromo);
assert.equal(promoResult.discount, 10000);
assert.equal(promoResult.merchantDiscount, 6000);
assert.equal(promoResult.net, 40000 - 6000 - 3000);
assert.equal(calc.solvePrice(31500, 100, 'LIST', [], 100), null, 'impossible net target is reported, not shown as a fake finite price');

console.log('PASS: online food pricing calculations');
