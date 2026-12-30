<?php

namespace App\Support;

use App\Enums\Role;
use App\Enums\StaffUnit;
use App\Models\User;

/**
 * Isi menu Panduan: langkah penggunaan aplikasi per role (dan per unit tim kerja).
 */
class UserGuide
{
    /**
     * Panduan yang relevan untuk pengguna, urut sesuai role. Admin program & super admin bisa membaca semua.
     *
     * @return list<string>
     */
    public function keysFor(User $user): array
    {
        if ($user->hasAnyRole([Role::SuperAdmin->value, Role::ProgramAdmin->value])) {
            $own = $user->isSuperAdmin() ? ['super_admin', 'program_admin'] : ['program_admin'];

            return array_values(array_unique([...$own, ...array_keys($this->guides())]));
        }

        $keys = [];
        $map = [
            Role::Leader->value => ['leader'],
            Role::Teacher->value => ['teacher'],
            Role::Staff->value => collect(StaffUnit::cases())->filter(fn (StaffUnit $unit) => $user->hasUnit($unit))->map(fn (StaffUnit $unit) => 'staff_'.$unit->value)->values()->all(),
            Role::Participant->value => ['participant'],
            Role::Guardian->value => ['guardian'],
        ];

        foreach ($map as $role => $roleKeys) {
            if ($user->hasRole($role)) {
                array_push($keys, ...$roleKeys);
            }
        }

        return $keys;
    }

    /**
     * @return array{title: string, icon: string, intro: string, topics: list<array{title: string, steps: list<string>}>}|null
     */
    public function get(string $key): ?array
    {
        return $this->guides()[$key] ?? null;
    }

