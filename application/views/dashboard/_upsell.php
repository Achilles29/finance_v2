<?php if(!empty($upsell_analysis['ready'])):
$upsellRows=array_slice($upsell_analysis['rows'],0,5);
$upsellStates=['READY'=>'Siap ditawarkan','PRODUCE'=>'Perlu produksi','BLOCKED'=>'Terkendala bahan / POS','VERIFY'=>'Perlu verifikasi']; ?>
<section id="dashboard-upsell" class="fd-card" style="margin:0;height:auto;min-width:0;padding:18px;border:1px solid #afc6b8;background:#f2f7f3;color:#243c30">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><div><strong style="color:#194d36;font-size:1.1rem">Fokus Upsell Hari Ini</strong><div style="color:#3f5749;font-size:.8rem">Pemicu hanya Bahan Utama (MAIN) pada resep: stok lama, menumpuk, atau mendekati kedaluwarsa. Target berbagi persediaan.</div><div style="color:#3f5749;font-size:.78rem">Stok saat ini, bukan periode filter KPI. Lot tertutup tidak dihitung; saldo yang belum cocok menahan target.</div></div><a class="btn btn-sm btn-outline-dark" href="<?= site_url('pos/upsell') ?>">Buka Prioritas Upsell &rarr;</a></div>
  <?php if(!$upsellRows): ?><p style="color:#3f5749;margin:0">Belum ada kandidat sesuai aturan dan divisi Anda.</p><?php else: ?>
  <div class="table-responsive"><table class="table mb-0" style="min-width:650px;color:#243c30"><thead><tr><th>Produk / divisi</th><th>Bahan pemicu</th><th>Status</th><th>Target bersama</th></tr></thead><tbody>
  <?php foreach($upsellRows as $r): ?><tr><td><strong><?= html_escape($r['product_name']) ?></strong><div><?= html_escape($r['division'].' / '.$r['scope']) ?></div></td><td><?= html_escape($r['trigger']['name']) ?><div style="font-size:.78rem;color:#41594c"><?= html_escape(implode(' / ',array_slice($r['trigger']['reasons'],0,2))) ?></div></td><td><?= html_escape($upsellStates[$r['state']]) ?></td><td><strong><?= number_format($r['target'],0,',','.') ?></strong></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</section>
<?php endif; ?>
