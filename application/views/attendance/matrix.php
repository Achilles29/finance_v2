<?php
$filters=$filters??[]; $employees=$employees??[]; $matrix=$matrix??[]; $days=$days??[];
$pg=$pg??['page'=>1,'total_pages'=>1,'per_page'=>25,'total'=>0]; $divisions=$division_options??[];
$query=static function(array $replace=[])use($filters,$pg):string{return http_build_query(array_merge(['month'=>$filters['month']??date('Y-m'),'q'=>$filters['q']??'','division_id'=>$filters['division_id']??'','per_page'=>$pg['per_page']??25,'page'=>$pg['page']??1],$replace));};
$totals=['scheduled'=>0,'H'=>0,'L'=>0,'P'=>0,'T'=>0,'I'=>0,'LIB'=>0]; $dayTotals=array_fill(1,count($days),['H'=>0,'L'=>0,'P'=>0,'T'=>0,'I'=>0,'LIB'=>0]);
foreach($matrix as $employeeDays)foreach($employeeDays as $day){$totals['scheduled']++;foreach($day['codes'] as $code){if(isset($totals[$code]))$totals[$code]++;$num=(int)date('j',strtotime($day['schedule_date']));if(isset($dayTotals[$num][$code]))$dayTotals[$num][$code]++;}}
$monthNumber=(int)substr((string)($filters['month']??date('Y-m')),5,2);
$monthNames=[1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
?>
<style>
  .att-matrix-page{--am-ink:#2b2020;--am-muted:#746566;--am-red:#8c1e32;--am-line:#eadcda;color:var(--am-ink)}
  .att-matrix-hero{position:relative;overflow:hidden;border-radius:22px;padding:25px 28px;color:#fff;background:linear-gradient(115deg,#521826 0%,#842136 58%,#be563b 100%);box-shadow:0 18px 45px #5d1d2b24}
  .att-matrix-hero:after{content:"";position:absolute;width:240px;height:240px;right:-35px;top:-130px;border:1px solid #ffffff2a;border-radius:50%;box-shadow:0 0 0 22px #ffffff0c,0 0 0 48px #ffffff0a}
  .att-matrix-hero p{color:#f8e7e9;margin:7px 0 0;max-width:650px}.att-matrix-eyebrow{font-size:10px;font-weight:800;letter-spacing:.17em;text-transform:uppercase;color:#f2c18a}
  .att-matrix-filter,.att-matrix-board{border:1px solid #eee3df;border-radius:18px;background:#fff;box-shadow:0 8px 25px #3d1d1b0b}
  .att-matrix-filter{padding:16px;margin-top:15px}.att-matrix-filter label{font-size:11px;font-weight:800;letter-spacing:.04em;color:#775f60;margin-bottom:6px}
  .att-matrix-stats{display:grid;grid-template-columns:repeat(6,minmax(95px,1fr));gap:9px;margin:15px 0}
  .att-matrix-stat{padding:12px 14px;border-radius:14px;background:linear-gradient(140deg,#fff,#fff8f3);border:1px solid #f1e3dd;min-height:72px}
  .att-matrix-stat small{display:block;color:#836c68;font-size:10px;font-weight:800;letter-spacing:.07em;text-transform:uppercase}.att-matrix-stat strong{display:block;font-size:21px;line-height:1.2;margin-top:3px}.att-matrix-stat span{font-size:10px;color:#897b79}
  .att-matrix-board{overflow:hidden}.att-matrix-toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:14px 16px;border-bottom:1px solid #f0e7e4}
  .att-matrix-legend{display:flex;flex-wrap:wrap;gap:7px}.att-legend{font-size:11px;color:#695a5a;background:#faf7f5;border:1px solid #eee5e1;border-radius:20px;padding:5px 9px}.att-legend b{color:#5a2632}
  .att-matrix-scroll{height:min(68vh,760px);min-height:340px;overflow:auto;overscroll-behavior:contain;scrollbar-gutter:stable;position:relative}
  table.att-matrix{border-collapse:separate;border-spacing:0;min-width:max-content;width:100%;font-size:12px}
  .att-matrix th,.att-matrix td{border-right:1px solid #eadfdd;border-bottom:1px solid #eadfdd;text-align:center;vertical-align:middle}
  .att-matrix thead th{position:sticky;top:0;z-index:4;height:51px;background:#781c31;color:#fff;font-size:10px;letter-spacing:.04em;font-weight:800}
  .att-matrix th.att-employee-head{left:0;z-index:7;text-align:left;padding:0 15px;min-width:265px;width:265px;background:#642033}
  .att-matrix td.att-employee{position:sticky;left:0;z-index:2;background:#fff;min-width:265px;width:265px;text-align:left;padding:8px 14px;box-shadow:7px 0 10px -11px #34202a}
  .att-matrix tbody tr:nth-child(even) td{background:#f8f5f4}.att-matrix tbody tr:nth-child(even) td.att-employee{background:#f8f5f4}
  .att-matrix tbody tr:hover td{background:#fff5e9}.att-matrix tbody tr:hover td.att-employee{background:#fff5e9}
  .att-employee-name{font-weight:800;font-size:12px;line-height:1.25}.att-employee-meta{font-size:10px;color:#857474;margin-top:3px}
  .att-day-head{min-width:53px;width:53px;padding:4px 2px}.att-day-head small{display:block;font-size:9px;font-weight:500;opacity:.8;margin-top:2px}
  .att-matrix td.att-day-cell{padding:0;height:48px;min-width:53px;width:53px}
  .att-cell-button{width:100%;height:47px;border:0;background:transparent;color:#6b5556;font-size:11px;font-weight:800;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:2px;white-space:nowrap}
  .att-cell-button:hover{background:#fff0d5;color:#6c172b}.att-cell-button.is-request{background:#e9f4f1;color:#135b50;box-shadow:inset 0 0 0 1px #a8d5ca}.att-cell-button.is-request:hover{background:#d9eee8}
  .att-cell-button.is-missing{color:#a12239;background:#fff0ef}.att-cell-button.is-leave{color:#725994;background:#f2eef9}.att-cell-button.is-holiday{color:#8b6531;background:#fff7e4}.att-cell-button.is-off{color:#746566;background:#eee9e7;font-size:10px}
  .att-cell-empty{color:#c2b9b8;font-size:12px}.att-matrix tfoot td{position:sticky;bottom:0;z-index:3;height:37px;background:#f1e8e5;color:#5d4849;font-size:9px;font-weight:700;border-top:1px solid #d9c7c4}
  .att-matrix tfoot td.att-employee{left:0;z-index:6;text-align:left;padding-left:14px;background:#eadbd8}
  .att-matrix-empty{text-align:center;padding:56px 18px;color:#78696a}.att-matrix-pagination{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:12px 16px;flex-wrap:wrap}
  .att-detail-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.att-detail-item{padding:11px 12px;border-radius:12px;background:#faf6f4;border:1px solid #f0e6e2}.att-detail-item small{display:block;color:#857476;font-size:10px;text-transform:uppercase;font-weight:800;letter-spacing:.06em}.att-detail-item strong{display:block;margin-top:4px;font-size:14px;word-break:break-word}.att-detail-wide{grid-column:1/-1}
  @media(max-width:850px){.att-matrix-stats{grid-template-columns:repeat(3,minmax(90px,1fr))}.att-matrix-hero{padding:21px}.att-matrix-scroll{height:65vh}.att-matrix-toolbar{align-items:flex-start;flex-direction:column}}
  @media(max-width:520px){.att-matrix-stats{grid-template-columns:repeat(2,minmax(90px,1fr))}.att-matrix-filter{padding:12px}.att-matrix-hero h3{font-size:21px}.att-detail-grid{grid-template-columns:1fr}.att-detail-wide{grid-column:auto}.att-matrix th.att-employee-head,.att-matrix td.att-employee{min-width:220px;width:220px}}
</style>

<div class="att-matrix-page">
  <section class="att-matrix-hero">
    <div class="att-matrix-eyebrow">People Operations · Attendance</div>
    <h3 class="text-white mb-0 mt-2">Rekap Kehadiran</h3>
    <p>Jejak absensi satu bulan, per pegawai. Pilih satu tanggal untuk membuka waktu masuk/pulang, status pengajuan, dan estimasi payroll hari itu.</p>
  </section>

  <form class="att-matrix-filter" method="get" action="<?= site_url('attendance/recap') ?>">
    <div class="row g-2 align-items-end">
      <div class="col-6 col-md-2"><label for="att-month">Bulan</label><input class="form-control" type="month" id="att-month" name="month" value="<?= html_escape((string)($filters['month']??date('Y-m'))) ?>"></div>
      <div class="col-12 col-md-4"><label for="att-q">Cari pegawai</label><input class="form-control" type="search" id="att-q" name="q" value="<?= html_escape((string)($filters['q']??'')) ?>" placeholder="Nama, NIK, divisi, jabatan"></div>
      <div class="col-8 col-md-3"><label for="att-division">Divisi</label><select class="form-select" id="att-division" name="division_id"><option value="">Semua divisi</option><?php foreach($divisions as $division): ?><option value="<?= (int)$division['value'] ?>" <?= (int)($filters['division_id']??0)===(int)$division['value']?'selected':'' ?>><?= html_escape((string)$division['label']) ?></option><?php endforeach ?></select></div>
      <div class="col-4 col-md-1"><label for="att-size">Baris</label><select class="form-select" id="att-size" name="per_page"><?php foreach([10,25,50,100] as $size): ?><option value="<?= $size ?>" <?= (int)$pg['per_page']===$size?'selected':'' ?>><?= $size ?></option><?php endforeach ?></select></div>
      <div class="col-12 col-md-2 d-flex gap-2"><button class="btn btn-primary flex-grow-1" type="submit"><i class="ri ri-equalizer-line me-1"></i>Terapkan</button><a class="btn btn-outline-secondary" href="<?= site_url('attendance/recap') ?>">Reset</a></div>
    </div>
  </form>

  <section class="att-matrix-stats" aria-label="Ringkasan halaman">
    <div class="att-matrix-stat"><small>Pegawai aktif</small><strong><?= number_format((int)$pg['total']) ?></strong><span>sesuai filter</span></div>
    <div class="att-matrix-stat"><small>Jadwal di halaman</small><strong><?= number_format($totals['scheduled']) ?></strong><span>hari terjadwal</span></div>
    <div class="att-matrix-stat"><small>Hadir lengkap</small><strong><?= number_format($totals['H']) ?></strong><span>H</span></div>
    <div class="att-matrix-stat"><small>Terlambat</small><strong><?= number_format($totals['L']) ?></strong><span>L · dapat bersamaan dengan H/T</span></div>
    <div class="att-matrix-stat"><small>Pulang cepat</small><strong><?= number_format($totals['P']) ?></strong><span>P · dapat bersamaan dengan H/T</span></div>
    <div class="att-matrix-stat"><small>Belum lengkap</small><strong><?= number_format($totals['T']) ?></strong><span>T · masuk/pulang belum lengkap</span></div>
  </section>

  <section class="att-matrix-board">
    <div class="att-matrix-toolbar">
      <div><strong><?= html_escape(($monthNames[$monthNumber]??''). ' '.substr((string)($filters['month']??date('Y-m')),0,4)) ?></strong><div class="small text-muted">Klik sel pada tanggal terjadwal untuk melihat detail.</div></div>
      <div class="att-matrix-legend" aria-label="Legenda"><span class="att-legend"><b>H</b> hadir lengkap</span><span class="att-legend"><b>L</b> terlambat</span><span class="att-legend"><b>P</b> pulang cepat</span><span class="att-legend"><b>T</b> masuk/pulang belum lengkap</span><span class="att-legend" style="background:#e9f4f1;border-color:#a8d5ca"><b>Hijau</b> dari pengajuan disetujui</span><span class="att-legend"><b>I</b> izin/sakit tanpa kehadiran lengkap</span><span class="att-legend"><b>OFF</b> jadwal libur</span></div>
    </div>
    <div class="att-matrix-scroll" role="region" aria-label="Matriks absensi, geser untuk melihat seluruh tanggal" tabindex="0">
      <table class="att-matrix">
        <thead><tr><th class="att-employee-head">PEGAWAI · DIVISI</th><?php foreach($days as $day): $date=sprintf('%s-%02d',$filters['month'],$day); ?><th class="att-day-head"><span><?= $day ?></span><small><?= strtoupper(date('D',strtotime($date))) ?></small></th><?php endforeach ?></tr></thead>
        <tbody>
        <?php if(!$employees): ?><tr><td colspan="<?= count($days)+1 ?>" class="att-matrix-empty">Tidak ada pegawai aktif yang cocok dengan filter.</td></tr>
        <?php else: foreach($employees as $employee): $employeeId=(int)$employee['employee_id']; ?><tr>
          <td class="att-employee"><div class="att-employee-name"><?= html_escape((string)$employee['employee_name']) ?></div><div class="att-employee-meta"><?= html_escape((string)$employee['employee_code']) ?><?= !empty($employee['division_name'])?' · '.html_escape((string)$employee['division_name']):'' ?></div></td>
          <?php foreach($days as $day): $date=sprintf('%s-%02d',$filters['month'],$day); $item=$matrix[$employeeId][$date]??null; ?>
            <td class="att-day-cell"><?php if(!$item): ?><span class="att-cell-empty" aria-label="Tidak ada jadwal">·</span><?php else: $codes=$item['codes']; $codeText=implode(',',$codes); $cellClass=''; if(in_array('OFF',$codes,true))$cellClass='is-off';elseif(!empty($item['from_request']))$cellClass='is-request';elseif(in_array('T',$codes,true))$cellClass='is-missing';elseif(in_array('I',$codes,true))$cellClass='is-leave';elseif(in_array('LIB',$codes,true))$cellClass='is-holiday'; ?>
              <?php if(!empty($item['is_unscheduled_off'])): ?><span class="att-cell-button <?= $cellClass ?>" aria-label="<?= html_escape((string)$employee['employee_name'].' '.$date.' OFF') ?>">OFF</span><?php else: ?><button type="button" class="att-cell-button <?= $cellClass ?>" data-detail-url="<?= site_url('attendance/recap/detail/'.$employeeId.'?date='.$date) ?>" aria-label="<?= html_escape((string)$employee['employee_name'].' '.$date.' '.$codeText) ?>" title="<?= html_escape($codeText.(!empty($item['from_request'])?' · Pengajuan disetujui':'')) ?>"><?= html_escape($codeText) ?></button><?php endif ?>
            <?php endif ?></td>
          <?php endforeach ?>
        </tr><?php endforeach; endif ?>
        </tbody>
        <tfoot><tr><td class="att-employee">RINGKASAN HALAMAN</td><?php foreach($days as $day): $counts=$dayTotals[$day]??[]; $parts=[];foreach(['H','L','P','T'] as $key)if(!empty($counts[$key]))$parts[]=$key.':'.$counts[$key]; ?><td><?= $parts?html_escape(implode(' ',$parts)):'·' ?></td><?php endforeach ?></tr></tfoot>
      </table>
    </div>
    <div class="att-matrix-pagination"><small class="text-muted">Menampilkan <?= $pg['total']?number_format(($pg['page']-1)*$pg['per_page']+1):0 ?>–<?= number_format(min($pg['page']*$pg['per_page'],$pg['total'])) ?> dari <?= number_format((int)$pg['total']) ?> pegawai aktif</small>
      <nav class="d-flex align-items-center gap-1" aria-label="Pagination">
        <?php $prev=max(1,(int)$pg['page']-1);$next=min((int)$pg['total_pages'],(int)$pg['page']+1); ?>
        <a class="btn btn-sm btn-outline-secondary <?= $pg['page']<=1?'disabled':'' ?>" href="<?= $pg['page']<=1?'#':site_url('attendance/recap?'.$query(['page'=>$prev])) ?>" aria-label="Halaman sebelumnya">‹</a>
        <span class="small px-2">Halaman <?= (int)$pg['page'] ?> / <?= (int)$pg['total_pages'] ?></span>
        <a class="btn btn-sm btn-outline-secondary <?= $pg['page']>=$pg['total_pages']?'disabled':'' ?>" href="<?= $pg['page']>=$pg['total_pages']?'#':site_url('attendance/recap?'.$query(['page'=>$next])) ?>" aria-label="Halaman berikutnya">›</a>
      </nav>
    </div>
  </section>
</div>

<div class="modal fade" id="attendanceMatrixDetail" tabindex="-1" aria-labelledby="attendanceMatrixDetailTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content border-0 shadow-lg" style="border-radius:20px;overflow:hidden">
    <div class="modal-header text-white" style="background:linear-gradient(110deg,#672033,#a5373d)"><div><div class="small text-white-50">ATTENDANCE DETAIL</div><h5 class="modal-title text-white mb-0" id="attendanceMatrixDetailTitle">Rincian kehadiran</h5></div><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body"><div id="att-detail-loading" class="text-center py-5"><span class="spinner-border spinner-border-sm text-primary me-2"></span>Memuat detail kehadiran…</div><div id="att-detail-error" class="alert alert-danger d-none"></div><div id="att-detail-content" class="d-none"><div class="att-detail-grid" id="att-detail-grid"></div><div class="mt-3" id="att-detail-request-wrap"></div></div></div>
  </div></div>
</div>
<script>
(() => {
  const modalEl=document.getElementById('attendanceMatrixDetail');
  if(!modalEl) return;
  // Keep fixed-position modal outside layout stacking/overflow contexts.
  document.body.appendChild(modalEl);
  const initialize=()=>{
  if(!window.bootstrap?.Modal) return;
  const modal=bootstrap.Modal.getOrCreateInstance(modalEl),loading=document.getElementById('att-detail-loading'),errorEl=document.getElementById('att-detail-error'),content=document.getElementById('att-detail-content'),grid=document.getElementById('att-detail-grid'),requestWrap=document.getElementById('att-detail-request-wrap');
  const esc=value=>String(value??'').replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch]));
  const time=value=>{if(!value)return '—';const d=new Date(String(value).replace(' ','T'));return Number.isNaN(d.getTime())?String(value):d.toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit'});};
  const money=value=>new Intl.NumberFormat('id-ID',{style:'currency',currency:'IDR',maximumFractionDigits:0}).format(Number(value||0));
  const mins=value=>{const n=Number(value||0);return n>0?`${Math.floor(n/60)}j ${n%60}m`: 'Tidak ada';};
  const item=(label,value,wide=false)=>`<div class="att-detail-item${wide?' att-detail-wide':''}"><small>${esc(label)}</small><strong>${esc(value||'—')}</strong></div>`;
  document.addEventListener('click',async event=>{
    const button=event.target.closest('.att-cell-button[data-detail-url]');if(!button)return;
    loading.classList.remove('d-none');errorEl.classList.add('d-none');content.classList.add('d-none');grid.innerHTML='';requestWrap.innerHTML='';modal.show();
    try{
      const response=await fetch(button.dataset.detailUrl,{headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});const payload=await response.json();if(!response.ok||!payload.ok)throw new Error(payload.message||'Detail tidak dapat dimuat.');
      const d=payload.data,p=d.payroll_estimate,req=d.requests||[],ot=d.overtime_entries||[];const status=String(d.attendance_status||'Belum ada catatan').replaceAll('_',' ');
      document.getElementById('attendanceMatrixDetailTitle').textContent=`${d.employee_name} · ${new Date(`${d.schedule_date}T00:00:00`).toLocaleDateString('id-ID',{day:'2-digit',month:'long',year:'numeric'})}`;
      grid.innerHTML=[item('Divisi / jabatan',[d.division_name,d.position_name].filter(Boolean).join(' · '),true),item('Shift',`${d.shift_code||'—'} · ${d.shift_name||''}`),item('Jadwal',`${d.start_time||'—'} – ${d.end_time||'—'}${Number(d.is_overnight)?' (lintas hari)':''}`),item('Status absensi',status),item('Jam masuk',time(d.checkin_at)),item('Jam pulang',time(d.checkout_at)),item('Keterlambatan',mins(d.late_minutes)),item('Pulang cepat',mins(d.early_leave_minutes)),item('Durasi kerja',mins(d.work_minutes)),item('Lembur tercatat',`${mins(d.overtime_minutes)} · ${money(d.overtime_pay)}`),item('Estimasi gaji hari itu',p?money(p.day_total):'Belum ada kalkulasi payroll',true),item('Rincian gaji',p?`Bruto ${money(p.gross_amount)} · Potongan terlambat ${money(p.late_deduction)} · Alpha ${money(p.alpha_deduction)} · Tambahan ${money(p.manual_addition_amount)} · Potongan ${money(p.manual_deduction_amount)}`:'Nilai muncul setelah data payroll harian tersedia.',true),item('Sumber absensi',d.source_type==='PENDING_APPROVAL'?'Pengajuan disetujui':(d.source_type||'Belum ada catatan'),true),item('Catatan',d.remarks||d.schedule_notes||'—',true)].join('');
      if(req.length){requestWrap.innerHTML=`<div class="border rounded-3 p-3"><div class="fw-bold mb-2">Pengajuan yang disetujui</div>${req.map(r=>`<div class="small border-top py-2"><strong>${esc(String(r.request_type||'').replaceAll('_',' '))}</strong> · ${esc(r.approved_at||'')}<div>${esc(r.reason||r.approval_notes||'Tanpa catatan')}</div></div>`).join('')}</div>`;}
      if(ot.length){requestWrap.innerHTML+=`<div class="border rounded-3 p-3 mt-2"><div class="fw-bold mb-2">Rincian lembur disetujui</div>${ot.map(o=>`<div class="small border-top py-2">${esc(time(o.start_at))}–${esc(time(o.end_at))} · ${esc(o.overtime_hours)} jam · ${esc(money(o.total_overtime_pay))}${o.notes?`<div>${esc(o.notes)}</div>`:''}</div>`).join('')}</div>`;}
      loading.classList.add('d-none');content.classList.remove('d-none');
    }catch(err){loading.classList.add('d-none');errorEl.textContent=err.message||'Terjadi kesalahan saat memuat detail.';errorEl.classList.remove('d-none');}
  });
  };
  if(window.bootstrap?.Modal) initialize();
  else window.addEventListener('load',initialize,{once:true});
})();
</script>
