const h = html => { const d = document.createElement('div'); d.innerHTML = html.trim(); return d.firstElementChild; };
const lencana = (s, ok = ['aktif', 'terverifikasi', 'lunas', 'selesai', 'dibayar', 'tampil', 'disetujui', 'dipublikasikan']) =>
  `<span class="lencana ${ok.includes(s) ? 'ok' : (['ditolak', 'dibatalkan', 'nonaktif', 'kedaluwarsa', 'disembunyikan'].includes(s) ? 'bahaya' : '')}">${esc(String(s).replace(/_/g, ' '))}</span>`;
const ambil = async (p, query) => (await api(p, {query})).data;
const HARI = ['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

function wajibPeran(peran) {
  const p = sesi.pengguna();
  if (!p || p.peran !== peran) { location.href = 'masuk.html'; return false; }
  return true;
}
function tutupModal() { document.querySelector('.modal')?.remove(); }
function modal(judul, isi) {
  tutupModal();
  const m = h(`<div class="modal"><div class="modal-isi"><button class="tutup" aria-label="Tutup">×</button><h2>${esc(judul)}</h2></div></div>`);
  m.querySelector('.modal-isi').append(isi);
  m.querySelector('.tutup').onclick = tutupModal;
  m.onclick = e => { if (e.target === m) tutupModal(); };
  document.body.append(m);
  return m;
}

function formModal(judul, fields, kirim, setelah, catatan) {
  const isi = x => {
    const wajib = x.r ? 'required' : '';
    if (x.t === 'hidden') return `<input type="hidden" name="${x.n}" value="${esc(x.v)}">`;
    let el;
    if (x.t === 'select') el = `<select class="isian" name="${x.n}" ${wajib}>${(x.o || []).map(o => `<option value="${esc(o[0])}" ${String(o[0]) === String(x.v) ? 'selected' : ''}>${esc(o[1])}</option>`).join('')}</select>`;
    else if (x.t === 'textarea') el = `<textarea class="isian" name="${x.n}" ${wajib}>${esc(x.v || '')}</textarea>`;
    else el = `<input class="isian" type="${x.t || 'text'}" name="${x.n}" value="${esc(x.v ?? '')}" ${wajib} ${x.t === 'file' ? `accept="${x.accept || 'image/*,.pdf'}"` : ''} ${x.t === 'number' ? 'step="any"' : ''}>`;
    return `<label>${esc(x.l)}</label>${el}`;
  };
  const f = h(`<form>${catatan ? `<p class="meta">${catatan}</p>` : ''}${fields.map(isi).join('')}<div class="galat"></div><div class="bayang"><button class="btn blok">Simpan</button></div></form>`);
  modal(judul, f);
  f.onsubmit = async e => {
    e.preventDefault();
    const gal = f.querySelector('.galat'), tmb = f.querySelector('.btn');
    gal.textContent = ''; tmb.disabled = true;
    try {
      const fd = new FormData(f);
      let body;
      if (fields.some(x => x.t === 'file')) {
        for (const [k, v] of [...fd]) if (v === '' || (v instanceof File && !v.size)) fd.delete(k);
        body = fd;
      } else { body = {}; for (const [k, v] of fd) if (v !== '') body[k] = v; }
      const r = await kirim(body);
      tutupModal();
      if (setelah) setelah(r);
    } catch (er) { gal.textContent = pesanGalat(er); tmb.disabled = false; }
  };
}

async function jalankan(teks, fn, setelah) {
  if (teks && !confirm(teks)) return;
  try { const r = await fn(); if (r?.message) alert(r.message); if (setelah) setelah(r); }
  catch (e) { alert(pesanGalat(e)); }
}
function tabel(rows, kolom, aksi) {
  const t = h(`<div style="overflow-x:auto"><table class="tabel"><thead><tr>${kolom.map(k => `<th>${esc(k[0])}</th>`).join('')}${aksi ? '<th></th>' : ''}</tr></thead><tbody></tbody></table></div>`);
  const tb = t.querySelector('tbody');
  if (!rows.length) tb.innerHTML = `<tr><td colspan="${kolom.length + 1}" class="meta">Tidak ada data.</td></tr>`;
  rows.forEach(r => {
    const tr = document.createElement('tr');
    tr.innerHTML = kolom.map(k => `<td>${k[1](r) ?? ''}</td>`).join('');
    if (aksi) {
      const td = document.createElement('td'); td.style.whiteSpace = 'nowrap';
      aksi(r).forEach(([lbl, fn]) => { const b = document.createElement('button'); b.className = 'btn kecil garis'; b.style.margin = '2px'; b.textContent = lbl; b.onclick = () => fn(r); td.append(b); });
      tr.append(td);
    }
    tb.append(tr);
  });
  return t;
}

function tabelUrut(rows, kolom, aksi) {
  const kotak = h('<div><select class="isian" aria-label="Urutan" style="max-width:180px;margin-bottom:8px"><option value="baru">Terbaru dulu</option><option value="lama">Terlama dulu</option></select><div></div></div>');
  const sel = kotak.querySelector('select'), isi = kotak.lastElementChild;
  const muat = () => isi.replaceChildren(tabel(sel.value === 'baru' ? rows : [...rows].reverse(), kolom, aksi));
  sel.onchange = muat; muat();
  return kotak;
}
const bagian = (judul, ...isi) => { const p = h(`<div class="panel"><h2>${judul}</h2></div>`); p.append(...isi); return p; };
function dashboard(tabs) {

  const nav = document.querySelector('#tab'), isi = document.querySelector('#panel'), judulHalaman = document.querySelector('#judulHalaman');
  if (nav) nav.innerHTML = tabs.map(t => `<button data-id="${t.id}">${esc(t.judul)}</button>`).join('');
  async function buka(id) {
    const t = tabs.find(x => x.id === id) || tabs[0];
    if (nav) nav.querySelectorAll('button').forEach(b => b.classList.toggle('aktif', b.dataset.id === t.id));
    document.querySelectorAll('nav.menu a[data-tab]').forEach(a => a.classList.toggle('aktif', a.dataset.tab === t.id));
    if (t.id === 'profil' || judulHalaman) document.querySelector('.akun')?.classList.toggle('aktif', t.id === 'profil');
    if (judulHalaman) judulHalaman.textContent = t.judul;
    history.replaceState(null, '', '#' + t.id);
    isi.innerHTML = '<div class="kerangka"></div>';
    try { const kotak = document.createElement('div'); await t.render(kotak); isi.innerHTML = ''; isi.append(kotak); }
    catch (e) { isi.innerHTML = `<p class="kosong">${esc(pesanGalat(e))}</p>`; }
  }
  if (nav) nav.onclick = e => { const b = e.target.closest('button'); if (b) buka(b.dataset.id); };
  window.muatUlang = () => buka(location.hash.slice(1) || tabs[0].id);
  window.addEventListener('hashchange', () => muatUlang());
  muatUlang();
}
