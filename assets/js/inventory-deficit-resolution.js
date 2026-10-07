(() => {
  'use strict';

  function escape(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, (char) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    })[char]);
  }

  function choose(deficits, domain) {
    const rows = Array.isArray(deficits) ? deficits : [];
    if (!rows.length) return Promise.resolve(null);
    return new Promise((resolve) => {
      const overlay = document.createElement('div');
      overlay.style.cssText = 'position:fixed;inset:0;z-index:30000;background:rgba(19,24,34,.58);display:grid;place-items:center;padding:16px';
      const items = rows.map((row) => {
        const qty = Number(row.qty_remaining || 0).toLocaleString('id-ID', {maximumFractionDigits:4});
        return '<li><strong>' + escape(row.label || (domain === 'COMPONENT' ? 'Component #' + row.component_id : 'Bahan baku #' + (row.material_id || row.item_id))) + '</strong>' +
          ' <span>defisit ' + qty + '</span></li>';
      }).join('');
      overlay.innerHTML = '<section role="dialog" aria-modal="true" aria-labelledby="inv-deficit-title" style="width:min(560px,100%);background:#fff;border-radius:18px;padding:22px;box-shadow:0 24px 80px #0005;color:#252b36">' +
        '<h2 id="inv-deficit-title" style="font-size:1.15rem;margin:0 0 8px">Stok ' + (domain === 'COMPONENT' ? 'component' : 'bahan baku') + ' sedang defisit</h2>' +
        '<p style="margin:0 0 10px">Pilih bagaimana stok masuk menangani defisit ini. Pilihan akan dicatat dan diterapkan hanya saat posting berhasil.</p>' +
        '<ul style="max-height:140px;overflow:auto;padding-left:20px;margin:0 0 14px">' + items + '</ul>' +
        '<label style="display:block;border:1px solid #d9dee8;border-radius:12px;padding:12px;margin:8px 0;cursor:pointer"><input type="radio" name="inv-deficit-mode" value="CONSUME_INBOUND"> <strong>Potong stok masuk untuk menutup defisit</strong><small style="display:block;margin:4px 0 0 24px">Stok masuk dicatat, lalu jumlah penutup defisit dicatat sebagai stok keluar. Saldo bertambah hanya sebesar sisanya.</small></label>' +
        '<label style="display:block;border:1px solid #d9dee8;border-radius:12px;padding:12px;margin:8px 0;cursor:pointer"><input type="radio" name="inv-deficit-mode" value="CLOSE_ONLY"> <strong>Tutup defisit tanpa mengurangi stok masuk</strong><small style="display:block;margin:4px 0 0 24px">Seluruh stok masuk tetap tersedia. Hanya catatan defisit yang ditutup.</small></label>' +
        '<div style="display:flex;justify-content:flex-end;gap:8px;margin-top:16px"><button type="button" data-cancel class="btn btn-outline-secondary">Batal</button><button type="button" data-continue class="btn btn-primary">Lanjutkan Posting</button></div>' +
        '</section>';
      const finish = (value) => { overlay.remove(); resolve(value); };
      overlay.addEventListener('click', (event) => {
        if (event.target === overlay || event.target.closest('[data-cancel]')) finish(null);
        if (event.target.closest('[data-continue]')) {
          const selected = overlay.querySelector('input[name="inv-deficit-mode"]:checked');
          finish(selected ? selected.value : null);
        }
      });
      document.body.appendChild(overlay);
      overlay.querySelector('input[name="inv-deficit-mode"]')?.focus();
    });
  }

  window.InventoryDeficitResolution = Object.freeze({ choose });
})();
