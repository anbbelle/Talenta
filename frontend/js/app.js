// ===== Konfigurasi =====
// MOCK=true: data contoh tanpa backend (hanya beranda dan masuk). MOCK=false: memanggil API Laravel.
const CONFIG = { API: 'http://localhost:8000/api', MOCK: false };

const $ = (s, el = document) => el.querySelector(s);
const esc = t => String(t ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const rupiah = n => new Intl.NumberFormat('id-ID', {style:'currency', currency:'IDR', maximumFractionDigits:0}).format(n);
const berkas = p => p ? CONFIG.API.replace(/\/api$/, '') + '/storage/' + p : null;
const rumah = peran => ({admin:'dashboard-admin.html', pengajar:'dashboard-guru.html'}[peran] || 'index.html');
const LEVEL = {dasar:'Dasar', menengah:'Menengah', lanjutan:'Lanjutan'};

// ===== Sesi =====
const sesi = {
  token: () => localStorage.getItem('token'),
  pengguna: () => JSON.parse(localStorage.getItem('pengguna') || 'null'),
  simpan(token, pengguna) { localStorage.setItem('token', token); localStorage.setItem('pengguna', JSON.stringify(pengguna)); },
  hapus() { localStorage.removeItem('token'); localStorage.removeItem('pengguna'); },
};

// ===== Klien API =====
async function api(path, {method = 'GET', body, query} = {}) {
  if (CONFIG.MOCK) return mock(path, method, body, query);
  const url = new URL(CONFIG.API + path);
  Object.entries(query || {}).forEach(([k, v]) => v && url.searchParams.set(k, v));
  const form = body instanceof FormData;
  const res = await fetch(url, {
    method,
    headers: {'Accept':'application/json', ...(form ? {} : {'Content-Type':'application/json'}),
              ...(sesi.token() ? {Authorization: 'Bearer ' + sesi.token()} : {})},
    body: body ? (form ? body : JSON.stringify(body)) : undefined,
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw {status: res.status, message: data.message || 'Terjadi kesalahan.', errors: data.errors, kode: data.kode};
  return data;
}
const pesanGalat = e => e.errors ? Object.values(e.errors).flat().join(' ') : (e.message || 'Terjadi kesalahan.');

// ===== Header =====
const TAB_PENGAJAR = [['kelas', 'Kelas saya'], ['jadwal', 'Jadwal mengajar'], ['honor', 'Honor']];
const TAB_ADMIN = [['tutor', 'Tutor'], ['kelas', 'Kelas'], ['keuangan', 'Keuangan'], ['laporan', 'Laporan']];
function renderHeader(aktif) {
  const p = sesi.pengguna();
  const guru = p && p.peran === 'pengajar';
  const admin = p && p.peran === 'admin';
  const menu = admin
    ? TAB_ADMIN.map(([id, judul]) => `<a href="dashboard-admin.html#${id}" data-tab="${id}">${judul}</a>`).join('')
    : guru
    ? TAB_PENGAJAR.map(([id, judul]) => `<a href="dashboard-guru.html#${id}" data-tab="${id}">${judul}</a>`).join('')
    : `<a href="index.html" class="${aktif==='kelas'?'aktif':''}">Kelas</a><a href="pengajar.html" class="${aktif==='guru'?'aktif':''}">Tutor</a>${p && p.peran!=='murid' ? `<a href="${rumah(p.peran)}" class="${aktif==='dash'?'aktif':''}">Dashboard</a>` : ''}${p && p.peran==='murid' ? `<a href="favorit.html" class="${aktif==='favorit'?'aktif':''}">Favorit</a><a href="pesanan.html" class="${aktif==='pesanan'?'aktif':''}">Pesanan saya</a>` : ''}`;
  const tujuanProfil = guru ? 'dashboard-guru.html#profil' : 'profil.html';
  const sapa = !p ? '' : `<a href="${tujuanProfil}" class="akun ${aktif==='profil'?'aktif':''}" title="Profil saya" aria-label="Profil saya"><span class="sapa">Hai, ${esc(p.nama_lengkap.split(' ')[0])}</span><span class="bulat">${esc(p.nama_lengkap.trim().charAt(0).toUpperCase())}</span></a>`;
  $('#atas').innerHTML = `<header class="atas"><div class="wadah bar ${guru || admin ? 'bar-pengajar' : ''}">
    <a class="logo" href="${admin ? 'dashboard-admin.html#tutor' : guru ? 'dashboard-guru.html#kelas' : 'index.html'}"><img src="assets/logo.svg" alt=""><span>Talenta</span></a>
    <nav class="menu ${guru || admin ? 'pengajar' : ''}">${menu}</nav>
    <div class="kanan">${p
      ? `${sapa}<button class="btn garis" id="keluar">Keluar</button>`
      : `<a href="masuk.html">Masuk</a><a class="btn" href="masuk.html#daftar">Daftar</a>`}</div></div></header>`;
  // Tutor yang sudah mengunggah foto: tampilkan fotonya di lingkaran profil.
  if (guru) api('/saya').then(r => {
    const foto = berkas(r.pengguna.profil_guru?.foto_profil), bulat = $('#atas .bulat');
    if (foto && bulat) bulat.innerHTML = `<img src="${esc(foto)}" alt="">`;
  }).catch(() => {});
  const k = $('#keluar');
  if (k) k.onclick = async () => { try { await api('/logout', {method:'POST'}); } catch {} sesi.hapus(); location.href = 'index.html'; };
}

// ===== Data contoh (bentuknya sama dengan respons API Tahap 1) =====
const MOCK_KATEGORI = [{id_kategori:1,nama_kategori:'Roti'},{id_kategori:2,nama_kategori:'Kue'},{id_kategori:3,nama_kategori:'Pastry'},{id_kategori:4,nama_kategori:'Cookies'}];
const kls = (id, nama, kat, lvl, tipe, kota, harga, rating, ulasan, sesi_, guru) => ({id_kelas:id, nama_kelas:nama, slug:nama.toLowerCase().replace(/ /g,'-'),
  level:lvl, tipe_pelaksanaan:tipe, kota, gambar_kelas:null, jumlah_pertemuan:sesi_, rating_rata_rata:rating, jumlah_ulasan:ulasan, harga_mulai:harga,
  kategori:MOCK_KATEGORI.find(k => k.id_kategori === kat), pengajar:{pengguna:{nama_lengkap:guru}}});
const MOCK_KELAS = [
  kls(1,'Roti Dasar',1,'dasar','tatap_muka','Malang',450000,4.8,12,6,'Sari'),
  kls(2,'Sourdough untuk Pemula',1,'menengah','online',null,600000,4.9,8,6,'Rina'),
  kls(3,'Kue Basah Tradisional',2,'dasar','tatap_muka','Surabaya',380000,4.6,5,5,'Dewi'),
  kls(4,'Croissant dan Puff Pastry',3,'lanjutan','tatap_muka','Malang',850000,null,0,6,'Sari'),
  kls(5,'Cookies Premium',4,'dasar','online',null,320000,4.7,9,4,'Maya'),
  kls(6,'Birthday Cake Dekorasi',2,'menengah','tatap_muka','Jakarta',700000,4.5,3,6,'Lia'),
];
async function mock(path, method, body, query = {}) {
  await new Promise(r => setTimeout(r, 350));
  if (path === '/kategori') return {data: MOCK_KATEGORI};
  if (path === '/kelas') {
    let d = MOCK_KELAS.filter(k => (!query.kategori || k.kategori.id_kategori == query.kategori)
      && (!query.q || k.nama_kelas.toLowerCase().includes(query.q.toLowerCase())));
    return {data: d, total: d.length};
  }
  if (path === '/login' || path === '/register') {
    if (!body.email || !body.kata_sandi || body.kata_sandi.length < 8)
      throw {status:422, message:'Data tidak valid.', errors:{kata_sandi:['Kata sandi minimal 8 karakter.']}};
    const peran = /admin/.test(body.email) ? 'admin' : /guru/.test(body.email) ? 'pengajar' : 'murid';
    return {token:'mock-token', pengguna:{id_pengguna:1, nama_lengkap: body.nama_lengkap || 'Pengguna Contoh', email: body.email, peran}};
  }
  if (path === '/logout') return {message:'Anda sudah keluar.'};
  throw {status:404, message:'Endpoint contoh belum ada: ' + path};
}