<?php

namespace Database\Seeders;

use App\Models\BatchKelas;
use App\Models\FavoritKelas;
use App\Models\JadwalKelas;
use App\Models\KategoriKelas;
use App\Models\KeahlianPengajar;
use App\Models\Kelas;
use App\Models\KetersediaanPengajar;
use App\Models\Notifikasi;
use App\Models\OpsiKelas;
use App\Models\Pembayaran;
use App\Models\Pemesanan;
use App\Models\PesertaKelas;
use App\Models\ProfilPengajar;
use App\Models\RincianMateri;
use App\Models\Pengguna;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DataAwalSeeder extends Seeder
{
    /**
     * Data demonstrasi Talenta.
     * Akun demo menggunakan password: pass123
     * Seeder dibuat agar aman dijalankan berulang (firstOrCreate).
     */
    public function run(): void
    {
        // -------------------------------------------------------------
        // 1. AKUN ADMIN
        // -------------------------------------------------------------
        $admin = Pengguna::firstOrCreate(
            ['email' => 'admin@baking.test'],
            [
                'nama_lengkap' => 'Admin Baking',
                'kata_sandi' => 'pass123',
                'nomor_telepon' => '081200000001',
                'peran' => 'admin',
                'status_akun' => 'aktif',
                'email_terverifikasi_pada' => now(),
            ]
        );

        // -------------------------------------------------------------
        // 2. KATEGORI KELAS
        // -------------------------------------------------------------
        $dataKategori = [
            ['Roti', 'Kelas membuat berbagai jenis roti, mulai dari roti rumahan hingga roti artisan dan sourdough.', 'bread'],
            ['Pastry', 'Kelas membuat pastry berlapis dan berbagai produk pastry manis maupun gurih.', 'croissant'],
            ['Cake', 'Kelas membuat sponge cake, layer cake, dessert cake, hingga teknik dekorasi.', 'cake'],
            ['Cookies', 'Kelas membuat soft cookies, chewy cookies, butter cookies, dan aneka biskuit.', 'cookie'],
            ['Kue Tradisional', 'Kelas membuat kue tradisional Indonesia dan jajanan pasar dengan resep serta teknik autentik.', 'traditional'],
        ];

        $kategori = [];
        foreach ($dataKategori as [$nama, $deskripsi, $ikon]) {
            $kategori[$nama] = KategoriKelas::firstOrCreate(
                ['nama_kategori' => $nama],
                ['deskripsi' => $deskripsi, 'ikon' => $ikon, 'status_kategori' => 'aktif']
            );
        }

        // Nonaktifkan kategori lama dari versi seeder sebelumnya.
        // Data lama tidak dihapus agar relasi kelas yang pernah dibuat tetap aman.
        KategoriKelas::whereIn('nama_kategori', [
            'Roti Artisan', 'Cake & Dekorasi', 'Cookies & Biscuits',
            'Dessert & Pudding', 'Cokelat & Confiserie', 'Traditional Baking',
            'Pizza & Savory', 'Healthy Baking', 'Gluten-Free Baking',
            'Dessert Plating', 'Baking Fundamentals', 'Baking Business & Production',
        ])->update(['status_kategori' => 'nonaktif']);

        // -------------------------------------------------------------
        // 3. DATA PENGAJAR
        // -------------------------------------------------------------
        $dataPengajar = [
            ['sari', 'Sari', 'guru@baking.test', '081300000101', 'S1 Tata Boga', 8, 'Malang', 'Spesialis roti artisan dan sourdough. Mengutamakan pemahaman proses fermentasi, tekstur, dan rasa.', ['Roti', 'Cake']],
            ['bima', 'Bima Pratama', 'bima@talenta.test', '081300000102', 'D4 Seni Kuliner', 7, 'Malang', 'Pembuat pastry dengan pengalaman di hotel dan bakery artisan. Fokus pada laminated dough dan viennoiserie.', ['Pastry', 'Roti']],
            ['clarissa', 'Clarissa Tan', 'clarissa@talenta.test', '081300000103', 'Diploma Pastry Arts', 6, 'Batu', 'Cake artist yang mengajar teknik buttercream, layer cake, dan dekorasi untuk pemula hingga menengah.', ['Cake', 'Cookies']],
            ['dimas', 'Dimas Arya', 'dimas@talenta.test', '081300000104', 'S1 Teknologi Pangan', 5, 'Malang', 'Mengembangkan dessert modern, mousse, pudding, dan dessert box dengan teknik yang terukur.', ['Cake', 'Cookies']],
            ['putri', 'Putri Maharani', 'putri@talenta.test', '081300000105', 'D3 Tata Boga', 9, 'Surabaya', 'Menjaga resep tradisional Indonesia sekaligus mengajarkan teknik produksi yang konsisten.', ['Kue Tradisional', 'Cake', 'Roti']],
            ['raka', 'Raka Firmansyah', 'raka@talenta.test', '081300000106', 'Diploma Culinary Arts', 6, 'Surabaya', 'Berpengalaman membuat pizza, pie gurih, dan roti asin untuk usaha kuliner.', ['Roti', 'Pastry']],
            ['nadine', 'Nadine Amelia', 'nadine@talenta.test', '081300000107', 'S1 Gizi', 4, 'Malang', 'Mengembangkan resep baking dengan bahan alternatif, whole grains, dan pengurangan gula.', ['Cake', 'Cookies', 'Roti']],
            ['kevin', 'Kevin Wijaya', 'kevin@talenta.test', '081300000108', 'Diploma Chocolate & Pastry', 7, 'Batu', 'Spesialis cokelat, praline, truffle, dan teknik tempering untuk produk artisan.', ['Cake', 'Cookies', 'Pastry']],
        ];

        $pengajar = [];
        foreach ($dataPengajar as $data) {
            [$key, $nama, $email, $telepon, $pendidikan, $pengalaman, $kota, $biografi, $keahlian] = $data;

            $akun = Pengguna::firstOrCreate(
                ['email' => $email],
                [
                    'nama_lengkap' => $nama,
                    'kata_sandi' => 'pass123',
                    'nomor_telepon' => $telepon,
                    'peran' => 'pengajar',
                    'status_akun' => 'aktif',
                    'email_terverifikasi_pada' => now(),
                ]
            );

            $profil = ProfilPengajar::firstOrCreate(
                ['id_pengguna' => $akun->id_pengguna],
                [
                    'id_admin_peninjau' => $admin->id_pengguna,
                    'biografi' => $biografi,
                    'pendidikan' => $pendidikan,
                    'pengalaman_tahun' => $pengalaman,
                    'alamat' => "Area {$kota}, Jawa Timur",
                    'kota' => $kota,
                    'biaya_yang_diajukan' => 175000,
                    'status_pengajar' => 'aktif',
                    'tanggal_peninjauan' => now(),
                ]
            );

            foreach ($keahlian as $namaKategori) {
                KeahlianPengajar::firstOrCreate(
                    [
                        'id_pengajar' => $profil->id_pengajar,
                        'id_kategori' => $kategori[$namaKategori]->id_kategori,
                    ],
                    [
                        'id_admin_peninjau' => $admin->id_pengguna,
                        'nama_sertifikat' => "Sertifikat Kompetensi {$namaKategori}",
                        'lembaga_penerbit' => 'Talenta Baking Academy',
                        'tanggal_terbit' => now()->subYears(2)->toDateString(),
                        'masa_berlaku' => now()->addYears(3)->toDateString(),
                        'status_verifikasi' => 'terverifikasi',
                        'tanggal_peninjauan' => now(),
                    ]
                );
            }

            // Ketersediaan mingguan pengajar (Senin, Rabu, Jumat).
            foreach ([1, 3, 5] as $hari) {
                KetersediaanPengajar::firstOrCreate([
                    'id_pengajar' => $profil->id_pengajar,
                    'hari' => $hari,
                    'jam_mulai' => '09:00:00',
                    'jam_selesai' => '17:00:00',
                ], ['catatan' => 'Jadwal reguler kelas Talenta']);
            }

            $pengajar[$key] = $profil;
        }

        // -------------------------------------------------------------
        // 4. DATA CUSTOMER / MURID
        // -------------------------------------------------------------
        $dataMurid = [
            ['Budi Murid', 'murid@baking.test', '081400000001'],
            ['Alya Rahma', 'alya.rahma@talenta.test', '081400000002'],
            ['Bintang Prakoso', 'bintang.prakoso@talenta.test', '081400000003'],
            ['Citra Lestari', 'citra.lestari@talenta.test', '081400000003'],
            ['Daffa Mahendra', 'daffa.mahendra@talenta.test', '081400000004'],
            ['Evelyn Natalia', 'evelyn.natalia@talenta.test', '081400000005'],
            ['Fajar Ramadhan', 'fajar.ramadhan@talenta.test', '081400000006'],
            ['Giselle Amanda', 'giselle.amanda@talenta.test', '081400000007'],
            ['Hana Safitri', 'hana.safitri@talenta.test', '081400000008'],
            ['Irfan Maulana', 'irfan.maulana@talenta.test', '081400000009'],
            ['Jessica Anindita', 'jessica.anindita@talenta.test', '081400000010'],
            ['Kezia Angelica', 'kezia.angelica@talenta.test', '081400000011'],
            ['Luthfi Akbar', 'luthfi.akbar@talenta.test', '081400000012'],
            ['Maya Puspita', 'maya.puspita@talenta.test', '081400000013'],
            ['Naufal Rizky', 'naufal.rizky@talenta.test', '081400000014'],
            ['Olivia Tan', 'olivia.tan@talenta.test', '081400000015'],
            ['Putra Aditya', 'putra.aditya@talenta.test', '081400000016'],
            ['Qonita Zahra', 'qonita.zahra@talenta.test', '081400000017'],
            ['Rafi Kurniawan', 'rafi.kurniawan@talenta.test', '081400000018'],
            ['Sheila Monica', 'sheila.monica@talenta.test', '081400000019'],
        ];

        $murid = [];
        foreach ($dataMurid as $data) {
            [$nama, $email, $telepon] = $data;
            $murid[] = Pengguna::firstOrCreate(
                ['email' => $email],
                [
                    'nama_lengkap' => $nama,
                    'kata_sandi' => 'pass123',
                    'nomor_telepon' => $telepon,
                    'peran' => 'murid',
                    'status_akun' => 'aktif',
                    'email_terverifikasi_pada' => now(),
                ]
            );
        }

        // -------------------------------------------------------------
        // 5. KATALOG KELAS, MATERI, OPSI, DAN BATCH
        // -------------------------------------------------------------
        $dataKelas = [
            ['artisan-sourdough', 'Sourdough Bread dari Starter hingga Baking', 'Roti', 'sari', 'menengah', 'Belajar membuat starter, memahami fermentasi, shaping, scoring, hingga memanggang sourdough dengan crumb terbuka.', 'Malang', 'tatap_muka', 4, 625000],
            ['roti-manis-rumahan', 'Roti Manis Empuk untuk Bisnis Rumahan', 'Roti', 'sari', 'dasar', 'Praktik adonan roti manis, proofing, filling, shaping, dan pengemasan untuk usaha rumahan.', 'Malang', 'tatap_muka', 3, 425000],
            ['croissant-laminasi', 'Croissant & Teknik Laminasi Profesional', 'Pastry', 'bima', 'lanjutan', 'Mengenal butter block, folding, resting, proofing, dan baking croissant berlapis renyah.', 'Malang', 'tatap_muka', 4, 850000],
            ['danish-pastry', 'Danish Pastry dengan Beragam Filling', 'Pastry', 'bima', 'menengah', 'Membuat adonan laminated pastry dan variasi bentuk danish dengan isian manis.', 'Malang', 'tatap_muka', 3, 675000],
            ['buttercream-cake', 'Buttercream Cake Decorating untuk Pemula', 'Cake', 'clarissa', 'dasar', 'Membuat buttercream stabil, crumb coating, smooth finishing, dan piping dasar.', 'Batu', 'tatap_muka', 3, 475000],
            ['bento-cake', 'Bento Cake: Baking, Filling, dan Korean Style', 'Cake', 'clarissa', 'dasar', 'Membuat mini cake, filling, frosting, dan dekorasi Korean minimalist.', 'Batu', 'tatap_muka', 3, 450000],
            ['soft-cookies', 'Premium Soft Cookies dengan 4 Varian Rasa', 'Cookies', 'clarissa', 'dasar', 'Mempelajari tekstur chewy, pemilihan cokelat, resting dough, dan teknik baking cookies.', 'Online', 'online', 2, 275000],
            ['dessert-box', 'Dessert Box dan Teknik Layering', 'Cake', 'dimas', 'dasar', 'Membuat sponge, cream, ganache, dan layering dessert box yang rapi dan konsisten.', 'Malang', 'tatap_muka', 2, 350000],
            ['entremet-modern', 'Modern Entremet: Mousse, Insert, dan Glaze', 'Cake', 'dimas', 'lanjutan', 'Menyusun komponen entremet, mousse, insert, mirror glaze, dan finishing.', 'Malang', 'tatap_muka', 4, 925000],
            ['jajanan-pasar', 'Jajanan Pasar Favorit: Klepon hingga Dadar Gulung', 'Kue Tradisional', 'putri', 'dasar', 'Praktik membuat jajanan pasar dengan teknik pengolahan, takaran, dan penyimpanan yang tepat.', 'Surabaya', 'tatap_muka', 3, 400000],
            ['lapis-legit', 'Lapis Legit Premium dan Teknik Panggang', 'Kue Tradisional', 'putri', 'lanjutan', 'Mempelajari persiapan bahan, pengocokan, pelapisan adonan, dan pemanggangan bertahap.', 'Surabaya', 'tatap_muka', 4, 750000],
            ['pizza-dough', 'Neapolitan Pizza: Dough, Fermentasi, dan Topping', 'Roti', 'raka', 'menengah', 'Membuat pizza dough, fermentasi dingin, stretching, saus, topping, dan baking.', 'Surabaya', 'tatap_muka', 3, 550000],
            ['quiche-savory-pie', 'Quiche dan Savory Pie untuk Brunch', 'Pastry', 'raka', 'menengah', 'Membuat shortcrust pastry, savory custard, filling, dan teknik blind baking.', 'Surabaya', 'tatap_muka', 3, 525000],
            ['healthy-banana-bread', 'Healthy Banana Bread Tanpa Gula Halus', 'Roti', 'nadine', 'dasar', 'Eksplorasi pemanis alternatif, whole wheat, pisang, dan pengaturan kelembapan adonan.', 'Online', 'online', 2, 300000],
            ['gluten-free-cake', 'Gluten-Free Cake dengan Tepung Alternatif', 'Cake', 'nadine', 'menengah', 'Mengenal campuran tepung bebas gluten, binder, hidrasi, dan struktur cake.', 'Online', 'online', 3, 475000],
            ['chocolate-praline', 'Chocolate Praline dan Teknik Tempering', 'Cookies', 'kevin', 'menengah', 'Belajar tempering, molding, filling ganache, sealing, dan penyimpanan praline.', 'Batu', 'tatap_muka', 3, 700000],
            ['truffle-cokelat', 'Artisan Chocolate Truffle & Ganache', 'Cookies', 'kevin', 'dasar', 'Membuat ganache dengan rasio tepat, membentuk truffle, dan variasi coating.', 'Batu', 'tatap_muka', 2, 425000],
            ['dessert-plating', 'Dessert Plating: Komposisi dan Garnish', 'Cake', 'dimas', 'menengah', 'Melatih komposisi, tekstur, saus, quenelle, garnish, dan presentasi dessert.', 'Malang', 'tatap_muka', 2, 375000],
        ];

        $kelasDibuat = [];
        $kelasKe = []; // urutan kelas per tutor, supaya jam mengajarnya tidak bentrok
        foreach ($dataKelas as $index => $data) {
            [$slug, $nama, $namaKategori, $keyPengajar, $level, $deskripsi, $kota, $tipe, $jumlahPertemuan, $harga] = $data;
            $profil = $pengajar[$keyPengajar];

            $kelas = Kelas::firstOrCreate(
                ['slug' => $slug],
                [
                    'id_pengajar' => $profil->id_pengajar,
                    'id_kategori' => $kategori[$namaKategori]->id_kategori,
                    'nama_kelas' => $nama,
                    'deskripsi' => $deskripsi,
                    'level' => $level,
                    'tipe_pelaksanaan' => $tipe,
                    'nama_lokasi' => $tipe === 'online' ? 'Kelas Online Talenta' : 'Studio Baking Talenta',
                    'alamat_lengkap' => $tipe === 'online' ? 'Link kelas diberikan setelah pembayaran terverifikasi.' : "Area {$kota}, Jawa Timur",
                    'kota' => $kota,
                    'persyaratan' => $level === 'dasar' ? 'Tidak memerlukan pengalaman; peserta membawa alat tulis.' : 'Memahami teknik dasar baking dan mengikuti daftar persiapan dari tutor.',
                    'gambar_kelas' => null,
                    'status_kelas' => 'dipublikasikan',
                ]
            );

            // Pastikan kelas dari seeder lama juga memakai salah satu dari 5 kategori baru.
            $kelas->update(['id_kategori' => $kategori[$namaKategori]->id_kategori]);

            $materi = [];
            $topikMateri = [
                ['Persiapan bahan dan pengenalan teknik', 'Mise en place dan pengenalan bahan'],
                ['Praktik teknik utama', 'Praktik produk utama kelas'],
                ['Finishing, evaluasi, dan penyimpanan', 'Produk akhir dan evaluasi hasil'],
                ['Pengembangan variasi produk', 'Eksplorasi variasi resep'],
            ];

            for ($pertemuan = 1; $pertemuan <= $jumlahPertemuan; $pertemuan++) {
                [$topik, $produk] = $topikMateri[$pertemuan - 1];
                $materi[$pertemuan] = RincianMateri::firstOrCreate(
                    ['id_kelas' => $kelas->id_kelas, 'urutan_pertemuan' => $pertemuan],
                    [
                        'topik' => $topik,
                        'produk_praktik' => $produk,
                        'deskripsi' => "Pertemuan {$pertemuan}: {$topik} untuk kelas {$nama}.",
                        'alat_bahan' => 'Apron, spatula, whisk, bowl, timbangan digital, loyang, dan bahan sesuai resep.',
                        'durasi_menit' => 150,
                    ]
                );
            }

            $opsiKelompok = OpsiKelas::firstOrCreate(
                ['id_kelas' => $kelas->id_kelas, 'tipe_kelas' => 'kelompok'],
                [
                    'honor_per_pertemuan' => (int) round($harga * 0.25),
                    'kuota_minimum' => 2,
                    'kuota_maksimal' => 8,
                    'harga_paket' => $harga,
                    'status_opsi' => 'aktif',
                ]
            );

            $opsiIndividu = OpsiKelas::firstOrCreate(
                ['id_kelas' => $kelas->id_kelas, 'tipe_kelas' => 'individu'],
                [
                    'honor_per_pertemuan' => (int) round($harga * 0.45),
                    'kuota_minimum' => 1,
                    'kuota_maksimal' => 1,
                    'harga_paket' => (int) round($harga * 1.65),
                    'status_opsi' => 'aktif',
                ]
            );

            $tanggalPertama = Carbon::today()->addDays(21 + ($index * 5));
            while (! in_array($tanggalPertama->dayOfWeekIso, [1, 3, 5], true)) {
                $tanggalPertama->addDay();
            }

            $batch = BatchKelas::updateOrCreate(
                ['id_opsi' => $opsiKelompok->id_opsi, 'nama_batch' => 'Batch Reguler'],
                [
                    'batas_pendaftaran' => $tanggalPertama->copy()->subDays(2)->toDateString(),
                    'status_batch' => 'dibuka',
                ]
            );

            // Tiap kelas milik tutor yang sama mendapat jam berbeda (durasi sesi 150 menit).
            $urutanKelas = $kelasKe[$keyPengajar] ?? 0;
            $kelasKe[$keyPengajar] = $urutanKelas + 1;
            $jamMulai = ['09:00:00', '13:00:00', '16:00:00', '19:00:00'][$urutanKelas];

            // Jadwal sesi dibuat pada tanggal berbeda untuk menghindari bentrok pengajar.
            for ($pertemuan = 1; $pertemuan <= $jumlahPertemuan; $pertemuan++) {
                $tanggal = $tanggalPertama->copy()->addDays(($pertemuan - 1) * 7);
                JadwalKelas::updateOrCreate(
                    [
                        'id_batch' => $batch->id_batch,
                        'id_materi' => $materi[$pertemuan]->id_materi,
                    ],
                    [
                        'tanggal_kelas' => $tanggal->toDateString(),
                        'waktu_mulai' => $jamMulai,
                        'status_jadwal' => 'terjadwal',
                        'catatan' => 'Harap hadir 15 menit sebelum kelas dimulai.',
                    ]
                );
            }

            // Batch private (opsi individu): jam sama dengan batch kelompok, tetapi hari Selasa/Kamis
            // (batch kelompok jatuh Senin/Rabu/Jumat) sehingga jadwal tutor tidak bentrok.
            $tanggalPrivat = $tanggalPertama->copy()->addDay();
            while (! in_array($tanggalPrivat->dayOfWeekIso, [2, 4], true)) {
                $tanggalPrivat->addDay();
            }
            $batchPrivat = BatchKelas::updateOrCreate(
                ['id_opsi' => $opsiIndividu->id_opsi, 'nama_batch' => 'Batch Private'],
                [
                    'batas_pendaftaran' => $tanggalPrivat->copy()->subDays(2)->toDateString(),
                    'status_batch' => 'dibuka',
                ]
            );
            for ($pertemuan = 1; $pertemuan <= $jumlahPertemuan; $pertemuan++) {
                JadwalKelas::updateOrCreate(
                    [
                        'id_batch' => $batchPrivat->id_batch,
                        'id_materi' => $materi[$pertemuan]->id_materi,
                    ],
                    [
                        'tanggal_kelas' => $tanggalPrivat->copy()->addDays(($pertemuan - 1) * 7)->toDateString(),
                        'waktu_mulai' => $jamMulai,
                        'status_jadwal' => 'terjadwal',
                        'catatan' => 'Harap hadir 15 menit sebelum kelas dimulai.',
                    ]
                );
            }

            $kelasDibuat[] = ['kelas' => $kelas, 'batch' => $batch, 'harga' => $harga];
        }

        // -------------------------------------------------------------
        // 6. PEMESANAN, PESERTA, PEMBAYARAN, FAVORIT, NOTIFIKASI
        // -------------------------------------------------------------
        foreach ($kelasDibuat as $index => $data) {
            $kelas = $data['kelas'];
            $batch = $data['batch'];
            $harga = $data['harga'];

            // Dua customer per kelas agar katalog memiliki aktivitas pemesanan.
            foreach ([0, 1] as $urutan) {
                $customer = $murid[($index * 2 + $urutan) % count($murid)];

                $pemesanan = Pemesanan::firstOrCreate(
                    ['id_pengguna' => $customer->id_pengguna, 'id_batch' => $batch->id_batch],
                    [
                        'status_pemesanan' => 'menunggu_pembayaran',
                        'catatan_murid' => 'Saya ingin mengikuti kelas dan mempraktikkan resep di rumah.',
                    ]
                );

                PesertaKelas::firstOrCreate(
                    [
                        'id_pemesanan' => $pemesanan->id_pemesanan,
                        'nama_peserta' => $customer->nama_lengkap,
                    ],
                    [
                        'nomor_telepon' => $customer->nomor_telepon,
                        'catatan_alergi' => null,
                    ]
                );

                // Variasikan status pembayaran untuk kebutuhan demo admin.
                $sudahBayar = (($index + $urutan) % 3) !== 0;
                Pembayaran::firstOrCreate(
                    ['id_pemesanan' => $pemesanan->id_pemesanan],
                    [
                        'id_admin_verifikator' => $sudahBayar ? $admin->id_pengguna : null,
                        'nomor_transaksi' => 'TAL-' . str_pad((string) (($index * 2) + $urutan + 1), 6, '0', STR_PAD_LEFT),
                        'metode_pembayaran' => (($index + $urutan) % 2 === 0) ? 'qris' : 'transfer_bank',
                        'nama_bank_pengirim' => (($index + $urutan) % 2 === 0) ? null : 'Bank BCA',
                        'jumlah_pembayaran' => $harga,
                        'bukti_pembayaran' => 'demo/bukti-pembayaran.jpg',
                        'status_pembayaran' => $sudahBayar ? 'lunas' : 'menunggu_verifikasi',
                        'tanggal_verifikasi' => $sudahBayar ? now() : null,
                    ]
                );

                FavoritKelas::firstOrCreate([
                    'id_pengguna' => $customer->id_pengguna,
                    'id_kelas' => $kelas->id_kelas,
                ]);
            }
        }

        // Notifikasi demo untuk admin dan sebagian customer/pengajar.
        Notifikasi::firstOrCreate(
            ['id_pengguna' => $admin->id_pengguna, 'judul' => 'Selamat datang di dashboard Talenta'],
            [
                'pesan' => 'Data demonstrasi marketplace baking berhasil disiapkan. Periksa kelas, tutor, dan transaksi.',
                'jenis_notifikasi' => 'umum',
                'status_dibaca' => false,
            ]
        );

        foreach (array_slice($murid, 0, 5) as $customer) {
            Notifikasi::firstOrCreate(
                ['id_pengguna' => $customer->id_pengguna, 'judul' => 'Jelajahi kelas baking Talenta'],
                [
                    'pesan' => 'Temukan kelas baking sesuai minatmu dan periksa jadwal batch yang tersedia.',
                    'jenis_notifikasi' => 'umum',
                    'status_dibaca' => false,
                ]
            );
        }

        foreach (array_slice(array_values($pengajar), 0, 4) as $profil) {
            Notifikasi::firstOrCreate(
                ['id_pengguna' => $profil->id_pengguna, 'judul' => 'Profil tutor telah diverifikasi'],
                [
                    'pesan' => 'Profil dan keahlianmu telah diverifikasi oleh admin Talenta.',
                    'jenis_notifikasi' => 'umum',
                    'status_dibaca' => false,
                ]
            );
        }
    }
}
