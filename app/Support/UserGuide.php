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
                'title' => 'Peserta',
                'icon' => 'academic-cap',
                'intro' => 'Semua kegiatan harian ada di menu bawah: Beranda, Absen, Kelas, Asrama/Konsumsi, dan Menu.',
                'topics' => [
                    ['title' => 'Masuk pertama kali', 'steps' => [
                        'Login memakai No. HP, email, atau NIS beserta kata sandi awal dari panitia.',
                        'Ganti kata sandi awal, lalu setujui persetujuan penggunaan data pribadi.',
                        'Isi nama dan No. HP orang tua/wali (wajib), kemudian kamu masuk ke Beranda.',
                        'Lengkapi Biodata di menu profil (tempat & tanggal lahir, alamat, sekolah, golongan darah, kontak darurat).',
                        'Opsional: tambahkan email di Profil supaya bisa login dengan email.',
                    ]],
                    ['title' => 'Absen harian (wajah + lokasi)', 'steps' => [
                        'Buka Absen, izinkan akses kamera dan lokasi saat diminta browser.',
                        'Pertama kali, daftarkan wajah dengan mengikuti petunjuk di layar.',
                        'Pastikan berada di area kampus, lalu ambil foto dan kirim. Absen hanya bisa pada hari & jam yang ditentukan angkatan.',
                        'Absen sebelum batas tepat waktu mendapat poin. Lewat batas itu absen tetap bisa, tetapi tercatat Terlambat dan poin berkurang. Bila ditolak, hubungi pengajar/pendamping.',
                        'Absen sudah ditutup atau lupa absen? Di halaman Absen tekan Ajukan untuk (tanggal), tulis alasan, lalu ambil swafoto di lokasi. Bisa untuk hari ini setelah absen ditutup dan s.d. 2 hari setelahnya. Bila disetujui pengajar, absen tercatat Terlambat.',
                    ]],
                    ['title' => 'Kelas: kode sesi, materi, tugas, quiz', 'steps' => [
                        'Saat sesi berlangsung, buka Input Kode Sesi lalu ketik 6 karakter dari pengajar atau pindai QR di layar.',
                        'Materi sesi ada di Materi; tugas di Tugas — kumpulkan sebelum tenggat (teks, berkas, foto, atau rekaman suara).',
                        'Kerjakan quiz di Quiz & Ujian. Perhatikan sisa waktu; jawaban terkumpul otomatis saat waktu habis. Quiz yang sudah kamu kerjakan atau sudah ditutup, beserta nilainya, ada di tombol Selesai.',
                        'Lihat nilai, grafik perkembangan, dan masukan pengajar di Nilai & Masukan.',
                    ]],
                    ['title' => 'Izin dan sakit', 'steps' => [
                        'Tidak bisa ikut kelas? Ajukan di Izin / Sakit beserta alasan dan lampiran (mis. surat dokter).',
                        'Merasa tidak enak badan di asrama: buka Lapor Sakit. Untuk keadaan darurat tekan tombol darurat agar petugas segera datang.',
                    ]],
                    ['title' => 'Konsumsi', 'steps' => [
                        'Saat makanan siap, kamu mendapat notifikasi jam dan tempat pengambilan.',
                        'Buka Konsumsi, pilih jadwal yang sedang dibuka, lalu tanda tangan di layar sebagai tanda terima. Satu kali per jadwal.',
                        'Tanda tangan sendiri menambah poin. Peserta yang tidak tinggal di asrama hanya menerima jenis konsumsi tertentu.',
                    ]],
                    ['title' => 'Asrama (bagi yang tinggal di asrama)', 'steps' => [
                        'Absen Asrama setiap malam pada jam yang ditentukan; lewat jendela absen masih bisa sampai batas terlambat, tetapi tercatat Terlambat dan poin berkurang.',
                        'Izin Keluar diajukan beberapa jam sebelumnya dan disetujui pengelola asrama atau admin program; pulang/menginap perlu persetujuan wali dulu. Tunjukkan QR izin ke petugas saat keluar dan kembali.',
                        'Sampaikan kerusakan atau kebutuhan kamar di Keluhan Asrama.',
                    ]],
                    ['title' => 'Poin, rating, dan survei', 'steps' => [
                        'Poin bertambah dari absen, kode sesi, tugas, quiz, tanda terima konsumsi, absen asrama, dan poin tambahan dari pengajar; berkurang bila terlambat absen atau melanggar aturan. Lihat di Poin & Lencana (filter Pengurangan) dan Peringkat.',
                        'Isi Rating Mingguan untuk vendor makanan dan pengajar, serta Survei yang dibagikan tim kerja.',
                        'Bagikan kode di Wali Saya supaya orang tua/wali bisa memantau perkembanganmu.',
                    ]],
                ],
            ],
            'guardian' => [
                'title' => 'Orang tua / wali',
                'icon' => 'user-group',
                'intro' => 'Pantau kehadiran, nilai, dan izin anak dari HP.',
                'topics' => [
                    ['title' => 'Mendaftar dan menghubungkan anak', 'steps' => [
                        'Daftar lewat tautan undangan dari panitia atau anak, lalu login dengan No. HP.',
                        'Buka Hubungkan Anak dan masukkan kode dari panitia atau dari menu Wali Saya milik anak.',
                        'Hubungan wali diverifikasi admin program sebelum data anak tampil.',
                    ]],
                    ['title' => 'Memantau anak', 'steps' => [
                        'Ringkasan Anak: kehadiran hari ini, nilai terbaru, dan catatan penting.',
                        'Kehadiran: riwayat absen harian dan sesi; Nilai & Catatan: penilaian mingguan/bulanan dan masukan pengajar.',
                        'Notifikasi dikirim saat anak tidak hadir, penilaian terbit, atau ada pengumuman.',
                    ]],
                    ['title' => 'Persetujuan izin', 'steps' => [
                        'Izin keluar asrama untuk pulang atau menginap menunggu persetujuan Anda di Persetujuan Izin.',
                        'Setujui atau tolak; petugas asrama baru bisa melepas anak setelah izin disetujui.',
                    ]],
                ],
            ],
            'teacher' => [
                'title' => 'Pengajar',
                'icon' => 'presentation-chart-bar',
                'intro' => 'Kelas bisa diajar beberapa pengajar; semua pengajar kelas punya akses yang sama.',
                'topics' => [
                    ['title' => 'Sesi belajar dan kehadiran', 'steps' => [
                        'Buka Sesi Belajar, jadwalkan sesi (bisa beberapa sekaligus), lalu Mulai sesi saat kelas dimulai.',
                        'Tampilkan kode kehadiran (mode proyektor) agar peserta memasukkannya di HP; kode berganti otomatis.',
                        'Tandai manual peserta yang hadir tanpa HP, izin, atau sakit, lalu Akhiri sesi.',
                        'Kehadiran mengajar Anda tercatat otomatis bila Anda membuat kode sesi dan ada peserta yang masuk. Rekap sesi & jam mengajar ada di Mengajar → Laporan Mengajar (bisa diunduh Excel).',
                        'Absen harian peserta yang perlu ditinjau ada di Pendampingan → Absen Harian, termasuk Pengajuan absen terlambat (swafoto, alasan, dan tanda peringatan bila wajah/lokasi tidak cocok): Setujui = tercatat Terlambat, Tolak wajib beralasan.',
                    ]],
                    ['title' => 'Penilaian sesi dan periodik', 'steps' => [
                        'Di halaman sesi, tambahkan komponen penilaian (aspek, bobot, skor maksimal) atau pakai templat, lalu input skor peserta.',
                        'Tulis catatan perkembangan per peserta; pilih apakah wali boleh melihatnya.',
                        'Penilaian Periodik: (1) pilih kelas & periode, (2) Atur aspek yang dinilai untuk kelas itu, (3) isi nilai — pakai Isi saran nilai dan filter peserta (Belum dinilai/Draf/Terbit), (4) Simpan draf lalu Terbitkan.',
                        'Aspek yang belum ada (mis. Hanzi, Pengucapan) ditambahkan admin program di Master Data → Aspek Penilaian.',
                    ]],
                    ['title' => 'Materi, tugas, dan quiz', 'steps' => [
                        'Unggah materi ke Bank Materi lalu tautkan ke sesi.',
                        'Buat Tugas dengan tenggat dan aturan terlambat, terbitkan, lalu nilai pengumpulan (bisa dengan umpan balik suara).',
                        'Susun soal di Bank Soal (bisa impor templat Excel), buat Quiz & Ujian, dan nilai jawaban esai di Perlu Dinilai. Daftar Quiz & Ujian dikelompokkan per minggu dengan minggu berjalan di atas; draf ada di tombol Draf, dan quiz yang sudah ditutup di tombol Sudah lewat.',
                        'Paling cepat dari halaman sesi: buka tab Quiz & test, tekan Pretest, Posttest, Quiz, atau Import Excel. Kelas, sesi, jadwal, dan judul sudah terisi; pengaturan yang jarang diubah ada di Pengaturan lain.',
                        'Di halaman quiz, tombol Tulis menambah soal baru langsung ke quiz (pilihan ganda, benar/salah, isian singkat, esai); soalnya juga tersimpan di bank soal. Quiz draf menampilkan langkah Isi soal → Cek poin & jadwal → Terbitkan.',
                        'Cara cepat membuat pretest/posttest: Quiz & Ujian → Import Excel → Unduh templat. Isi lembar Pengaturan dan Soal, pilih kelas, sesi, dan jadwal, lalu unggah. Quiz dibuat sebagai draf; periksa lalu Terbitkan. Post test dengan soal sama dibuat dengan tombol Duplikat.',
                        'Di detail quiz: Cetak membuka lembar siap cetak (lembar peserta tanpa kunci, lembar pengajar dengan kunci, atau hasil); Excel mengunduh soal + kunci, hasil, nilai per soal, dan jawaban tiap peserta.',
                        'Rekap & Rapor: centang beberapa quiz (mis. pretest pilihan ganda + esai) untuk menjumlahkan poinnya jadi satu nilai akhir dan peringkat; tab Rapor peserta berisi akumulasi semua penilaian dan bisa diunduh PDF.',
                    ]],
                    ['title' => 'Poin peserta', 'steps' => [
                        'Mengajar → Poin Peserta: pilih kelas, komponen yang sudah disetujui, peserta, dan (opsional) tugas/quiz terkait, lalu Beri poin.',
                        'Butuh komponen baru (mis. "Juara quiz kosakata")? Tekan Ajukan komponen; admin meninjau poinnya sebelum bisa dipakai.',
                    ]],
                    ['title' => 'Lainnya', 'steps' => [
                        'Tinjau pengajuan Izin / Sakit peserta kelas Anda.',
                        'Kirim pengumuman ke kelas lewat Kelola Pengumuman.',
                        'Lihat rating mingguan dari peserta di Rating Saya dan isi Survei yang ditujukan ke pengajar.',
                        'Bila akun Anda ditandai menerima konsumsi, tanda tangan penerimaan makan/snack di Konsumsi Saya, sama seperti peserta.',
                    ]],
                ],
            ],
            'staff_consumption' => [
                'title' => 'Tim konsumsi',
                'icon' => 'cake',
                'intro' => 'Tim konsumsi mencatat makanan yang datang; peserta menandatangani penerimaan di HP masing-masing.',
                'topics' => [
                    ['title' => 'Jadwal makan', 'steps' => [
                        'Konsumsi → Jadwal Makan: atur rencana per hari (vendor, menu, jam ambil, porsi). Salin ke minggu depan untuk makan utama.',
                        'Isi & ubah massal: pilih rentang tanggal dan hari, centang waktu makan, atur vendor, jam, porsi (otomatis = jumlah penerima), dan menu (satu baris per hari, bergilir), lalu Proses. Jadwal yang sudah ada bisa dilewati atau diperbarui.',
                        'Di tab Ubah / hapus: pilih jadwal (rentang, waktu makan, vendor), centang perubahan (ganti vendor, geser/atur jam, porsi, menu), lalu Ubah — atau Hapus untuk hari libur. Jadwal yang sudah ada tanda terimanya tidak diubah.',
                        'Atur jenis konsumsi peserta tidak asrama dan tim pengajar/tim kerja penerima konsumsi lewat tombol Penerima konsumsi.',
                    ]],
                    ['title' => 'Input konsumsi saat makanan datang', 'steps' => [
                        'Buka Input Konsumsi, pilih Input pada sarapan/makan siang/makan malam hari itu.',
                        'Pilih vendor, isi jumlah (pcs/dos), menu (satu per baris), jam siap diambil, dan tempat makanan tersedia.',
                        'Ambil foto menu dan foto total makanan, lalu Simpan. Peserta diberi tahu tepat pada jam siap.',
                        'Snack: tambahkan Snack pagi/Snack sore hanya bila snack tersedia hari itu.',
                        'Salah input? Buka lagi dan Ubah (sampai 7 hari ke belakang).',
                    ]],
                    ['title' => 'Monitor dan penerimaan diwakilkan', 'steps' => [
                        'Monitor Makan menampilkan porsi diterima vs total dan daftar penerima yang belum mengambil (yang izin/sakit ditandai; tim pengajar/kerja diberi label).',
                        'Untuk peserta sakit atau di kamar, catat penerimaan diwakilkan dengan tanda tangan petugas dan catatan.',
                        'Makanan terlambat? Tekan Makanan terlambat di Monitor Makan (atau ikon jam di Jadwal Makan hari ini), pilih +15/+30/+60 menit atau jam baru. Peserta tetap bisa mengambil & tanda tangan sampai jam itu, bahkan setelah waktu ambil ditutup; yang belum mengambil diberi tahu.',
                        'Teruskan daftar Alergi & Pantangan ke vendor; pantau Rekap Rating Vendor tiap minggu.',
                    ]],
                    ['title' => 'Laporan', 'steps' => [
                        'Laporan → Pusat Laporan: penerimaan konsumsi dan input konsumsi harian, mingguan, bulanan, atau rentang tanggal, lengkap dengan total per vendor; unduh Excel sebagai dasar pembayaran vendor.',
                        'Konsumsi diterima → Tanda terima + TTD (PDF): satu halaman per jadwal makan berisi tanda tangan tiap penerima dan alasan yang tidak menerima (izin, sakit, keluar asrama, alpa, tanpa keterangan); lebih dari 7 hari diunduh sebagai ZIP per minggu.',
                        'Laporan Input konsumsi menampilkan foto menu & foto total tiap input (filter Foto belum lengkap); di Excel foto ikut tersemat di lembar Foto konsumsi.',
                    ]],
                ],
            ],
            'staff_dormitory' => [
                'title' => 'Pengelola asrama',
                'icon' => 'home-modern',
                'intro' => 'Kelola kehadiran malam, izin keluar, dan kebutuhan kamar peserta asrama.',
                'topics' => [
                    ['title' => 'Absen malam', 'steps' => [
                        'Peserta absen sendiri pada jendela waktu malam; konfirmasi atau tandai manual di Absen Malam.',
                        'Bila Konfirmasi otomatis absen asrama dinyalakan di Pengaturan Sistem, absen mandiri yang lolos verifikasi langsung terkonfirmasi (bertanda "otomatis"); Anda tinggal menangani yang ditolak atau belum absen.',
                        'Peserta yang tidak hadir ditandai; wali bisa diberi tahu otomatis (sesuai pengaturan).',
                    ]],
                    ['title' => 'Izin keluar', 'steps' => [
                        'Setujui atau tolak pengajuan di Izin Keluar; izin pulang/menginap menunggu persetujuan wali terlebih dahulu.',
                        'Pindai QR Izin saat peserta keluar dan saat kembali; keterlambatan tercatat otomatis.',
                    ]],
                    ['title' => 'Keluhan, inventaris, dan kesehatan', 'steps' => [
                        'Tangani Keluhan & Permintaan sampai selesai agar peserta mendapat kabar.',
                        'Catat kondisi barang per kamar di Inventaris Kamar.',
                        'Laporan Sakit dari peserta asrama tampil di menu Kesehatan untuk ditindaklanjuti.',
                    ]],
                ],
            ],
            'staff_health' => [
                'title' => 'Petugas kesehatan',
                'icon' => 'heart',
                'intro' => 'Tindak lanjuti laporan sakit peserta dengan cepat.',
                'topics' => [
                    ['title' => 'Menangani laporan sakit', 'steps' => [
                        'Laporan baru dan tombol darurat dikirim sebagai notifikasi; buka Laporan Sakit.',
                        'Catat tindakan (periksa, obat, rujuk, istirahat) dan ubah status sampai selesai.',
                        'Bila perlu, ajukan makanan khusus; tim konsumsi melihatnya di Monitor Makan.',
                        'Data kesehatan bersifat rahasia dan hanya terlihat oleh petugas yang berwenang.',
                    ]],
                ],
            ],
            'program_admin' => [
                'title' => 'Admin program',
                'icon' => 'clipboard-document-list',
                'intro' => 'Menyiapkan data program, mengatur peserta, dan memantau jalannya kegiatan.',
                'topics' => [
                    ['title' => 'Menyiapkan program', 'steps' => [
                        'Angkatan: tanggal program, target kehadiran, nilai lulus, serta hari & jam absen harian.',
                        'Lokasi: titik dan radius kampus/asrama untuk validasi absen. Bahasa dan Asrama & Kamar sesuai kebutuhan.',
                        'Kelas: pilih angkatan, bahasa, pengajar utama, dan pengajar lain.',
                        'Pengguna & Tim: buat akun pengajar, tim kerja (pilih unit), dan pimpinan; satu akun boleh punya beberapa role. Aktifkan Menerima konsumsi untuk tim yang ikut makan bersama peserta.',
                    ]],
                    ['title' => 'Peserta', 'steps' => [
                        'Impor peserta dari templat Excel atau tambah satu per satu (wajib kontak orang tua/wali).',
                        'Centang banyak peserta untuk memindahkan/membagi rata kelas, mengisi kamar otomatis, menandai tidak asrama, atau reset kata sandi massal.',
                        'Verifikasi hubungan wali di menu Wali.',
                    ]],
                    ['title' => 'Kegiatan dan poin', 'steps' => [
                        'Kelola Pengumuman untuk semua, per role, kelas, atau asrama.',
                        'Setujui atau tolak Izin Keluar asrama (bersama pengelola asrama) di Asrama → Izin Keluar.',
                        'Survei & Evaluasi: pakai templat sarana prasarana, pilih angkatan & responden, tentukan tenggat, lalu lihat hasilnya.',
                        'Komponen Poin: ubah poin aturan otomatis termasuk pengurang (terlambat absen harian/asrama, alpa, terlambat kembali), tambah komponen, dan setujui/tolak pengajuan pengajar. Level & lencana di Gamifikasi.',
                        'Aspek Penilaian (Master Data): tambah aspek penilaian periodik, umum atau khusus satu bahasa; tandai Bawaan agar otomatis dipakai kelas yang belum memilih. Aspek yang sudah berisi nilai hanya bisa dinonaktifkan.',
                    ]],
                    ['title' => 'Memantau dan melapor', 'steps' => [
                        'Dashboard Eksekutif: grafik kehadiran, nilai, dan konsumsi dengan filter angkatan, kelas, dan rentang tanggal, serta daftar peserta yang perlu perhatian.',
                        'Pusat Laporan: absen harian, absen per sesi, konsumsi, input konsumsi, rekap nilai, dan laporan mengajar tiap pengajar; unduh Excel, Unduh PDF berkop (kop Poltekkes, tanggal & jam cetak di tiap halaman), atau Unduh semua laporan sekaligus dalam satu berkas.',
                        'Hapus peserta: centang peserta di Program → Peserta, lalu menu ⋮ di bilah bawah → Hapus peserta. Riwayatnya tetap tersimpan; pilih status Terhapus lalu Pulihkan bila salah hapus. NIS peserta terhapus bisa dipakai lagi.',
                        'Data dipotong sampai tanggal yang dipilih: bulanan dengan tanggal 6 Nov = 1–6 Nov. Butuh rentang lain? Pilih periode Rentang lalu isi Dari dan Sampai.',
                    ]],
                ],
            ],
            'leader' => [
                'title' => 'Pimpinan',
                'icon' => 'presentation-chart-line',
                'intro' => 'Akses baca saja untuk memantau program dan mengambil keputusan.',
                'topics' => [
                    ['title' => 'Dashboard eksekutif', 'steps' => [
                        'Buka Dashboard Eksekutif; atur angkatan, kelas, dan rentang tanggal di bagian atas.',
                        'Baca ringkasan angka utama, tren kehadiran harian, sebaran status, rata-rata nilai per kelas, dan serapan konsumsi.',
                        'Bagian Perlu perhatian menampilkan peserta dengan kehadiran di bawah target atau nilai di bawah batas lulus.',
                        'Pilih satu peserta untuk melihat grafik kehadiran dan nilainya per minggu.',
                    ]],
                    ['title' => 'Laporan', 'steps' => [
                        'Pusat Laporan: pilih jenis laporan dan periode (harian, mingguan, bulanan, rentang); data diambil sampai tanggal yang dipilih. Unduh Excel, Unduh PDF berkop untuk dicetak/dikirim, atau Unduh semua laporan untuk semua jenis sekaligus.',
                        'Rekap Rating Pengajar dan hasil Survei & Evaluasi juga bisa dibuka.',
                        'Rekap & Rapor Nilai: gabungan beberapa quiz per kelas dan rapor tiap peserta (Excel dan PDF).',
                    ]],
                ],
            ],
            'super_admin' => [
                'title' => 'Super admin',
                'icon' => 'shield-check',
                'intro' => 'Mengelola pengaturan sistem dan hak akses; memiliki semua akses admin program.',
                'topics' => [
                    ['title' => 'Sistem', 'steps' => [
                        'Pengaturan Sistem: radius & ambang verifikasi wajah, jam bawaan absen, aturan asrama (termasuk Konfirmasi otomatis absen asrama), batas unggah, dan predikat nilai.',
                        'Role & Hak Akses: atur izin tiap role. Perubahan berlaku langsung untuk semua pengguna role tersebut.',
                        'Log Audit: telusuri siapa mengubah apa dan kapan.',
                        'Penyimpanan & cadangan (Pengaturan Sistem): pantau sisa disk VPS dan pemakaian Wokabulari, tekan Buat cadangan sekarang, lalu unduh berkas ZIP-nya dan simpan di luar server.',
                    ]],
                ],
            ],
        ];
    }
}
