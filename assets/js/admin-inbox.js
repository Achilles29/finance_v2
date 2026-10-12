(function () {
  'use strict';
  const roots = Array.from(document.querySelectorAll('[data-inbox-poll]'));
  if (!roots.length) return;
  const csrf = roots[0].dataset.inboxCsrf || '';
  const api = async function (url, payload) {
    const response = await fetch(url, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json','X-Admin-Inbox-Csrf':csrf}, body:JSON.stringify(payload || {})});
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.message || 'Notifikasi gagal diperbarui.');
    return result;
  };
  const escText = function (node, value) { node.textContent = value == null ? '' : String(value); };
  function updateCount(count) {
    document.querySelectorAll('[data-inbox-badge]').forEach(function (el) { el.hidden = Number(count) <= 0; escText(el, Number(count)>99?'99+':count); });
    document.querySelectorAll('[data-inbox-count-label]').forEach(function (el) { escText(el, count+' belum dibaca'); });
    document.querySelectorAll('[data-inbox-page-count]').forEach(function (el) { escText(el, Number(count).toLocaleString('id-ID')); });
  }
  function updateSelection() {
    const checked=Array.from(document.querySelectorAll('[data-inbox-select]:checked'));
    document.querySelectorAll('[data-inbox-read-selected]').forEach(function(button){button.disabled=checked.length===0;});
    document.querySelectorAll('[data-inbox-select-all]').forEach(function(box){
      const all=Array.from(document.querySelectorAll('[data-inbox-select]'));
      box.checked=all.length>0&&checked.length===all.length; box.indeterminate=checked.length>0&&checked.length<all.length;
      box.disabled=all.length===0;
    });
  }
  function appendDetail(panel, items) {
    panel.replaceChildren();
    if (!items || !items.length) { panel.textContent='Rincian sumber tidak tersedia atau transaksi sudah tidak ditemukan.'; return; }
    items.forEach(function (item) {
      const card=document.createElement('section'); card.className='admin-inbox-detail-card';
      const title=document.createElement('div'); title.className='admin-inbox-detail-title'; title.textContent=item.title||'Rincian'; card.append(title);
      const grid=document.createElement('div'); grid.className='admin-inbox-detail-grid';
      (Array.isArray(item.fields)?item.fields:[]).forEach(function (field) {
        const row=document.createElement('div'); row.className='admin-inbox-detail-field';
        const label=document.createElement('strong'); label.textContent=(field.label||'')+': ';
        const value=document.createElement('span'); value.textContent=field.value||'-';
        row.append(label,value); grid.append(row);
      });
      card.append(grid); panel.append(card);
    });
  }
  async function expandDetail(button) {
    const id=button.dataset.inboxExpand;
    const panel=document.querySelector('[data-inbox-detail-panel="'+CSS.escape(id)+'"]');
    if (!panel) return;
    const opening=panel.classList.contains('d-none');
    panel.classList.toggle('d-none',!opening); button.setAttribute('aria-expanded',opening?'true':'false');
    const icon=document.createElement('i'); icon.className='ri '+(opening?'ri-arrow-up-s-line':'ri-arrow-down-s-line')+' me-1';
    button.replaceChildren(icon,document.createTextNode(opening?'Tutup rincian':'Rincian'));
    if (!opening || panel.dataset.loaded==='1' || panel.dataset.loading==='1') return;
    const root=document.getElementById('adminInboxPage');
    const base=root?.dataset.inboxDetail;
    if (!base) { panel.textContent='Endpoint rincian tidak tersedia.'; return; }
    panel.dataset.loading='1'; panel.textContent='Memuat rincian...';
    try {
      const response=await fetch(base+'/'+encodeURIComponent(id),{credentials:'same-origin',headers:{'Accept':'application/json'}});
      const data=await response.json();
      if (!response.ok || !data.ok) throw new Error(data.message||'Rincian gagal dimuat.');
      appendDetail(panel,data.items||[]); panel.dataset.loaded='1';
    } catch (error) { panel.textContent=error.message||'Rincian gagal dimuat.'; }
    finally { delete panel.dataset.loading; }
  }
  function bellRows(rows) {
    document.querySelectorAll('[data-inbox-bell-list]').forEach(function (list) {
      list.replaceChildren();
      if (!rows || !rows.length) { const empty=document.createElement('div'); empty.className='px-3 py-4 small text-muted text-center'; empty.textContent='Belum ada notifikasi aktif.'; list.append(empty); return; }
      rows.forEach(function (row) {
        const link=document.createElement('a'); link.className='admin-inbox-bell-row'+(row.read_at?'':' is-unread');
        let href; try { const candidate=new URL(row.target_url,window.location.href); href=candidate.origin===window.location.origin?candidate.toString():new URL(document.querySelector('[data-inbox-url]')?.dataset.inboxUrl||'admin-inbox',window.location.href).toString(); } catch (_) { href=document.querySelector('[data-inbox-url]')?.dataset.inboxUrl||'#'; }
        link.href=href; link.dataset.inboxOpen=String(row.id);
        const title=document.createElement('strong'); title.textContent=row.title;
        const message=document.createElement('span'); message.textContent=row.message;
        link.append(title,message); if(!row.read_at){const badge=document.createElement('small');badge.className='admin-inbox-new';badge.textContent='BELUM DIBACA';link.append(badge);} list.append(link);
      });
    });
  }
  async function poll() {
    try { const data=await api(roots[0].dataset.inboxPoll); updateCount(data.unread_count||0); bellRows(data.rows||[]); }
    catch (_) { /* Keep the last badge state; a temporary poll failure must not block navigation. */ }
  }
  async function mark(id) {
    const result=await api(document.querySelector('[data-inbox-read]')?.dataset.inboxRead || roots[0].dataset.inboxRead,{id:Number(id)});
    updateCount(result.unread_count||0);
    return result;
  }
  document.addEventListener('click', async function (event) {
    const expandButton=event.target.closest('[data-inbox-expand]');
    const markButton=event.target.closest('[data-inbox-mark]');
    const markAll=event.target.closest('[data-inbox-read-all]');
    const markSelected=event.target.closest('[data-inbox-read-selected]');
    const selectAll=event.target.closest('[data-inbox-select-all]');
    if (expandButton) { await expandDetail(expandButton); return; }
    if (selectAll) { document.querySelectorAll('[data-inbox-select]').forEach(function(box){box.checked=selectAll.checked;}); updateSelection(); return; }
    if (event.target.closest('[data-inbox-select]')) { updateSelection(); return; }
    if (markButton) { markButton.disabled=true; try { await mark(markButton.dataset.inboxMark); window.location.reload(); } catch (_) { markButton.disabled=false; } return; }
    if (markSelected) {
      const ids=Array.from(document.querySelectorAll('[data-inbox-select]:checked')).map(function(box){return Number(box.dataset.inboxSelect);}).filter(Number.isFinite);
      if(!ids.length)return; markSelected.disabled=true;
      try {
        const root=document.getElementById('adminInboxPage'); const url=root?.dataset.inboxReadSelected||roots[0].dataset.inboxReadSelected;
        const data=await api(url,{ids:ids}); updateCount(data.unread_count||0);
        window.location.reload();
      } catch (_) { markSelected.disabled=false; }
      return;
    }
    if (markAll) {
      markAll.disabled=true;
      try {
        const root=document.getElementById('adminInboxPage');
        const data=await api(root?.dataset.inboxReadAll||roots[0].dataset.inboxReadAll,{}); updateCount(data.unread_count||0);
        window.location.reload();
      } catch (_) { markAll.disabled=false; }
    }
  });
  document.querySelectorAll('[data-inbox-select]').forEach(function(box){box.addEventListener('change',updateSelection);});
  document.querySelectorAll('[data-inbox-select-all]').forEach(function(box){box.addEventListener('change',function(){document.querySelectorAll('[data-inbox-select]').forEach(function(item){item.checked=box.checked;});updateSelection();});});
  updateSelection();
  poll();
  window.setInterval(function(){ if (!document.hidden) poll(); },30000);
  document.addEventListener('visibilitychange',function(){if(!document.hidden)poll();});
}());
