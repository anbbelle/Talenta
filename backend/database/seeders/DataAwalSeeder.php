<?php

namespace Database\Seeders;

use App\Models\BatchKelas;
use App\Models\FavoritKelas;
use App\Models\JadwalKelas;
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
    public function run(): void
    {
        $admin = Pengguna::firstOrCreate(
            ['email' => 'admintalenta@gmail.com'],
            [
                'nama_lengkap' => 'Admin Talenta',
                'kata_sandi' => 'pass123',
                'nomor_telepon' => '081200000001',
                'peran' => 'admin',
                'status_akun' => 'aktif',
                'email_terverifikasi_pada' => now(),
            ]
        );

        // ==========================================
        // DATA PENGAJAR
        // ==========================================

        $dataPengajar = [
            ['Renata', 'Renata Putri', 'renata@gmail.com', '081300000101', 'S1 Tata Boga', 8, 'Malang', 'Ahli dalam membuat roti artisan dan sourdough, terutama teknik fermentasi.', ['Roti', 'Cake']],
            ['Arnold', 'Arnold Pratama', 'arnold@gmail.com', '081300000102', 'D4 Seni Kuliner', 7, 'Malang', 'Berpengalaman membuat pastry, khususnya croissant dan aneka adonan berlapis.', ['Pastry', 'Roti']],
            ['Juna', 'Juna Tan', 'juna@gmail.com', '081300000103', 'Diploma Pastry Arts', 6, 'Batu', 'Menguasai dekorasi cake, pembuatan cookies, dan berbagai jenis dessert.', ['Cake', 'Cookies', 'Dessert']],
            ['Devina', 'Devina Maharani', 'devina@gmail.com', '081300000105', 'D3 Tata Boga', 9, 'Surabaya', 'Berfokus pada pembuatan kue tradisional Indonesia dan jajanan pasar.', ['Kue Tradisional', 'Cake']],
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

            // FOTO PROFIL TUTOR
            $profil->update([
                'foto_profil' => 'foto-guru/' . strtolower($key) . '.jpg',
            ]);

            foreach ($keahlian as $namaKategori) {
                KeahlianPengajar::firstOrCreate(
                    [
                        'id_pengajar' => $profil->id_pengajar,
                        'kategori' => $namaKategori,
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

            foreach ([1, 3, 5] as $hari) {
                KetersediaanPengajar::firstOrCreate([
                    'id_pengajar' => $profil->id_pengajar,
                    'hari' => $hari,
                    'jam_mulai' => '09:00:00',
                    'jam_selesai' => '17:00:00',
                ], [
                    'catatan' => 'Jadwal reguler kelas Talenta',
                ]);
            }

            $pengajar[$key] = $profil;
        }

        // ==========================================
        // DATA MURID
        // ==========================================

        $dataMurid = [
            ['Alysa', 'alysa@gmail.com', '081400000001'],
            ['Diva', 'diva@gmail.com', '081400000002'],
            ['Bintang', 'bintang@gmail.com', '081400000003'],
            ['Verena', 'verena@gmail.com', '081400000004'],
            ['Daffa', 'daffa@gmail.com', '081400000005'],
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

        // ==========================================
        // DATA KELAS
        // ==========================================

        $dataKelas = [
            ['japanese-salt-bread', 'Japanese Salt Bread', 'Roti', 'Renata', 'dasar', 'Belajar membuat Japanese salt bread dengan tekstur lembut, bagian luar renyah, dan isian butter yang gurih.', 'Malang', 'tatap_muka', 2, 350000],

            ['soft-layer-bread', 'Soft Layer Bread', 'Roti', 'Renata', 'menengah', 'Mempelajari teknik membuat milk bread yang lembut dengan lapisan adonan yang cantik.', 'Malang', 'tatap_muka', 3, 425000],

            ['country-sourdough', 'Country Sourdough', 'Roti', 'Renata', 'lanjutan', 'Belajar membuat roti sourdough artisan mulai dari starter, fermentasi, hingga teknik memanggang.', 'Malang', 'tatap_muka', 4, 625000],

            ['butter-croissant', 'Butter Croissant', 'Pastry', 'Arnold', 'menengah', 'Mempelajari teknik laminasi untuk menghasilkan croissant dengan lapisan renyah dan aroma butter.', 'Malang', 'tatap_muka', 4, 850000],

            ['egg-tart', 'Egg Tart', 'Pastry', 'Arnold', 'dasar', 'Belajar membuat egg tart dengan kulit pastry renyah dan isian custard yang lembut.', 'Malang', 'tatap_muka', 2, 350000],

            ['cinnamon-roll', 'Cinnamon Roll', 'Roti', 'Renata', 'dasar', 'Belajar membuat cinnamon roll dengan adonan roti lembut dan isian kayu manis yang harum.', 'Malang', 'tatap_muka', 2, 350000],

            ['chewy-choc-chip-cookies', 'Chewy Chocolate Chip Cookies', 'Cookies', 'Juna', 'dasar', 'Mempelajari teknik membuat cookies dengan tekstur chewy, rasa cokelat, dan aroma brown butter.', 'Batu', 'tatap_muka', 2, 300000],

            ['basque-burnt-cheesecake', 'Basque Burnt Cheesecake', 'Cake', 'Juna', 'menengah', 'Belajar membuat cheesecake dengan tekstur creamy dan bagian atas yang kecokelatan.', 'Batu', 'tatap_muka', 2, 400000],

            ['tiramisu-panna-cotta', 'Tiramisu & Panna Cotta', 'Dessert', 'Juna', 'menengah', 'Mempelajari pembuatan dua dessert klasik dengan perpaduan krim lembut dan rasa yang seimbang.', 'Batu', 'tatap_muka', 2, 425000],

            ['klepon-onde-onde', 'Klepon, Onde-Onde & Dadar Gulung', 'Kue Tradisional', 'Devina', 'dasar', 'Belajar membuat tiga jajanan pasar tradisional dengan isian dan teknik pengolahan yang tepat.', 'Surabaya', 'tatap_muka', 3, 400000],

            ['lapis-legit', 'Lapis Legit Premium', 'Cake', 'Devina', 'lanjutan', 'Mempelajari teknik membuat lapis legit dengan pemanggangan bertahap untuk menghasilkan lapisan yang rapi.', 'Surabaya', 'tatap_muka', 4, 750000],

            ['red-velvet-cake', 'Red Velvet Cake', 'Cake', 'Juna', 'menengah', 'Belajar membuat red velvet cake lengkap dengan cream cheese frosting dan teknik dekorasi.', 'Batu', 'tatap_muka', 3, 475000],
        ];

        // ==========================================
        // MATERI KELAS
        // ==========================================

        $materiKelas = [
            'japanese-salt-bread' => [
                ['Membuat adonan roti dan menyiapkan isian butter', 'Adonan salt bread siap dibentuk'],
                ['Membentuk, mendiamkan, dan memanggang roti', 'Japanese salt bread siap disajikan'],
            ],

            'soft-layer-bread' => [
                ['Membuat adonan milk bread hingga kalis', 'Adonan milk bread yang lembut'],
                ['Membentuk roti dengan teknik berlapis', 'Roti siap untuk didiamkan'],
                ['Memanggang dan memberi olesan butter', 'Soft layer bread siap disajikan'],
            ],

            'country-sourdough' => [
                ['Membuat dan menyiapkan starter sourdough', 'Starter siap digunakan'],
                ['Membuat adonan dan proses fermentasi', 'Adonan sourdough siap dibentuk'],
                ['Membentuk dan menyiapkan adonan untuk dipanggang', 'Adonan sourdough siap dipanggang'],
                ['Memanggang dan melihat hasil bagian dalam roti', 'Country sourdough siap disajikan'],
            ],

            'butter-croissant' => [
                ['Membuat adonan croissant dan menyiapkan butter', 'Adonan dan butter siap digunakan'],
                ['Membuat lapisan pada adonan croissant', 'Adonan berlapis siap dibentuk'],
                ['Membentuk croissant dan mendiamkannya', 'Croissant siap dipanggang'],
                ['Memanggang hingga renyah dan berwarna keemasan', 'Butter croissant siap disajikan'],
            ],

            'egg-tart' => [
                ['Membuat kulit tart yang renyah', 'Kulit tart siap digunakan'],
                ['Membuat isian custard dan memanggang tart', 'Egg tart siap disajikan'],
            ],

            'cinnamon-roll' => [
                ['Membuat adonan roti dan isian kayu manis', 'Adonan dan isian siap digunakan'],
                ['Membentuk, memanggang, dan memberi topping', 'Cinnamon roll siap disajikan'],
            ],

            'chewy-choc-chip-cookies' => [
                ['Membuat adonan cookies dengan brown butter', 'Adonan cookies siap digunakan'],
                ['Membentuk dan memanggang cookies', 'Chewy chocolate chip cookies siap disajikan'],
            ],

            'basque-burnt-cheesecake' => [
                ['Membuat adonan cheesecake hingga lembut', 'Adonan cheesecake siap dipanggang'],
                ['Memanggang hingga bagian atas kecokelatan', 'Basque burnt cheesecake siap disajikan'],
            ],

            'tiramisu-panna-cotta' => [
                ['Membuat krim dan menyusun lapisan tiramisu', 'Tiramisu klasik siap disajikan'],
                ['Membuat panna cotta dan saus buah', 'Panna cotta dengan saus buah'],
            ],

            'klepon-onde-onde' => [
                ['Membuat klepon dengan isian gula merah', 'Klepon dengan taburan kelapa'],
                ['Membuat onde-onde dengan isian kacang hijau', 'Onde-onde wijen siap disajikan'],
                ['Membuat dadar gulung dengan isian kelapa', 'Dadar gulung siap disajikan'],
            ],

            'lapis-legit' => [
                ['Menyiapkan bahan dan membuat adonan', 'Adonan lapis legit siap digunakan'],
                ['Memanggang lapisan pertama secara bertahap', 'Lapisan awal lapis legit'],
                ['Melanjutkan proses pemanggangan setiap lapisan', 'Lapis legit dengan warna merata'],
                ['Mendinginkan dan memotong kue', 'Lapis legit siap disajikan'],
            ],

            'red-velvet-cake' => [
                ['Membuat adonan dan memanggang cake', 'Red velvet cake siap dihias'],
                ['Membuat cream cheese frosting', 'Cream cheese frosting siap digunakan'],
                ['Menyusun dan menghias cake', 'Red velvet cake siap disajikan'],
            ],
        ];

        // ==========================================
        // MEMBUAT KELAS DAN BATCH
        // ==========================================

        $kelasDibuat = [];
        $kelasKe = [];

        foreach ($dataKelas as $index => $data) {

            [$slug, $nama, $namaKategori, $keyPengajar, $level, $deskripsi, $kota, $tipe, $jumlahPertemuan, $harga] = $data;

            $profil = $pengajar[$keyPengajar];

            $kelas = Kelas::firstOrCreate(
                ['slug' => $slug],
                [
                    'id_pengajar' => $profil->id_pengajar,
                    'kategori' => $namaKategori,
                    'nama_kelas' => $nama,
                    'deskripsi' => $deskripsi,
                    'level' => $level,
                    'tipe_pelaksanaan' => $tipe,
                    'nama_lokasi' => $tipe === 'online' ? 'Kelas Online Talenta' : 'Studio Baking Talenta',
                    'alamat_lengkap' => $tipe === 'online' ? 'Link kelas diberikan setelah pembayaran terverifikasi.' : "Area {$kota}, Jawa Timur",
                    'kota' => $kota,
                    'persyaratan' => $level === 'dasar'
                        ? 'Tidak memerlukan pengalaman; peserta membawa alat tulis.'
                        : 'Memahami teknik dasar baking dan mengikuti daftar persiapan dari tutor.',
                    'gambar_kelas' => 'gambar-kelas/' . $slug . '.jpg',
                    'status_kelas' => 'dipublikasikan',
                ]
            );

            // UPDATE DATA KELAS TERMASUK GAMBAR
            $kelas->update([
                'id_pengajar' => $profil->id_pengajar,
                'kategori' => $namaKategori,
                'nama_kelas' => $nama,
                'deskripsi' => $deskripsi,
                'level' => $level,
                'tipe_pelaksanaan' => $tipe,
                'nama_lokasi' => $tipe === 'online' ? 'Kelas Online Talenta' : 'Studio Baking Talenta',
                'alamat_lengkap' => $tipe === 'online' ? 'Link kelas diberikan setelah pembayaran terverifikasi.' : "Area {$kota}, Jawa Timur",
                'kota' => $kota,
                'persyaratan' => $level === 'dasar'
                    ? 'Tidak memerlukan pengalaman; peserta membawa alat tulis.'
                    : 'Memahami teknik dasar baking dan mengikuti daftar persiapan dari tutor.',
                'gambar_kelas' => 'gambar-kelas/' . $slug . '.jpg',
                'status_kelas' => 'dipublikasikan',
            ]);

            // ======================================
            // RINCIAN MATERI
            // ======================================

            $materi = [];

            for ($pertemuan = 1; $pertemuan <= $jumlahPertemuan; $pertemuan++) {

                [$topik, $produk] = $materiKelas[$slug][$pertemuan - 1];

                $materi[$pertemuan] = RincianMateri::updateOrCreate(
                    [
                        'id_kelas' => $kelas->id_kelas,
                        'urutan_pertemuan' => $pertemuan,
                    ],
                    [
                        'topik' => $topik,
                        'produk_praktik' => $produk,
                        'deskripsi' => "Pertemuan {$pertemuan}: {$topik} untuk kelas {$nama}.",
                        'alat_bahan' => 'Apron, spatula, whisk, bowl, timbangan digital, loyang, dan bahan sesuai resep.',
                        'durasi_menit' => 150,
                    ]
                );
            }

            // ======================================
            // OPSI KELAS KELOMPOK
            // ======================================

            $opsiKelompok = OpsiKelas::updateOrCreate(
                [
                    'id_kelas' => $kelas->id_kelas,
                    'tipe_kelas' => 'kelompok',
                ],
                [
                    'honor_per_pertemuan' => (int) round($harga * 0.25),
                    'kuota_minimum' => 2,
                    'kuota_maksimal' => 8,
                    'harga_paket' => $harga,
                    'status_opsi' => 'aktif',
                ]
            );

            // ======================================
            // OPSI KELAS INDIVIDU
            // ======================================

            $opsiIndividu = OpsiKelas::updateOrCreate(
                [
                    'id_kelas' => $kelas->id_kelas,
                    'tipe_kelas' => 'individu',
                ],
                [
                    'honor_per_pertemuan' => (int) round($harga * 0.45),
                    'kuota_minimum' => 1,
                    'kuota_maksimal' => 1,
                    'harga_paket' => (int) round($harga * 1.65),
                    'status_opsi' => 'aktif',
                ]
            );

            // ======================================
            // JADWAL KELAS KELOMPOK
            // ======================================

            $tanggalPertama = Carbon::today()->addDays(21 + ($index * 5));

            while (! in_array($tanggalPertama->dayOfWeekIso, [1, 3, 5], true)) {
                $tanggalPertama->addDay();
            }

            $batch = BatchKelas::updateOrCreate(
                [
                    'id_opsi' => $opsiKelompok->id_opsi,
                    'nama_batch' => 'Batch Reguler',
                ],
                [
                    'batas_pendaftaran' => $tanggalPertama->copy()->subDays(2)->toDateString(),
                    'status_batch' => 'dibuka',
                ]
            );

            $urutanKelas = $kelasKe[$keyPengajar] ?? 0;
            $kelasKe[$keyPengajar] = $urutanKelas + 1;

            $jamMulai = ['09:00:00', '13:00:00', '16:00:00', '19:00:00'][$urutanKelas];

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

            // ======================================
            // JADWAL KELAS PRIVATE
            // ======================================

            $tanggalPrivat = $tanggalPertama->copy()->addDay();

            while (! in_array($tanggalPrivat->dayOfWeekIso, [2, 4], true)) {
                $tanggalPrivat->addDay();
            }

            $batchPrivat = BatchKelas::updateOrCreate(
                [
                    'id_opsi' => $opsiIndividu->id_opsi,
                    'nama_batch' => 'Batch Private',
                ],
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

            $kelasDibuat[] = [
                'kelas' => $kelas,
                'batch' => $batch,
                'harga' => $harga,
            ];
        }

        // ==========================================
        // DATA PEMESANAN, PESERTA, DAN PEMBAYARAN
        // ==========================================

        foreach ($kelasDibuat as $index => $data) {

            $kelas = $data['kelas'];
            $batch = $data['batch'];
            $harga = $data['harga'];

            foreach ([0, 1] as $urutan) {

                $customer = $murid[($index * 2 + $urutan) % count($murid)];

                $pemesanan = Pemesanan::firstOrCreate(
                    [
                        'id_pengguna' => $customer->id_pengguna,
                        'id_batch' => $batch->id_batch,
                    ],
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

                $sudahBayar = (($index + $urutan) % 3) !== 0;

                Pembayaran::firstOrCreate(
                    [
                        'id_pemesanan' => $pemesanan->id_pemesanan,
                    ],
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

        // ==========================================
        // NOTIFIKASI ADMIN
        // ==========================================

        Notifikasi::firstOrCreate(
            [
                'id_pengguna' => $admin->id_pengguna,
                'judul' => 'Selamat datang di dashboard Talenta',
            ],
            [
                'pesan' => 'Data demonstrasi marketplace baking berhasil disiapkan. Periksa kelas, tutor, dan transaksi.',
                'jenis_notifikasi' => 'umum',
                'status_dibaca' => false,
            ]
        );

        // ==========================================
        // NOTIFIKASI MURID
        // ==========================================

        foreach (array_slice($murid, 0, 5) as $customer) {

            Notifikasi::firstOrCreate(
                [
                    'id_pengguna' => $customer->id_pengguna,
                    'judul' => 'Jelajahi kelas baking Talenta',
                ],
                [
                    'pesan' => 'Temukan kelas baking sesuai minatmu dan periksa jadwal batch yang tersedia.',
                    'jenis_notifikasi' => 'umum',
                    'status_dibaca' => false,
                ]
            );
        }

        // ==========================================
        // NOTIFIKASI PENGAJAR
        // ==========================================

        foreach (array_slice(array_values($pengajar), 0, 4) as $profil) {

            Notifikasi::firstOrCreate(
                [
                    'id_pengguna' => $profil->id_pengguna,
                    'judul' => 'Profil tutor telah diverifikasi',
                ],
                [
                    'pesan' => 'Profil dan keahlianmu telah diverifikasi oleh admin Talenta.',
                    'jenis_notifikasi' => 'umum',
                    'status_dibaca' => false,
                ]
            );
        }
    }
}