import fs from 'node:fs';
import path from 'node:path';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';

// Rebuild anonymized report attachments from the read-only research snapshot.
const source = process.argv[2] || '/var/lib/finance-secrets/repairs';
const output = path.dirname(fileURLToPath(import.meta.url));
const read = name => JSON.parse(fs.readFileSync(path.join(source, name), 'utf8'));
const base = read('analysis-october-2026-source.json');
const derived = read('analysis-october-derived.json');
const raw = read('analysis-october-raw-aggregates.json');
const flows = read('analysis-october-flows.json');
const prices = read('analysis-october-price-matched.json');
const close = (actual, expected, tolerance = 0.1) => assert.ok(Math.abs(actual - expected) <= tolerance, `${actual} != ${expected}`);
const sum = (rows, field) => rows.reduce((total, row) => total + Number(row[field] || 0), 0);

for (const month of ['2026-09', '2026-10']) {
  const prefix = month === '2026-09' ? 'sep' : 'oct';
  close(sum(derived.divisions.filter(row => row.month === month), 'revenue'), base[month].pnl.net_sales);
  close(sum(derived.products, `${prefix}_sales`), base[month].pnl.net_sales);
  close(sum(derived.products, `${prefix}_hpp`), derived.product_reconciliation[month].hpp);
  close(sum(derived.channels.filter(row => row.month === month), 'sales_before_refund'), Number(base[month].pnl.billing) - Number(base[month].pnl.tax));
  for (const domain of ['MATERIAL', 'COMPONENT']) {
    for (const field of ['pos', 'production', 'spoil', 'waste', 'minus', 'process']) {
      close(flows.filter(row => row.month === month && row.domain === domain).reduce((total, row) => total + row.value[field], 0), base[month].shrinkage[domain].totals[field]);
    }
  }
}
close(derived.product_reconciliation['2026-09'].hpp - base['2026-09'].pnl.hpp, 806);
close(derived.product_reconciliation['2026-10'].hpp, base['2026-10'].pnl.hpp);

const counts = {};
function csv(filename, rows) {
  assert.ok(rows.length > 0, `Empty attachment: ${filename}`);
  const columns = Object.keys(rows[0]);
  const cell = value => {
    if (value === null || value === undefined) return '""';
    if (typeof value === 'number') return Number.isFinite(value) ? String(Math.round(value * 1000000) / 1000000) : '""';
    let text = String(value).replace(/[\r\n]+/g, ' ').trim();
    if (/^[=+@-]/.test(text)) text = `'${text}`;
    return `"${text.replace(/"/g, '""')}"`;
  };
  fs.writeFileSync(path.join(output, filename), '\uFEFF' + [columns.map(cell).join(','), ...rows.map(row => columns.map(key => cell(row[key])).join(','))].join('\n') + '\n');
  counts[filename] = rows.length;
}

csv('produk_september_vs_oktober.csv', derived.products);
csv('harga_beli_pembanding.csv', prices.map(row => ({
  produk: row.name, merk: row.brand, vendor: row.vendor, satuan_isi: row.unit,
  qty_sep: row.sep.q, nilai_sep: row.sep.v, harga_unit_sep: row.sep_unit,
  qty_okt: row.oct.q, nilai_okt: row.oct.v, harga_unit_okt: row.oct_unit,
  perubahan_persen: row.pct, dampak_keranjang_okt_rp: row.impact,
})));
csv('aliran_bahan_component.csv', flows.map(row => {
  const flat = { bulan: row.month, domain: row.domain, nama: row.name, divisi: row.division, lokasi: row.location, satuan: row.unit };
  for (const [key, value] of Object.entries(row.qty)) flat[`qty_${key}`] = value;
  for (const [key, value] of Object.entries(row.value)) flat[`rp_${key}`] = value;
  return flat;
}));
csv('efisiensi_divisi.csv', derived.divisions.map(row => {
  const flat = { bulan: row.month, divisi: row.division, lokasi: row.location, omzet: row.revenue, hpp_pos: row.hpp, purchase: row.purchase, sr: row.sr, pengadaan: row.supply, pemakaian_report: row.used, pemakaian_terekonsiliasi: row.usage_reliable ? 'YA' : 'TIDAK', transaksi_tanpa_nilai: row.unvalued };
  for (const domain of ['material', 'component']) {
    for (const key of ['opening', 'incoming', 'outgoing', 'closing', 'plus', 'minus', 'reconciliation_gap']) flat[`${domain}_${key}`] = row[domain]?.[key] ?? null;
  }
  return flat;
}));
csv('kandidat_profil_tanpa_pengeluaran_oktober.csv', derived.slow_stock);
csv('saldo_profil_bulanan.csv', raw.stocks);
csv('penerimaan_pembelian.csv', raw.purchase_receipts);
csv('penjualan_kanal_sebelum_refund.csv', derived.channels);
csv('penjualan_harian_sebelum_refund.csv', derived.daily);

