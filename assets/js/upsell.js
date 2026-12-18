(() => {
  'use strict';
  const root=document.querySelector('.up-page');
  if(!root || !root.querySelector('[data-up-tab]')) return;
  const $=id=>document.getElementById(id);
  let tab='priority',page=1;
  const rows=[...root.querySelectorAll('[data-up-row]')];
  function render(){
    const query=$('up-search').value.trim().toLocaleLowerCase(),division=$('up-division').value,scope=$('up-scope').value,state=$('up-state').value;
    const lotState=$('up-lot-state').value;
    const visible=rows.filter(row=>row.dataset.kind===tab && (!query||row.dataset.search.includes(query)) && (!division||row.dataset.division===division) && (!scope||row.dataset.scope===scope) && (tab!=='priority'||!state||row.dataset.state===state) && (tab!=='lots'||!lotState||(lotState==='active'?row.dataset.status!=='CLOSED':row.dataset.status===lotState)));
    const size=Number($('up-size').value),pages=Math.max(1,Math.ceil(visible.length/size));page=Math.min(page,pages);
    const show=new Set(visible.slice((page-1)*size,page*size));rows.forEach(row=>row.hidden=!show.has(row));
    $('up-range').textContent=visible.length?`${(page-1)*size+1}-${Math.min(page*size,visible.length)} dari ${visible.length} baris`:'0 baris';
    $('up-prev').disabled=page<=1;$('up-next').disabled=page>=pages;$('up-empty').hidden=tab==='rules'||visible.length>0;
  }
  function openTab(name){
    tab=['priority','lots','evaluation','rules'].includes(name)?name:'priority';page=1;
    root.querySelectorAll('[data-up-tab]').forEach(b=>b.setAttribute('aria-selected',String(b.dataset.upTab===tab)));
    root.querySelectorAll('[data-up-panel]').forEach(p=>p.hidden=p.dataset.upPanel!==tab);
    $('up-filters').hidden=tab==='rules';$('up-pagination').hidden=tab==='rules';$('up-state-label').hidden=tab!=='priority';$('up-lot-state-label').hidden=tab!=='lots';render();
  }
  root.querySelectorAll('[data-up-tab]').forEach(b=>b.addEventListener('click',()=>{history.replaceState(null,'','#'+b.dataset.upTab);openTab(b.dataset.upTab);}));
  ['up-search','up-division','up-scope','up-state','up-size','up-lot-state'].forEach(id=>$(id).addEventListener(id==='up-search'?'input':'change',()=>{page=1;render();}));
  $('up-reset').addEventListener('click',()=>{['up-search','up-division','up-scope','up-state'].forEach(id=>$(id).value='');$('up-lot-state').value='active';page=1;render();});
  $('up-prev').addEventListener('click',()=>{page--;render();root.querySelector(`[data-up-panel="${tab}"] .up-table-wrap`).scrollTop=0;});
  $('up-next').addEventListener('click',()=>{page++;render();root.querySelector(`[data-up-panel="${tab}"] .up-table-wrap`).scrollTop=0;});
  const form=$('up-rule-form');
  if(form){
    const rules=JSON.parse($('up-rules-data').textContent),domain=$('up-rule-domain'),source=$('up-rule-source'),division=$('up-rule-division');
    const options=[...source.options].map(o=>o.cloneNode(true));
    function syncOptions(value='0'){
      source.replaceChildren(...options.filter(o=>!o.dataset.domain||o.dataset.domain===domain.value).map(o=>o.cloneNode(true)));
      source.value=value;
    }
    function fill(){
      const matches=(s,d)=>rules.find(r=>r.stock_domain===domain.value && Number(r.source_id)===s && Number(r.division_id)===d);
      const exact=matches(Number(source.value),Number(division.value));
      const rule=exact||matches(Number(source.value),0)||matches(0,Number(division.value))||matches(0,0)||{trigger_mode:'AUTO',age_days:14,idle_days:7,near_expiry_days:3};
      ['trigger_mode','age_days','idle_days','near_expiry_days','coverage_days'].forEach(key=>form.elements[`rule[${key}]`].value=key==='trigger_mode'&&rule[key]==='INCLUDE'?'AUTO':(rule[key]??30));
      $('up-rule-origin').textContent=exact?'Mengubah aturan tersimpan untuk pilihan ini.':'Belum ada aturan khusus. Nilai dari aturan default; simpan untuk membuat aturan khusus.';
    }
    domain.addEventListener('change',()=>{syncOptions();fill();});source.addEventListener('change',fill);division.addEventListener('change',fill);
    root.querySelectorAll('[data-rule-source]').forEach(button=>button.addEventListener('click',()=>{
      domain.value=button.dataset.ruleDomain;syncOptions(button.dataset.ruleSource);division.value=button.dataset.ruleDivision;fill();openTab('rules');history.replaceState(null,'','#rules');form.scrollIntoView({block:'center'});
    }));
    syncOptions();fill();
  }
  openTab(location.hash.slice(1));
})();
