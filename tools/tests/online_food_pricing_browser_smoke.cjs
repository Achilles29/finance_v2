'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const puppeteer = require(require.resolve('puppeteer-core', { paths: [root + '/../wa-bot', root + '/wa-engine'] }));

// Execute the actual PHP view and its scripts with fixtures, without a database or login.
const html = execFileSync('php', ['-r', `
function html_escape($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function site_url($path) { return 'https://pricing.test/' . $path; }
function base_url($path) { return site_url($path); }
$view = new class {
    public $session;
    public function render() {
        $this->session = new class { public function flashdata($key) { return null; } };
        $list = ['rows' => [
            ['id' => 1, 'product_name' => 'Latte fixture', 'division_name' => 'BAR',
             'selling_price' => 30000, 'hpp_live_total' => 8000, 'hpp_live_complete' => 1,
             'hpp_live_source' => 'LIVE', 'packaging' => [
                 ['id' => 10, 'name' => 'Cup ice take away', 'price' => 1500, 'cost' => 500]
             ]],
            ['id' => 2, 'product_name' => 'Meal fixture', 'division_name' => 'KITCHEN',
             'selling_price' => 20000, 'hpp_live_total' => 5000, 'hpp_live_complete' => 1,
             'hpp_live_source' => 'LIVE', 'packaging' => []]
        ]];
        foreach (['default', 'promo', 'safe'] as $tab) {
            $platform_settings[$tab] = [
                'grab' => ['fee' => 10, 'markup' => 12, 'fee_basis' => 'LIST'],
                'shopee' => ['fee' => 25, 'markup' => 34, 'fee_basis' => 'LIST'],
                'gofood' => ['fee' => 20, 'markup' => 25, 'fee_basis' => 'LIST']
            ];
        }
        include 'application/views/pos/online_food_pricing.php';
    }
};
$view->render();
`], { cwd: root, encoding: 'utf8' });

(async () => {
  const browser = await puppeteer.launch({
    executablePath: process.env.CHROME_BIN || '/root/.cache/puppeteer/chrome/linux-144.0.7559.96/chrome-linux64/chrome',
    headless: true, args: ['--no-sandbox'],
  });
  try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.setRequestInterception(true);
    page.on('request', request => {
      const url = new URL(request.url());
      if (url.origin === 'https://pricing.test' && url.pathname === '/') {
        return request.respond({ status: 200, contentType: 'text/html', body: html });
      }
      if (url.origin === 'https://pricing.test' && url.pathname === '/assets/js/online-food-pricing-calc.js') {
        return request.respond({ status: 200, contentType: 'application/javascript', body: fs.readFileSync(root + url.pathname, 'utf8') });
      }
      return request.abort();
    });
    await page.goto('https://pricing.test/', { waitUntil: 'load' });
    assert.deepEqual(errors, [], 'initial page render must not throw JavaScript errors');

    const cell = (mode, key = 'grab') => `.ofp-pane[data-pane="${mode}"] tr[data-product-id="1"] [data-platform-cell="${key}"]`;
    const numberAt = selector => page.$eval(selector, node => Number(node.textContent.replace(/[^0-9]/g, '')));
    const click = selector => page.$eval(selector, node => node.click());
    const input = (selector, value) => page.$eval(selector, (node, next) => {
      node.value = next;
      node.dispatchEvent(new Event('input', { bubbles: true }));
    }, value);
    const prices = await page.$$eval('[data-list-price]', nodes => nodes.map(node => node.textContent));
    assert.equal(prices.length, 18, 'both products render all three providers in all three tabs');
    assert(prices.every(value => /^Rp\s/.test(value)), 'every price must be populated on initial load');
    assert.equal(await numberAt(cell('default') + ' [data-list-price]'), 35500);
    assert.equal(await numberAt(cell('default') + ' [data-cash]'), 31950);
    assert.equal(await numberAt(cell('safe') + ' [data-list-price]'), 9500);
    assert.equal(await page.$('#markup_default_shopee'), null, 'Shopee markup is calculated automatically');
    assert.equal(await page.$('#basis_promo_shopee'), null, 'Shopee uses the selling price as its deduction basis');
    assert.equal(await numberAt(cell('default', 'shopee') + ' [data-list-price]'), 42000);
    assert.equal(await numberAt(cell('default', 'shopee') + ' [data-cash]'), 31500);
    assert.equal(await numberAt(cell('promo', 'shopee') + ' [data-list-price]'), 42000, 'empty promo uses the same reverse calculation');
    assert.equal(await numberAt(cell('safe', 'shopee') + ' [data-list-price]'), 11500);
    assert.equal(await numberAt(cell('safe', 'shopee') + ' [data-cash]'), 8625);
    await input('#fee_default_shopee', 35);
    assert.equal(await numberAt(cell('default', 'shopee') + ' [data-list-price]'), 48500);
    assert.equal(await numberAt(cell('default', 'shopee') + ' [data-cash]'), 31525);
    assert.equal(await numberAt(cell('promo', 'shopee') + ' [data-list-price]'), 42000, 'each tab retains its own deduction');
    await input('#fee_default_shopee', 100);
    assert.match(await page.$eval(cell('default', 'shopee') + ' [data-list-price]', node => node.textContent), /Target cair tidak tercapai/);
    await input('#fee_default_shopee', 25);

    await input('#markup_default_grab', 20);
    assert.equal(await numberAt(cell('default') + ' [data-list-price]'), 38000);
    await click('[data-pane="default"] [data-ofp-recalculate]');
    assert.match(await page.$eval('[data-pane="default"] [data-ofp-recalc-status]', node => node.textContent), /Selesai: 2 produk/);

    await click('[data-tab="promo"]');
    await click('#ofp_add_promo');
    await input('.ofp-promo-row [data-value]', 30);
    assert.equal(await numberAt(cell('promo') + ' [data-list-price]'), 52500);
    assert.equal(await numberAt(cell('promo') + ' [data-cash]'), 31500);
    assert.equal(await numberAt(cell('promo', 'shopee') + ' [data-list-price]'), 70000);
    assert.equal(await numberAt(cell('promo', 'shopee') + ' [data-cash]'), 31500, '30% merchant promo plus 25% combined deduction is charged once');
    await page.select('#basis_promo_grab', 'AFTER_PROMO');
    assert.equal(await numberAt(cell('promo') + ' [data-list-price]'), 50000);
    assert.equal(await numberAt(cell('promo') + ' [data-cash]'), 31500);
    await click('.ofp-promo-row button');
    assert.equal(await numberAt(cell('promo', 'shopee') + ' [data-list-price]'), 42000);

    await page.select('[data-pane="default"] tr[data-product-id="1"] [data-pack-select]', '');
    assert.equal(await numberAt(cell('default') + ' [data-list-price]'), 36000);
    assert.equal(await numberAt(cell('safe') + ' [data-list-price]'), 9000);
    assert.deepEqual(await page.$$eval('tr[data-product-id="1"] [data-pack-select]', nodes => nodes.map(node => node.value)), ['', '', '']);
    await page.reload({ waitUntil: 'load' });
    assert.equal(await numberAt(cell('default') + ' [data-list-price]'), 35500, 'prices also populate after reload');
    assert.deepEqual(errors, [], 'all tested interactions must complete without runtime errors');
    console.log('PASS: actual pricing view in Chromium: all tabs/providers, initial render, recalculation, promo, packaging and reload. No database writes.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