const physical = month => ['MATERIAL', 'COMPONENT'].reduce((total, domain) => total + base[month].shrinkage[domain].totals.spoil + base[month].shrinkage[domain].totals.waste, 0);
close(physical('2026-09'), 2574162.054203817, 0.01);
close(physical('2026-10'), 1940741.304761011, 0.01);
const kpis = ['2026-09', '2026-10'].map(month => {
  const pnl = base[month].pnl;
  const regular = derived.divisions.filter(row => row.month === month && row.location === 'REGULAR');
  return { bulan: month, omzet: pnl.net_sales, omzet_reguler: sum(regular, 'revenue'), omzet_event: pnl.net_sales - sum(regular, 'revenue'), hpp_pos_tercatat: pnl.hpp, margin_kotor_tercatat: pnl.net_sales - pnl.hpp, spoil_waste: physical(month) };
});
csv('kpi_bulanan.csv', kpis);

const bars = kpis.map((row, index) => {
  const y = 100 + index * 135;
  const scale = 700 / 80000000;
  const regular = row.omzet_reguler * scale;
  const event = row.omzet_event * scale;
  return `<text x="30" y="${y + 29}" fill="#172c32" font-size="18">${index === 0 ? 'September' : 'Oktober'}</text><rect x="160" y="${y}" width="${regular}" height="48" rx="3" fill="#167c80"/><rect x="${160 + regular}" y="${y}" width="${event}" height="48" fill="#c57d20"/><text x="160" y="${y + 76}" fill="#172c32" font-size="16">Reguler Rp${(row.omzet_reguler / 1e6).toFixed(2)} jt | Event Rp${(row.omzet_event / 1e6).toFixed(2)} jt | Total Rp${(row.omzet / 1e6).toFixed(2)} jt</text>`;
}).join('');
fs.writeFileSync(path.join(output, 'omzet_reguler_event.svg'), `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 920 420" role="img" aria-labelledby="title desc"><title id="title">Omzet bersih September dan Oktober 2026</title><desc id="desc">Reguler naik dari 66,95 menjadi 70,02 juta rupiah. Event turun dari 12,15 menjadi 1,67 juta rupiah.</desc><rect width="920" height="420" rx="12" fill="#f6f3ed"/><g font-family="sans-serif"><text x="30" y="42" fill="#172c32" font-size="25" font-weight="bold">Reguler tumbuh; event turun</text><text x="30" y="69" fill="#425960" font-size="15">Omzet setelah refund, bukan dana cair bank</text>${bars}<rect x="30" y="371" width="16" height="16" fill="#167c80"/><text x="53" y="385" fill="#172c32" font-size="15">Reguler</text><rect x="150" y="371" width="16" height="16" fill="#c57d20"/><text x="173" y="385" fill="#172c32" font-size="15">Event</text></g></svg>`);
fs.writeFileSync(path.join(output, 'verifikasi.json'), JSON.stringify({ snapshot_utama: base.extracted_at, generated_at: new Date().toISOString(), checks: 'PASS: revenue, product HPP, channel billing, shrinkage buckets, documented September HPP difference', rows: counts }, null, 2) + '\n');
console.log(JSON.stringify({ status: 'PASS', rows: counts }, null, 2));
