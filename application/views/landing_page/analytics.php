<?php
$fmt=static fn($n)=>number_format((float)$n,0,',','.');
$esc=static fn($s)=>html_escape((string)$s);
$labels=['landing'=>'Landing Page','core'=>'Core / Finance','member'=>'Member'];
$tabs=['overview'=>'Ringkasan','pages'=>'Halaman','audience'=>'Audiens'];
if($site==='landing')$tabs['shop']='Roastery & belanja';
if($site==='member')$tabs['shop']='Aktivitas belanja';
if($canIdentity)$tabs['identity']='Identitas';
$link=static fn($s,$t)=>site_url('landing-page/analytics').'?'.http_build_query(['site'=>$s,'days'=>$range,'tab'=>$t]);
$pages=$groups['page']??[];$events=$groups['event']??[];
$delta=$previous>0&&$previousDays===$range?100*($current-$previous)/$previous:null;
$chartSeries=$chartSeries??$series;
$points=[];$chartDots=[];$i=0;$peak=max(1,...array_values($chartSeries));
foreach($chartSeries as $label=>$v){
    $x=count($chartSeries)===1?450:($i*860/max(1,count($chartSeries)-1))+20;
    $y=170-150*$v/$peak;
    $points[]=$x.','.$y;
    $chartDots[]=['x'=>$x,'y'=>$y,'label'=>$label,'value'=>$fmt($v)];
    $i++;
}
$line=implode(' ',$points);
$eventLabels=['roastery_product'=>'Pilih produk','roastery_add'=>'Tambah keranjang','roastery_checkout'=>'Buka checkout','roastery_payment'=>'Klik pembayaran','home_roastery'=>'Ke Roastery','home_order'=>'Pesan coffee shop','home_member'=>'Ke Member','home_whatsapp'=>'Hubungi WhatsApp'];
$bars=static function(array $rows)use($esc,$fmt){$max=max(1,...array_values($rows?:[0]));foreach($rows as $name=>$v){?><div class="wa-bar"><div><span><?=$esc($name)?></span><strong><?=$fmt($v)?></strong></div><div class="wa-track"><div style="width:<?=100*$v/$max?>%"></div></div></div><?php }if(!$rows):?><p class="wa-muted">Belum ada data pada periode ini.</p><?php endif;};
?>
<style>
.wa-stat{color:#203d39;--ink:#203d39;--paper:#fcf9f3}.wa-hero{background:linear-gradient(115deg,#193d39,#315c49);color:#fff;border-radius:15px;padding:19px 23px;display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap}.wa-hero h2{color:#fff!important;margin:4px 0;font-weight:750}.wa-hero p{color:#f0f5ee!important;margin:0}.wa-kicker{font-size:11px;letter-spacing:.16em;font-weight:700;text-transform:uppercase}.wa-card{background:var(--paper);color:#203d39;border:1px solid #ded6c9;border-radius:12px;padding:15px;height:100%;min-width:0}.wa-card h5{color:#203d39!important;font-weight:700}.wa-value{font-size:clamp(23px,3vw,33px);font-weight:800;color:#245441}.wa-muted{font-size:12px;color:#665c4d!important}.wa-tabs{display:flex;gap:6px;flex-wrap:wrap;border-bottom:1px solid #e0d8cb;padding-bottom:9px}.wa-tabs a{padding:7px 12px;border-radius:8px;color:#284a40;background:#efe9df;font-weight:650;font-size:13px;text-decoration:none}.wa-tabs a.active{background:#254c40;color:white!important}.wa-bar{margin-bottom:11px}.wa-bar>div:first-child{display:flex;justify-content:space-between;gap:8px;font-size:13px;overflow-wrap:anywhere}.wa-track{height:7px;border-radius:5px;background:#e5dbcb;overflow:hidden;margin-top:4px}.wa-track>div{height:100%;background:#477b64}.wa-chart{width:100%;height:210px;display:block}.wa-scroll{max-height:440px;overflow:auto}.wa-scroll th{position:sticky;top:0;background:#eee7dc!important;color:#203d39!important;z-index:2}.wa-scroll td{color:#203d39!important;overflow-wrap:anywhere}.wa-chip{padding:7px 12px;background:#ffffff20;border:1px solid #ffffff45;border-radius:9px;color:#fff;font-size:12px}.wa-axis{display:flex;justify-content:space-between;color:#665c4d;font-size:11px}.wa-stat .table{--bs-table-color:#203d39;--bs-table-bg:transparent}
</style>
<style>
.wa-chart-wrap{position:relative;min-width:0;touch-action:pan-y}.wa-chart-tooltip{position:absolute;z-index:4;pointer-events:none;transform:translate(-50%,-100%);background:#193d39;color:#fff!important;padding:7px 11px;border-radius:7px;box-shadow:0 4px 14px #193d3938;white-space:nowrap;font-size:12px;line-height:1.45}.wa-chart-tooltip[hidden]{display:none}.wa-chart-tooltip strong{color:#fff!important;font-size:14px}.wa-chart-dot{fill:#fff;stroke:#326854;stroke-width:1.8;vector-effect:non-scaling-stroke;cursor:crosshair}.wa-chart-dot:focus,.wa-chart-dot.is-active{fill:#326854;stroke:#fff;stroke-width:3;outline:none}
</style>
<div class="container-fluid wa-stat">
<section class="wa-hero mb-3"><div><div class="wa-kicker">Namua digital intelligence</div><h2>Statistik Pengunjung</h2><p>Monitor tiga website, perilaku kunjungan, dan aktivitas belanja.</p></div><div class="wa-chip"><?=$refresh?'Update '.$esc($refresh['refreshed_at']).' WIB':'Belum ada data'?></div></section>
<form class="card card-body py-2 mb-2" method="get"><div class="d-flex flex-wrap align-items-end gap-2"><input type="hidden" name="tab" value="<?=$esc($tab)?>"><div><label class="form-label small mb-1">Website</label><select class="form-select form-select-sm" name="site"><?php foreach($labels as $s=>$label):?><option value="<?=$s?>" <?=$site===$s?'selected':''?>><?=$esc($label)?></option><?php endforeach;?></select></div><div><label class="form-label small mb-1">Periode</label><select class="form-select form-select-sm" name="days"><?php foreach([1,7,30,90] as $n):?><option value="<?=$n?>" <?=$range===$n?'selected':''?>><?=$n===1?'Hari ini (1 hari)':$n.' hari'?></option><?php endforeach;?></select></div><button class="btn btn-primary btn-sm">Terapkan</button><span class="ms-auto wa-muted"><?=$esc($from)?> s/d <?=$esc($today)?></span></div></form>
<nav class="wa-tabs mb-3" aria-label="Website"><?php foreach($labels as $s=>$label):?><a href="<?=$esc($link($s,'overview'))?>" class="<?=$site===$s?'active':''?>"><?=$esc($label)?></a><?php endforeach;?></nav>
<nav class="wa-tabs mb-3" aria-label="Rincian"><?php foreach($tabs as $t=>$label):?><a href="<?=$esc($link($site,$t))?>" class="<?=$tab===$t?'active':''?>"><?=$esc($label)?></a><?php endforeach;?></nav>
<?php if($tab==='overview'):?>
<div class="row g-2 mb-3"><?php foreach([['Pageviews',$fmt($current),$delta===null?'Pembanding belum lengkap':sprintf('%+.1f%%',$delta).($range===1?' vs kemarin (sehari penuh)':' vs periode sebelumnya')],[$site==='core'?'Akun aktif harian (total)':'Estimasi unik harian (total)',$fmt($unique),'Tidak sama dengan orang unik selama periode'],['Halaman terpantau',$fmt(count($pages)),'Jumlah kategori halaman'],[$range===1?'Puncak per jam':'Puncak harian',$fmt(max($chartSeries)),'Pageviews tertinggi']] as $k):?><div class="col-6 col-xl-3"><div class="wa-card"><div class="wa-muted fw-bold"><?=$esc($k[0])?></div><div class="wa-value"><?=$esc($k[1])?></div><div class="wa-muted"><?=$esc($k[2])?></div></div></div><?php endforeach;?></div>
<div class="row g-3"><div class="col-lg-8"><div class="wa-card"><h5><?=$range===1?'Tren per jam (WIB)':'Tren harian'?> · <?=$esc($labels[$site])?></h5>
<div class="wa-chart-wrap" id="waTrafficChart"><svg class="wa-chart" viewBox="0 0 900 190" preserveAspectRatio="none" role="group" aria-label="Grafik kunjungan"><?php foreach([20,70,120,170] as $y):?><line x1="0" x2="900" y1="<?=$y?>" y2="<?=$y?>" stroke="#ded8cf" stroke-dasharray="4 5"/><?php endforeach;?><polygon points="<?=$chartDots[0]['x']?>,170 <?=$esc($line)?> <?=$chartDots[count($chartDots)-1]['x']?>,170" fill="#477b6430"/><polyline points="<?=$esc($line)?>" fill="none" stroke="#326854" stroke-width="3" vector-effect="non-scaling-stroke"/>
<?php foreach($chartDots as $dot):?><circle class="wa-chart-dot" cx="<?=$dot['x']?>" cy="<?=$dot['y']?>" r="4" tabindex="0" data-label="<?=$esc($dot['label'])?>" data-value="<?=$esc($dot['value'])?>" aria-label="<?=$esc($dot['label'].' : '.$dot['value'].' pageviews')?>"><title><?=$esc($dot['label'].' : '.$dot['value'].' pageviews')?></title></circle><?php endforeach;?></svg><div class="wa-chart-tooltip" hidden><span></span><br><strong></strong> pageviews</div></div>
<div class="wa-axis"><span><?=$esc(array_key_first($chartSeries))?></span><span><?=$esc(array_key_last($chartSeries))?></span></div><p class="wa-muted mb-0 mt-1">Arahkan kursor atau sentuh grafik untuk melihat nilai.</p></div></div><div class="col-lg-4"><div class="wa-card"><h5>Halaman terpopuler</h5><?php $bars(array_slice($pages,0,6,true));?></div></div></div>
<script>
(() => {
    const wrap=document.getElementById('waTrafficChart');
    if(!wrap)return;
    const svg=wrap.querySelector('svg'), tip=wrap.querySelector('.wa-chart-tooltip'), dots=[...svg.querySelectorAll('circle')];
    let active=null;
    const hide=()=>{tip.hidden=true;active?.classList.remove('is-active');active=null;};
    const show=dot=>{
        if(!dot)return;
        active?.classList.remove('is-active');active=dot;dot.classList.add('is-active');
        tip.querySelector('span').textContent=dot.dataset.label;
        tip.querySelector('strong').textContent=dot.dataset.value;
        tip.hidden=false;
        const bounds=wrap.getBoundingClientRect(),rect=dot.getBoundingClientRect();
        const half=tip.offsetWidth/2;
        tip.style.left=Math.max(half,Math.min(bounds.width-half,rect.left+rect.width/2-bounds.left))+'px';
        const y=rect.top-bounds.top;
        tip.style.top=(y<tip.offsetHeight+8?y+tip.offsetHeight+16:y-8)+'px';
    };
    const nearest=e=>{
        let best=null, distance=Infinity;
        for(const dot of dots){const r=dot.getBoundingClientRect(),d=Math.abs(e.clientX-r.left-r.width/2);if(d<distance){distance=d;best=dot;}}
        show(best);
    };
    svg.addEventListener('pointermove',nearest);
    svg.addEventListener('pointerdown',nearest);
    svg.addEventListener('pointerleave',hide);
    dots.forEach(dot=>{dot.addEventListener('focus',()=>show(dot));dot.addEventListener('blur',hide);});
})();
</script>
<?php elseif($tab==='pages'):?>
<div class="row g-3"><div class="col-lg-7"><div class="wa-card"><h5>Semua halaman</h5><div class="wa-scroll"><table class="table table-sm"><thead><tr><th>Halaman</th><th class="text-end">Pageviews</th></tr></thead><tbody><?php foreach($pages as $name=>$v):?><tr><td><?=$esc($name)?></td><td class="text-end"><?=$fmt($v)?></td></tr><?php endforeach;?></tbody></table></div></div></div><div class="col-lg-5"><div class="wa-card"><h5><?=$range===1?'Rincian per jam':'Rincian harian'?></h5><div class="wa-scroll"><table class="table table-sm"><thead><tr><th><?=$range===1?'Jam (WIB)':'Tanggal'?></th><th class="text-end">Pageviews</th></tr></thead><tbody><?php foreach(array_reverse($chartSeries,true) as $d=>$v):?><tr><td><?=$esc($d)?></td><td class="text-end"><?=$fmt($v)?></td></tr><?php endforeach;?></tbody></table></div></div></div></div>
<?php elseif($tab==='audience'):?>
<div class="row g-3"><div class="col-lg-4"><div class="wa-card"><h5>Sumber trafik</h5><?php $bars($groups['source']??[]);if($site==='core'):?><p class="wa-muted">Core menggunakan audit halaman akun, bukan log referral.</p><?php endif;?></div></div><div class="col-lg-4"><div class="wa-card"><h5>Perangkat</h5><?php $bars($groups['device']??[]);?></div></div><div class="col-lg-4"><div class="wa-card"><h5>Jam ramai WIB</h5><div class="wa-scroll"><?php $hours=[];for($h=0;$h<24;$h++){$k=str_pad((string)$h,2,'0',STR_PAD_LEFT);$hours[$k.':00']=$groups['hour'][$k]??0;}$bars($hours);?></div></div></div></div>
<?php elseif($tab==='shop' && $site==='member'):?>
<div class="wa-card"><h5>Aktivitas belanja Member</h5><p class="wa-muted">Perubahan keranjang yang lolos validasi server dan peralihan ke review pesanan. Bukan jumlah pembeli unik atau pembayaran.</p><?php $bars(['Tambah keranjang'=>$events['member_add']??0,'Mulai checkout'=>$events['member_checkout']??0]);?></div>
<?php elseif($tab==='shop'):?>
<div class="row g-3"><div class="col-lg-6"><div class="wa-card"><h5>Perjalanan menuju toko Roastery</h5><?php $bars(['Beranda'=>$pages['Beranda']??0,'Roastery'=>$pages['Roastery']??0,'Beranda → Roastery'=>$groups['journey']['Beranda ke Roastery']??0]);?><h5 class="mt-4">Sumber trafik Roastery</h5><?php $bars($groups['roastery_source']??[]);?></div></div><div class="col-lg-6"><div class="wa-card"><h5>Interaksi belanja</h5><p class="wa-muted">Jumlah klik, bukan jumlah pesanan atau pembayaran berhasil.</p><?php $e=[];foreach($eventLabels as $k=>$label)$e[$label]=$events[$k]??0;$bars($e);?></div></div></div>
<?php elseif($tab==='identity'):?>
<?php
$visitorKind=$visitorKind??($site==='core'?'account':'network');
$visitorRows=$visitorKind==='account'?$identities:($networkVisitors??[]);
$identityLink=static fn($kind)=>$link($site,'identity').'&visitor_kind='.$kind;
?>
<div class="wa-card">
<h5>Identitas &amp; perangkat pengunjung</h5>
<p class="wa-muted">Khusus Superadmin. Maksimal 500 rincian terbaru pada periode terpilih. IP adalah alamat yang tercatat oleh server; dapat merupakan proxy/CDN. Lokasi hanya perkiraan negara jaringan, bukan lokasi fisik atau GPS.</p>
<?php if($site!=='core'):?><nav class="wa-tabs mb-3" aria-label="Jenis identitas"><a class="<?=$visitorKind==='network'?'active':''?>" href="<?=$esc($identityLink('network'))?>">Trafik anonim / jaringan</a><a class="<?=$visitorKind==='account'?'active':''?>" href="<?=$esc($identityLink('account'))?>"><?=$site==='member'?'Akun Member':'Identitas pesanan'?></a></nav><?php endif;?>
<div class="wa-scroll"><table class="table table-sm" style="min-width:1050px"><thead><tr><th>Identitas</th><th>IP tercatat</th><th>Perangkat</th><th>OS / Browser</th><th>Lokasi jaringan</th><th>Halaman / aktivitas</th><th>Sumber</th><th class="text-end">Jumlah</th><th>Terakhir (WIB)</th></tr></thead><tbody>
<?php foreach($visitorRows as $r):?><tr><td><?=$esc($r['name']??'Anonim')?></td><td class="text-nowrap"><code><?=$esc($r['ip']??'-')?></code></td><td><?=$esc($r['device']??'-')?></td><td><?=$esc(($r['os']??'-').' / '.($r['browser']??'-'))?></td><td><?=$esc($r['location']??'Tidak tersedia')?></td><td><?=$esc($r['page'])?></td><td><?=$esc($r['source']??'-')?></td><td class="text-end"><?=$fmt($r['hits'])?></td><td class="text-nowrap"><?=$esc(substr((string)$r['last_seen'],0,19))?></td></tr><?php endforeach;?>
<?php if(!$visitorRows):?><tr><td colspan="9" class="text-center">Belum ada rincian pada periode ini.</td></tr><?php endif;?>
</tbody></table></div>
<p class="wa-muted mb-0 mt-2">Akun hanya dikaitkan jika berasal dari sesi login atau data pesanan yang tercatat. Data sebelum pemasangan modul dapat tidak memiliki metadata perangkat. Pengunjung anonim tidak dicocokkan dengan nama berdasarkan IP.</p>
</div>
<?php endif;?>
<p class="wa-muted mt-3"><?=$site==='core'?'Core: audit akses halaman pengguna yang login; tidak termasuk polling API dan trafik anonim.':'Sumber: log origin, bot umum disaring. Estimasi IP + browser harian dapat dipengaruhi CDN/proxy dan cache.'?> Identitas anonim tidak ditebak. Hari tanpa log tersedia ditampilkan nol, bukan bukti tidak ada pengunjung.</p>
</div>