    /**
     * @return array<string, array{title: string, icon: string, intro: string, topics: list<array{title: string, steps: list<string>}>}>
     */
    public function guides(): array
    {
        return [
            'participant' => [
                'title' => __('Peserta'),
                'icon' => 'academic-cap',
                'intro' => __('Semua kegiatan harian ada di menu bawah: Beranda, Absen, Kelas, Asrama/Konsumsi, dan Menu.'),
                'topics' => [
                    ['title' => __('Masuk pertama kali'), 'steps' => [
                        __('Login memakai No. HP, email, atau NIS beserta kata sandi awal dari panitia.'),
                        __('Ganti kata sandi awal, lalu setujui persetujuan penggunaan data pribadi.'),
                        __('Isi nama dan No. HP orang tua/wali (wajib), kemudian kamu masuk ke Beranda.'),
                        __('Lengkapi Biodata di menu profil (tempat & tanggal lahir, alamat, sekolah, golongan darah, kontak darurat).'),
                        __('Opsional: tambahkan email di Profil supaya bisa login dengan email.'),
                    ]],
                    ['title' => __('Absen harian (wajah + lokasi)'), 'steps' => [
                        __('Buka Absen, izinkan akses kamera dan lokasi saat diminta browser.'),
                        __('Pertama kali, daftarkan wajah dengan mengikuti petunjuk di layar.'),
                        __('Pastikan berada di area kampus, lalu ambil foto dan kirim. Absen hanya bisa pada hari & jam yang ditentukan angkatan.'),
                        __('Absen sebelum batas tepat waktu mendapat poin. Lewat batas itu absen tetap bisa, tetapi tercatat Terlambat dan poin berkurang. Bila ditolak, hubungi pengajar/pendamping.'),
                        __('Absen sudah ditutup atau lupa absen? Di halaman Absen tekan Ajukan untuk (tanggal), tulis alasan, lalu ambil swafoto di lokasi. Bisa untuk hari ini setelah absen ditutup dan s.d. 2 hari setelahnya. Bila disetujui pengajar, absen tercatat Terlambat.'),
                    ]],
                    ['title' => __('Kelas: kode sesi, materi, tugas, quiz'), 'steps' => [
                        __('Saat sesi berlangsung, buka Input Kode Sesi lalu ketik 6 karakter dari pengajar atau pindai QR di layar.'),
                        __('Materi sesi ada di Materi; tugas di Tugas — kumpulkan sebelum tenggat (teks, berkas, foto, atau rekaman suara).'),
                        __('Kerjakan quiz di Quiz & Ujian. Perhatikan sisa waktu; jawaban terkumpul otomatis saat waktu habis. Quiz yang sudah kamu kerjakan atau sudah ditutup, beserta nilainya, ada di tombol Selesai.'),
                        __('Lihat nilai, grafik perkembangan, dan masukan pengajar di Nilai & Masukan.'),
                    ]],
                    ['title' => __('Izin dan sakit'), 'steps' => [
                        __('Tidak bisa ikut kelas? Ajukan di Izin / Sakit beserta alasan dan lampiran (mis. surat dokter).'),
                        __('Merasa tidak enak badan di asrama: buka Lapor Sakit. Untuk keadaan darurat tekan tombol darurat agar petugas segera datang.'),
                    ]],
                    ['title' => __('Konsumsi'), 'steps' => [
                        __('Saat makanan siap, kamu mendapat notifikasi jam dan tempat pengambilan.'),
                        __('Buka Konsumsi, pilih jadwal yang sedang dibuka, lalu tanda tangan di layar sebagai tanda terima. Satu kali per jadwal.'),
                        __('Tanda tangan sendiri menambah poin. Peserta yang tidak tinggal di asrama hanya menerima jenis konsumsi tertentu.'),
                    ]],
                    ['title' => __('Asrama (bagi yang tinggal di asrama)'), 'steps' => [
                        __('Absen Asrama setiap malam pada jam yang ditentukan; lewat jendela absen masih bisa sampai batas terlambat, tetapi tercatat Terlambat dan poin berkurang.'),
                        __('Izin Keluar diajukan beberapa jam sebelumnya dan disetujui pengelola asrama atau admin program; pulang/menginap perlu persetujuan wali dulu. Tunjukkan QR izin ke petugas saat keluar dan kembali.'),
                        __('Sampaikan kerusakan atau kebutuhan kamar di Keluhan Asrama.'),
                    ]],
                    ['title' => __('Poin, rating, dan survei'), 'steps' => [
                        __('Poin bertambah dari absen, kode sesi, tugas, quiz, tanda terima konsumsi, absen asrama, dan poin tambahan dari pengajar; berkurang bila terlambat absen atau melanggar aturan. Lihat di Poin & Lencana (filter Pengurangan) dan Peringkat.'),
                        __('Isi Rating Mingguan untuk vendor makanan dan pengajar, serta Survei yang dibagikan tim kerja.'),
                        __('Bagikan kode di Wali Saya supaya orang tua/wali bisa memantau perkembanganmu.'),
                    ]],
                ],
            ],
            'guardian' => [
                'title' => __('Orang tua / wali'),
                'icon' => 'user-group',
                'intro' => __('Pantau kehadiran, nilai, dan izin anak dari HP.'),
                'topics' => [
                    ['title' => __('Mendaftar dan menghubungkan anak'), 'steps' => [
                        __('Daftar lewat tautan undangan dari panitia atau anak, lalu login dengan No. HP.'),
                        __('Buka Hubungkan Anak dan masukkan kode dari panitia atau dari menu Wali Saya milik anak.'),
                        __('Hubungan wali diverifikasi admin program sebelum data anak tampil.'),
                    ]],
                    ['title' => __('Memantau anak'), 'steps' => [
                        __('Ringkasan Anak: kehadiran hari ini, nilai terbaru, dan catatan penting.'),
                        __('Kehadiran: riwayat absen harian dan sesi; Nilai & Catatan: penilaian mingguan/bulanan dan masukan pengajar.'),
                        __('Notifikasi dikirim saat anak tidak hadir, penilaian terbit, atau ada pengumuman.'),
                    ]],
                    ['title' => __('Persetujuan izin'), 'steps' => [
                        __('Izin keluar asrama untuk pulang atau menginap menunggu persetujuan Anda di Persetujuan Izin.'),
                        __('Setujui atau tolak; petugas asrama baru bisa melepas anak setelah izin disetujui.'),
                    ]],
                ],
            ],
            'teacher' => [
                'title' => __('Pengajar'),
                'icon' => 'presentation-chart-bar',
                'intro' => __('Kelas bisa diajar beberapa pengajar; semua pengajar kelas punya akses yang sama.'),
                'topics' => [
                    ['title' => __('Sesi belajar dan kehadiran'), 'steps' => [
                        __('Buka Sesi Belajar, jadwalkan sesi (bisa beberapa sekaligus), lalu Mulai sesi saat kelas dimulai.'),
                        __('Tampilkan kode kehadiran (mode proyektor) agar peserta memasukkannya di HP; kode berganti otomatis.'),
                        __('Tandai manual peserta yang hadir tanpa HP, izin, atau sakit, lalu Akhiri sesi.'),
                        __('Kehadiran mengajar Anda tercatat otomatis bila Anda membuat kode sesi dan ada peserta yang masuk. Rekap sesi & jam mengajar ada di Mengajar → Laporan Mengajar (bisa diunduh Excel).'),
                        __('Absen harian peserta yang perlu ditinjau ada di Pendampingan → Absen Harian, termasuk Pengajuan absen terlambat (swafoto, alasan, dan tanda peringatan bila wajah/lokasi tidak cocok): Setujui = tercatat Terlambat, Tolak wajib beralasan.'),
                    ]],
                    ['title' => __('Penilaian sesi dan periodik'), 'steps' => [
                        __('Di halaman sesi, tambahkan komponen penilaian (aspek, bobot, skor maksimal) atau pakai templat, lalu input skor peserta.'),
                        __('Tulis catatan perkembangan per peserta; pilih apakah wali boleh melihatnya.'),
                        __('Penilaian Periodik: (1) pilih kelas & periode, (2) Atur aspek yang dinilai untuk kelas itu, (3) isi nilai — pakai Isi saran nilai dan filter peserta (Belum dinilai/Draf/Terbit), (4) Simpan draf lalu Terbitkan.'),
                        __('Aspek yang belum ada (mis. Hanzi, Pengucapan) ditambahkan admin program di Master Data → Aspek Penilaian.'),
                    ]],
                    ['title' => __('Materi, tugas, dan quiz'), 'steps' => [
                        __('Unggah materi ke Bank Materi lalu tautkan ke sesi.'),
                        __('Buat Tugas dengan tenggat dan aturan terlambat, terbitkan, lalu nilai pengumpulan (bisa dengan umpan balik suara).'),
                        __('Susun soal di Bank Soal (bisa impor templat Excel), buat Quiz & Ujian, dan nilai jawaban esai di Perlu Dinilai. Daftar Quiz & Ujian dikelompokkan per minggu dengan minggu berjalan di atas; draf ada di tombol Draf, dan quiz yang sudah ditutup di tombol Sudah lewat.'),
                        __('Paling cepat dari halaman sesi: buka tab Quiz & test, tekan Pretest, Posttest, Quiz, atau Import Excel. Kelas, sesi, jadwal, dan judul sudah terisi; pengaturan yang jarang diubah ada di Pengaturan lain.'),
                        __('Di halaman quiz, tombol Tulis menambah soal baru langsung ke quiz (pilihan ganda, benar/salah, isian singkat, esai); soalnya juga tersimpan di bank soal. Quiz draf menampilkan langkah Isi soal → Cek poin & jadwal → Terbitkan.'),
                        __('Cara cepat membuat pretest/posttest: Quiz & Ujian → Import Excel → Unduh templat. Isi lembar Pengaturan dan Soal, pilih kelas, sesi, dan jadwal, lalu unggah. Quiz dibuat sebagai draf; periksa lalu Terbitkan. Post test dengan soal sama dibuat dengan tombol Duplikat.'),
                        __('Di detail quiz: Cetak membuka lembar siap cetak (lembar peserta tanpa kunci, lembar pengajar dengan kunci, atau hasil); Excel mengunduh soal + kunci, hasil, nilai per soal, dan jawaban tiap peserta.'),
                        __('Rekap & Rapor: centang beberapa quiz (mis. pretest pilihan ganda + esai) untuk menjumlahkan poinnya jadi satu nilai akhir dan peringkat; tab Rapor peserta berisi akumulasi semua penilaian dan bisa diunduh PDF.'),
                    ]],
                    ['title' => __('Poin peserta'), 'steps' => [
                        __('Mengajar → Poin Peserta: pilih kelas, komponen yang sudah disetujui, peserta, dan (opsional) tugas/quiz terkait, lalu Beri poin.'),
                        __('Butuh komponen baru (mis. "Juara quiz kosakata")? Tekan Ajukan komponen; admin meninjau poinnya sebelum bisa dipakai.'),
                    ]],
                    ['title' => __('Lainnya'), 'steps' => [
                        __('Tinjau pengajuan Izin / Sakit peserta kelas Anda.'),
                        __('Kirim pengumuman ke kelas lewat Kelola Pengumuman.'),
                        __('Lihat rating mingguan dari peserta di Rating Saya dan isi Survei yang ditujukan ke pengajar.'),
                        __('Bila akun Anda ditandai menerima konsumsi, tanda tangan penerimaan makan/snack di Konsumsi Saya, sama seperti peserta.'),
                    ]],
                ],
            ],
            'staff_consumption' => [
                'title' => __('Tim konsumsi'),
                'icon' => 'cake',
                'intro' => __('Tim konsumsi mencatat makanan yang datang; peserta menandatangani penerimaan di HP masing-masing.'),
                'topics' => [
                    ['title' => __('Jadwal makan'), 'steps' => [
                        __('Konsumsi → Jadwal Makan: atur rencana per hari (vendor, menu, jam ambil, porsi). Salin ke minggu depan untuk makan utama.'),
                        __('Isi & ubah massal: pilih rentang tanggal dan hari, centang waktu makan, atur vendor, jam, porsi (otomatis = jumlah penerima), dan menu (satu baris per hari, bergilir), lalu Proses. Jadwal yang sudah ada bisa dilewati atau diperbarui.'),
                        __('Di tab Ubah / hapus: pilih jadwal (rentang, waktu makan, vendor), centang perubahan (ganti vendor, geser/atur jam, porsi, menu), lalu Ubah — atau Hapus untuk hari libur. Jadwal yang sudah ada tanda terimanya tidak diubah.'),
                        __('Atur jenis konsumsi peserta tidak asrama dan tim pengajar/tim kerja penerima konsumsi lewat tombol Penerima konsumsi.'),
                    ]],
                    ['title' => __('Input konsumsi saat makanan datang'), 'steps' => [
                        __('Buka Input Konsumsi, pilih Input pada sarapan/makan siang/makan malam hari itu.'),
                        __('Pilih vendor, isi jumlah (pcs/dos), menu (satu per baris), jam siap diambil, dan tempat makanan tersedia.'),
                        __('Ambil foto menu dan foto total makanan, lalu Simpan. Peserta diberi tahu tepat pada jam siap.'),
                        __('Snack: tambahkan Snack pagi/Snack sore hanya bila snack tersedia hari itu.'),
                        __('Salah input? Buka lagi dan Ubah (sampai 7 hari ke belakang).'),
                    ]],
                    ['title' => __('Monitor dan penerimaan diwakilkan'), 'steps' => [
                        __('Monitor Makan menampilkan porsi diterima vs total dan daftar penerima yang belum mengambil (yang izin/sakit ditandai; tim pengajar/kerja diberi label).'),
                        __('Untuk peserta sakit atau di kamar, catat penerimaan diwakilkan dengan tanda tangan petugas dan catatan.'),
                        __('Makanan terlambat? Tekan Makanan terlambat di Monitor Makan (atau ikon jam di Jadwal Makan hari ini), pilih +15/+30/+60 menit atau jam baru. Peserta tetap bisa mengambil & tanda tangan sampai jam itu, bahkan setelah waktu ambil ditutup; yang belum mengambil diberi tahu.'),
                        __('Teruskan daftar Alergi & Pantangan ke vendor; pantau Rekap Rating Vendor tiap minggu.'),
                    ]],
                    ['title' => __('Laporan'), 'steps' => [
                        __('Laporan → Pusat Laporan: penerimaan konsumsi dan input konsumsi harian, mingguan, bulanan, atau rentang tanggal, lengkap dengan total per vendor; unduh Excel sebagai dasar pembayaran vendor.'),
                        __('Konsumsi diterima → Tanda terima + TTD (PDF): satu halaman per jadwal makan berisi tanda tangan tiap penerima dan alasan yang tidak menerima (izin, sakit, keluar asrama, alpa, tanpa keterangan); lebih dari 7 hari diunduh sebagai ZIP per minggu.'),
                        __('Laporan Input konsumsi menampilkan foto menu & foto total tiap input (filter Foto belum lengkap); di Excel foto ikut tersemat di lembar Foto konsumsi.'),
                    ]],
                ],
            ],
            'staff_dormitory' => [
                'title' => __('Pengelola asrama'),
                'icon' => 'home-modern',
                'intro' => __('Kelola kehadiran malam, izin keluar, dan kebutuhan kamar peserta asrama.'),
                'topics' => [
                    ['title' => __('Absen malam'), 'steps' => [
                        __('Peserta absen sendiri pada jendela waktu malam; konfirmasi atau tandai manual di Absen Malam.'),
                        __('Bila Konfirmasi otomatis absen asrama dinyalakan di Pengaturan Sistem, absen mandiri yang lolos verifikasi langsung terkonfirmasi (bertanda "otomatis"); Anda tinggal menangani yang ditolak atau belum absen.'),
                        __('Peserta yang tidak hadir ditandai; wali bisa diberi tahu otomatis (sesuai pengaturan).'),
                    ]],
                    ['title' => __('Izin keluar'), 'steps' => [
                        __('Setujui atau tolak pengajuan di Izin Keluar; izin pulang/menginap menunggu persetujuan wali terlebih dahulu.'),
                        __('Pindai QR Izin saat peserta keluar dan saat kembali; keterlambatan tercatat otomatis.'),
                    ]],
                    ['title' => __('Keluhan, inventaris, dan kesehatan'), 'steps' => [
                        __('Tangani Keluhan & Permintaan sampai selesai agar peserta mendapat kabar.'),
                        __('Catat kondisi barang per kamar di Inventaris Kamar.'),
                        __('Laporan Sakit dari peserta asrama tampil di menu Kesehatan untuk ditindaklanjuti.'),
                    ]],
                ],
            ],
            'staff_health' => [
                'title' => __('Petugas kesehatan'),
                'icon' => 'heart',
                'intro' => __('Tindak lanjuti laporan sakit peserta dengan cepat.'),
                'topics' => [
                    ['title' => __('Menangani laporan sakit'), 'steps' => [
                        __('Laporan baru dan tombol darurat dikirim sebagai notifikasi; buka Laporan Sakit.'),
                        __('Catat tindakan (periksa, obat, rujuk, istirahat) dan ubah status sampai selesai.'),
                        __('Bila perlu, ajukan makanan khusus; tim konsumsi melihatnya di Monitor Makan.'),
                        __('Data kesehatan bersifat rahasia dan hanya terlihat oleh petugas yang berwenang.'),
                    ]],
                ],
            ],
            'program_admin' => [
                'title' => __('Admin program'),
                'icon' => 'clipboard-document-list',
                'intro' => __('Menyiapkan data program, mengatur peserta, dan memantau jalannya kegiatan.'),
                'topics' => [
                    ['title' => __('Menyiapkan program'), 'steps' => [
                        __('Angkatan: tanggal program, target kehadiran, nilai lulus, serta hari & jam absen harian.'),
                        __('Lokasi: titik dan radius kampus/asrama untuk validasi absen. Bahasa dan Asrama & Kamar sesuai kebutuhan.'),
                        __('Kelas: pilih angkatan, bahasa, pengajar utama, dan pengajar lain.'),
                        __('Pengguna & Tim: buat akun pengajar, tim kerja (pilih unit), dan pimpinan; satu akun boleh punya beberapa role. Aktifkan Menerima konsumsi untuk tim yang ikut makan bersama peserta.'),
                    ]],
                    ['title' => __('Peserta'), 'steps' => [
                        __('Impor peserta dari templat Excel atau tambah satu per satu (wajib kontak orang tua/wali).'),
                        __('Centang banyak peserta untuk memindahkan/membagi rata kelas, mengisi kamar otomatis, menandai tidak asrama, atau reset kata sandi massal.'),
                        __('Verifikasi hubungan wali di menu Wali.'),
                    ]],
                    ['title' => __('Pendaftaran magang'), 'steps' => [
                        __('Pendaftaran Magang → Atur periode: isi tanggal buka dan tutup, kelas bahasa, syarat, dan dokumen. Formulir di halaman depan terbuka dan tertutup sendiri sesuai tanggal itu.'),
                        __('Buka satu pendaftar untuk membaca data dan dokumennya, lalu pilih Terima atau Belum diterima. Pendaftar melihat hasilnya di halaman cek status dengan kode dan No. HP.'),
                        __('Setelah diterima, pilih kelas lalu Buat akun peserta. Datanya terisi dari formulir; sampaikan kata sandi awal peserta lewat WhatsApp.'),
                    ]],
                    ['title' => __('Kegiatan dan poin'), 'steps' => [
                        __('Kelola Pengumuman untuk semua, per role, kelas, atau asrama.'),
                        __('Setujui atau tolak Izin Keluar asrama (bersama pengelola asrama) di Asrama → Izin Keluar.'),
                        __('Survei & Evaluasi: pakai templat sarana prasarana, pilih angkatan & responden, tentukan tenggat, lalu lihat hasilnya.'),
                        __('Komponen Poin: ubah poin aturan otomatis termasuk pengurang (terlambat absen harian/asrama, alpa, terlambat kembali), tambah komponen, dan setujui/tolak pengajuan pengajar. Level & lencana di Gamifikasi.'),
                        __('Aspek Penilaian (Master Data): tambah aspek penilaian periodik, umum atau khusus satu bahasa; tandai Bawaan agar otomatis dipakai kelas yang belum memilih. Aspek yang sudah berisi nilai hanya bisa dinonaktifkan.'),
                    ]],
                    ['title' => __('Memantau dan melapor'), 'steps' => [
                        __('Dashboard Eksekutif: grafik kehadiran, nilai, dan konsumsi dengan filter angkatan, kelas, dan rentang tanggal, serta daftar peserta yang perlu perhatian.'),
                        __('Pusat Laporan: absen harian, absen per sesi, konsumsi, input konsumsi, rekap nilai, dan laporan mengajar tiap pengajar; unduh Excel, Unduh PDF berkop (kop Poltekkes, tanggal & jam cetak di tiap halaman), atau Unduh semua laporan sekaligus dalam satu berkas.'),
                        __('Hapus peserta: centang peserta di Program → Peserta, lalu menu ⋮ di bilah bawah → Hapus peserta. Riwayatnya tetap tersimpan; pilih status Terhapus lalu Pulihkan bila salah hapus. NIS peserta terhapus bisa dipakai lagi.'),
                        __('Data dipotong sampai tanggal yang dipilih: bulanan dengan tanggal 6 Nov = 1–6 Nov. Butuh rentang lain? Pilih periode Rentang lalu isi Dari dan Sampai.'),
                    ]],
                ],
            ],
            'leader' => [
                'title' => __('Pimpinan'),
                'icon' => 'presentation-chart-line',
                'intro' => __('Akses baca saja untuk memantau program dan mengambil keputusan.'),
                'topics' => [
                    ['title' => __('Dashboard eksekutif'), 'steps' => [
                        __('Buka Dashboard Eksekutif; atur angkatan, kelas, dan rentang tanggal di bagian atas.'),
                        __('Baca ringkasan angka utama, tren kehadiran harian, sebaran status, rata-rata nilai per kelas, dan serapan konsumsi.'),
                        __('Bagian Perlu perhatian menampilkan peserta dengan kehadiran di bawah target atau nilai di bawah batas lulus.'),
                        __('Pilih satu peserta untuk melihat grafik kehadiran dan nilainya per minggu.'),
                    ]],
                    ['title' => __('Laporan'), 'steps' => [
                        __('Pusat Laporan: pilih jenis laporan dan periode (harian, mingguan, bulanan, rentang); data diambil sampai tanggal yang dipilih. Unduh Excel, Unduh PDF berkop untuk dicetak/dikirim, atau Unduh semua laporan untuk semua jenis sekaligus.'),
                        __('Rekap Rating Pengajar dan hasil Survei & Evaluasi juga bisa dibuka.'),
                        __('Rekap & Rapor Nilai: gabungan beberapa quiz per kelas dan rapor tiap peserta (Excel dan PDF).'),
                    ]],
                ],
            ],
            'super_admin' => [
                'title' => __('Super admin'),
                'icon' => 'shield-check',
                'intro' => __('Mengelola pengaturan sistem dan hak akses; memiliki semua akses admin program.'),
                'topics' => [
                    ['title' => __('Sistem'), 'steps' => [
                        __('Pengaturan Sistem: radius & ambang verifikasi wajah, jam bawaan absen, aturan asrama (termasuk Konfirmasi otomatis absen asrama), batas unggah, dan predikat nilai.'),
                        __('Role & Hak Akses: atur izin tiap role. Perubahan berlaku langsung untuk semua pengguna role tersebut.'),
                        __('Log Audit: telusuri siapa mengubah apa dan kapan.'),
                        __('Penyimpanan & cadangan (Pengaturan Sistem): pantau sisa disk VPS dan pemakaian Wokabulari, tekan Buat cadangan sekarang, lalu unduh berkas ZIP-nya dan simpan di luar server.'),
                    ]],
                ],
            ],
        ];
    }
}
