# Catatan Versi Wokabulari

Versi ditampilkan di halaman login dan menu aplikasi (`config/wokabulari.php` → `version`).
Aturan penomoran: **patch** (1.0.x) perbaikan, **minor** (1.x.0) fitur baru, **major** (x.0.0) perubahan besar.

## 1.45.0 — 30 Desember 2026

- **Kelas bahasa Korea.** Korea kini ada di daftar bahasa bersama Inggris, Mandarin, Jepang, dan Jerman, dengan ujian acuan TOPIK/EPS-TOPIK dan bacaan romanisasi di atas hangeul. Admin program bisa membuat kelasnya di *Data Master → Kelas*, dan pendaftaran magang bisa membuka kelas Korea.
  - **Kosakata harian Korea** langsung terisi 133 kata awal (salam, angka, keluarga, tubuh, rumah sakit, merawat lansia, tempat kerja) dan bisa ditambah atau diubah di *Bank Kosakata*. Tombol dengar memakai suara Korea bila perangkat punya.
  - **Nilai otomatis** kini mengenali huruf Korea dan Jepang. Sebelumnya kata kunci esai berhuruf hangeul atau kana tidak pernah cocok.
- **Tampilan bahasa Korea (한국어).** Pilihan bahasa di *Pengaturan → Tampilan* dan di halaman masuk kini Indonesia, English, dan 한국어. Halaman depan dan formulir pendaftaran magang tersedia dalam empat bahasa. Tanggal, jam, dan durasi mengikuti cara tulis Korea. Laporan PDF dan Excel tetap berbahasa Indonesia.
- **Halaman Nilai dan tab N-Gain** tidak lagi gagal terbuka di tampilan bahasa Inggris bila peserta sudah punya hasil pretest dan posttest.
- **Pilihan mode *Perangkat*** di *Pengaturan → Tampilan* kini tersimpan. Sebelumnya tampilan kembali ke mode terang setelah halaman dimuat ulang.
- **Perbaikan bahasa.** Beberapa potongan teks yang masih berbahasa Indonesia di tampilan Inggris sudah diterjemahkan (isi halaman Panduan, tombol kamera absen, grafik dasbor pimpinan, pengurangan poin, nama pengajar pendamping, dan nama isian pada pesan galat). Undangan untuk orang tua atau wali selalu dikirim dalam bahasa Indonesia, apa pun bahasa tampilan pengirimnya.

## 1.44.0 — 24 Desember 2026

- **Arsip angkatan.** Di *Data Master → Angkatan*, admin program bisa mengarsipkan angkatan yang sudah selesai. Tidak ada data kegiatan yang dihapus.
  - **Sebelum mengarsipkan**, aplikasi menampilkan yang masih terbuka: izin menunggu persetujuan, penilaian draf, tugas atau quiz belum dinilai, dan laporan sakit yang belum ditutup.
  - **Setelah diarsipkan**, sesi, absen, tugas, quiz, dan penilaian hanya bisa dibaca. Bila ada yang perlu diperbaiki, angkatan bisa diaktifkan lagi.
  - **Asrama:** peserta dicatat keluar kamar pada tanggal yang dipilih, sehingga kamarnya kosong untuk angkatan berikutnya dan pengingat absen malam berhenti. Catatan malam yang dibuat otomatis sejak tanggal itu dihapus.
- **Data angkatan lama tetap bisa dibuka.** Halaman Sesi, Tugas, Quiz, Penilaian Periodik, Rekap Nilai, Absen Harian, Peringkat, dan Peserta punya pilihan **Arsip**. Halaman langsung menuju minggu atau hari terakhir angkatan itu. Bila tidak ada angkatan aktif, arsip terakhir langsung tampil.
  - **Peserta angkatan lama** tetap bisa masuk untuk melihat nilai, hasil quiz, absen, poin, dan peringkat kelasnya.
  - **Dasbor pimpinan dan Laporan** ikut pindah ke masa angkatan yang dipilih, tidak lagi kosong.
  - **Rekap rating** punya pilihan *1 tahun terakhir*.
- **Siap untuk angkatan berikutnya.** Konsumsi, absen malam, dan pengingat rating hanya menghitung peserta angkatan aktif. Riwayat makan dan malam asrama tanggal lama tetap menampilkan peserta pada masa itu.

## 1.43.0 — 24 Desember 2026

- **Formulir pendaftaran kelas magang.** Pendaftar mengisi formulir dari halaman depan (`/daftar-magang`) tanpa akun, dalam bahasa Indonesia, Inggris, atau Jepang. Setelah terkirim, pendaftar mendapat kode seperti `MG-7KQ2XR`.
  - **Isinya:** kelas bahasa dan pengalaman belajarnya, nama, No. HP, email, tanggal lahir, jenis kelamin, asal sekolah/kampus/tempat kerja, jurusan, alasan mendaftar, dan dokumen yang diminta. Pendaftar di bawah 18 tahun wajib mengisi data dan persetujuan orang tua atau wali.
  - **Cek status** di `/daftar-magang/status` dengan kode dan No. HP: menunggu seleksi, diterima, atau belum diterima.
- **Menu baru *Program → Pendaftaran Magang*** untuk admin program.
  - **Atur periode:** nama, tanggal buka dan tutup, kelas bahasa yang dibuka, usia minimal, syarat, dan daftar dokumen (wajib atau opsional). Formulir terbuka dan tertutup sendiri sesuai tanggal. Selama tanggal kosong, halaman depan tetap menulis *Pendaftaran belum dibuka*.
  - **Seleksi:** cari dan saring pendaftar, buka dokumen, terima atau tolak dengan catatan panitia, dan unduh Excel. Pimpinan bisa melihat, tidak bisa mengubah.
  - **Buat akun peserta** dengan satu tombol setelah pendaftar diterima: panitia memilih kelas, data lain diambil dari formulir.
- **Perbaikan keamanan halaman umum.** Isian absen QR tidak bisa lagi terbaca sebagai rumus di Excel, dan isian formulir umum tidak ikut ke alamat halaman bila tombol kirim ditekan sebelum halaman selesai dimuat.

## 1.42.0 — 24 Desember 2026

- **Belanga 3D di halaman depan.** Belanga dari logo Wokabulari kini tampil tiga dimensi, dengan kata Mandarin, Jepang, Inggris, dan Jerman yang naik berputar dari kuahnya. Ketuk satu kata untuk membalik balonnya dan melihat artinya, tekan *Dengar* untuk mendengar ucapannya (bila perangkat punya suara bahasa itu), atau geser untuk memutar belanga. Gerakannya bisa dihentikan.
- **Isi halaman depan lebih lengkap:** perjalanan belajar Angkatan 1, sehari bersama Wokabulari, jumlah hari belajar, dan tanya jawab. Bila tidak ada kelas berjalan, kelas yang terakhir selesai tampil lengkap dengan angkanya.
- **Logo:** Poltekkes Kemenkes Manado dan *Bergerak, Inovatif, Berdampak* tampil di bagian atas; BP3MI Sulawesi Utara pindah ke bagian *Mitra program*.

## 1.41.0 — 23 Desember 2026

- **Halaman depan untuk umum.** Alamat utama Wokabulari kini membuka halaman perkenalan, bukan langsung halaman masuk. Pengguna yang sudah masuk tetap langsung ke Beranda.
  - **Kelas yang sedang berjalan** diambil otomatis dari data angkatan dan kelas: bahasa, tingkat, periode, jumlah peserta, dan jumlah sesi selesai. Tidak ada nama peserta atau pengajar. Bila tidak ada kelas berjalan, halaman menyebut kelas yang terakhir selesai.
  - **Kelas bahasa untuk magang** diumumkan dengan status *Pendaftaran belum dibuka*. Tombol daftarnya belum aktif.
  - **Tiga bahasa** lewat tombol di kanan atas: Indonesia (bawaan), English, dan 日本語. Tautan seperti `/?lang=ja` bisa dibagikan langsung. Bahasa Jepang hanya untuk halaman depan; halaman lain tampil dalam bahasa Inggris bila tamu memilih 日本語.
  - **Kutipan peserta** dari survei penutupan Angkatan 1, tanpa nama.

## 1.40.1 — 21 Desember 2026

- **Pesan kamera, GPS, dan rekaman suara kini ikut bahasa Inggris.** Petunjuk verifikasi wajah (kedip, menoleh, pengambilan sampel), pesan izin kamera/lokasi/mikrofon, gagal unggah foto dokumentasi, pemindai QR, dan tulisan *LENCANA BARU* di kartu lencana kini tampil dalam bahasa Inggris bila pengguna memilih English. Ini melengkapi catatan 1.39.0.
- **Peringatan terlambat di halaman Absen** tidak lagi bercampur bahasa (sebelumnya "… recorded as LATE dan poin berkurang …").
- **Form izin/sakit di HP kecil (360 px):** kolom tanggal *Dari* dan *Sampai* kini bersusun ke bawah sehingga tanggal terbaca utuh. Di layar lebar tetap berdampingan.

## 1.40.0 — 21 Desember 2026

- **Unduh laporan hasil survei.** Halaman hasil survei kini punya menu **Unduh** berisi **Unduh Excel** dan **Unduh PDF** (berkop Poltekkes).
  - Isinya: partisipasi, indeks kepuasan, nilai per aspek (terendah di atas), tiap pertanyaan skala beserta sebaran 1–5, pilihan ganda dengan persentase, dan semua jawaban terbuka.
  - Survei anonim tetap anonim: berkas tidak memuat nama atau baris per responden, dan jawaban terbuka diurutkan menurut abjad sehingga tidak bisa dihubungkan antarpertanyaan.
  - Bisa diunduh oleh tim kerja dan pimpinan. Setiap unduhan tercatat di log aktivitas.

## 1.39.1 — 21 Desember 2026

- **Form absen QR acara lebih lengkap.** Semua hadirin kini mengisi **nama lengkap, instansi, jabatan, cara hadir (Onsite/Online), dan No. HP** dalam satu form. Sebelumnya peserta dan pengajar cukup mengetik No. HP.
  - Peserta dan pengajar tetap dikenali dari No. HP yang terdaftar, dan peserta kelas sesi tetap otomatis tercatat hadir di sesi.
  - Daftar hadir menampilkan jabatan serta jumlah Onsite/Online. Excel mendapat kolom *Jabatan* dan *Cara hadir*, dan petunjuk di poster QR ikut diperbarui.
  - Bila nomor sudah pernah absen, halaman hanya menyatakan "Nomor ini sudah absen sebelumnya" tanpa menampilkan nama pengisi sebelumnya.

## 1.39.0 — 21 Desember 2026

- **Absen QR tanpa login untuk acara.** Di halaman sesi (tab *Kehadiran*), pengelola sesi bisa membuka **absen QR** untuk acara seperti penutupan, lengkap dengan jam buka dan tutup (bawaan 06.00–23.59 WITA pada hari sesi).
  - Hadirin memindai QR dan mengetik No. HP. Peserta, pengajar, dan staf dikenali dari nomor yang terdaftar di Wokabulari. Nomor lain diminta nama dan instansi lalu tercatat sebagai tamu.
  - Peserta kelas sesi itu otomatis tercatat **hadir** di sesi. Satu nomor hanya tercatat sekali.
  - Jam buka dan tutup diperiksa di server. Di luar jam itu, QR menampilkan pesan bahwa absen belum dibuka atau sudah ditutup.
  - Daftar hadir diperbarui otomatis. Tersedia tombol **Cetak QR** (poster A4) dan **Unduh Excel**.
- **Monitoring pengisian survei.** Halaman hasil survei kini punya tautan *Lihat siapa yang belum mengisi*, berisi daftar peserta dan pengajar dengan status sudah/belum, saringan kelompok, dan pencarian.
  - Isi jawaban tetap anonim. Daftar hanya menunjukkan sudah atau belum mengisi, tanpa waktu kirim, sehingga tidak bisa dihubungkan ke jawaban tertentu.
  - Tombol **Ingatkan yang belum** mengirim notifikasi hanya ke yang belum mengisi, paling sering sekali per jam. Pimpinan hanya bisa melihat.
- **Bank soal dalam bahasa Inggris.** Halaman Bank soal kini ikut pilihan bahasa. Catatan untuk 1.37.0: klaim bahwa *seluruh* antarmuka tersedia dalam bahasa Inggris belum tepat. Pesan kamera, GPS, dan rekaman suara masih berbahasa Indonesia dan akan menyusul.

## 1.38.0 — 19 Desember 2026

- **Peringatan saat tidak ada koneksi.** Bila HP offline (mode pesawat, data mati, atau Wi-Fi tanpa internet), semua halaman menampilkan pita "Tidak ada koneksi" beserta tombol **Coba lagi**. Pita hilang sendiri dan berganti "Koneksi kembali." saat tersambung.
  - Tombol yang ditekan saat offline memunculkan pesan bahwa data belum terkirim, tidak lagi diam saja.
- **Quiz lebih aman saat koneksi putus.** Bilah atas quiz memberi tahu bila jawaban terbaru belum tersimpan, lalu menyimpannya otomatis begitu tersambung. Bila waktu habis saat offline, quiz dikumpulkan setelah koneksi kembali. Batas waktu tetap ditentukan server: jawaban yang belum tersimpan saat waktu habis tidak ikut dinilai.
- **Sisa dialek Manado dibersihkan.** "Kedipkan mata ngana" di verifikasi wajah, notifikasi lama, pertanyaan survei, dan tiga nama lencana (*Hadir 7 Hari Beruntun*, *Mahir Berbicara*, *Rajin Mengisi Rating*) kini berbahasa Indonesia baku. Tagline tetap.
- **Form soal lebih lega di HP.** Di Bank soal, kolom opsi jawaban kini lebar dan kolom bacaan ringkas.

## 1.37.0 — 18 Desember 2026

- **Pilihan bahasa Indonesia / English.** Setiap pengguna bisa memilih bahasa antarmuka di *Pengaturan → Tampilan*; tamu bisa memilih di kaki halaman login. Pilihan tersimpan di akun dan ikut dipakai untuk notifikasi.
  - Seluruh antarmuka sistem (menu, tombol, pesan, validasi, notifikasi) tersedia dalam bahasa Inggris.
  - Isi buatan pengguna (soal quiz, survei, pengumuman, materi, catatan) tidak diterjemahkan.
  - Dokumen (PDF, Excel, cetak quiz, rekap nilai, piagam, templat import) tetap berbahasa Indonesia apa pun pilihan bahasanya.
- **Bahasa Indonesia baku.** Teks berdialek Manado di aplikasi diganti bahasa Indonesia baku, dengan sapaan *kamu* untuk peserta dan *Anda* untuk staf. Tagline *Kaya Kosakata, Torang Go Global!* tetap.

## 1.36.0 — 18 Desember 2026

- **Daftar quiz per minggu.** *Quiz & ujian* (pengajar) dikelompokkan per minggu Senin–Minggu, mis. "Minggu ini · 14–20 Des", dengan minggu berjalan di atas.
  - Tiga tombol: **Berjalan** (sudah terbit dan belum tutup), **Draf** (belum terbit, tanpa kelompok minggu karena jadwalnya ditentukan pengajar), dan **Sudah lewat** (ditutup atau waktu tutupnya terlewati, yang terbaru di atas). Jumlah tiap tombol mengikuti saringan kelas dan jenis.
  - Peserta mendapat tombol **Berjalan** (bisa dikerjakan dan akan datang) dan **Selesai** (sudah dikerjakan atau sudah ditutup, beserta nilainya, per minggu).
  - Tombol yang dipilih tersimpan di alamat halaman, jadi tetap sama setelah dimuat ulang.
- **Tab Quiz & test di halaman sesi.** Menampilkan quiz, pretest, dan posttest yang ditautkan ke sesi itu (pretest di atas, posttest di bawah).
  - Tombol **Pretest**, **Posttest**, **Quiz**, dan **Import Excel** membuka form dengan kelas dan sesi sudah terisi. Bila sesinya belum lewat, jadwal ikut terisi: dibuka saat sesi mulai, pretest/posttest ditutup saat sesi selesai.
  - Pimpinan melihat daftarnya tanpa tombol buat.
- **Form quiz baru lebih ringkas.** Kelas, jenis, sesi, judul, jadwal, dan durasi di atas. Petunjuk, aspek, jumlah percobaan, nilai lulus, skala, tampilan hasil, bacaan, dan acak soal dilipat di **Pengaturan lain** beserta ringkasan nilainya. Bagian ini terbuka sendiri bila ada isian yang salah di dalamnya.
  - Judul diusulkan dari jenis dan topik sesi, mis. "Pretest: Merawat Lansia", dan ikut berganti selama belum diketik sendiri.
  - Mengganti kelas mengosongkan pilihan sesi.
- **Tulis soal baru di halaman quiz.** Tombol **Tulis** di tab Soal menambah soal pilihan ganda, benar/salah, isian singkat, atau esai langsung ke quiz tanpa pindah halaman.
  - Soal juga tersimpan di bank soal: bank yang sedang dipilih bila milik pengajar, atau bank baru bernama quiz itu. **Simpan & tulis lagi** membiarkan form terbuka untuk soal berikutnya.
  - Soal menyimak, menjodohkan, nada, dan berbicara tetap dibuat lewat Bank soal.
- **Langkah quiz draf.** Quiz draf menampilkan langkah **Isi soal → Cek poin & jadwal → Terbitkan** dengan centang, peringatan bila waktu tutup sudah lewat, tautan **Ubah jadwal**, dan tombol Terbitkan.
  - Halaman quiz kini punya tautan ke sesinya dan tombol **Pengaturan**. Pengaturan yang dibuka dari halaman quiz kembali ke halaman quiz setelah disimpan.

## 1.35.0 — 10 Desember 2026

- **Import quiz/pretest/posttest dari Excel.** Di halaman *Quiz & ujian* ada tombol **Import Excel** dengan tautan **Unduh templat Excel**.
  - Templat berisi empat lembar: *Petunjuk*, *Pengaturan* (judul, jenis, aspek, durasi, nilai lulus, jumlah percobaan, acak soal/opsi, waktu hasil ditampilkan), *Soal* (satu baris satu soal, kolom tipe berupa pilihan), dan *Contoh* untuk tiap tipe soal.
  - Kelas, sesi, dan jadwal buka–tutup dipilih saat mengunggah. Quiz langsung dibuat sebagai draf lengkap dengan urutan, bagian, poin, dan kunci jawaban. Soalnya disimpan di bank soal baru dengan nama yang sama.
  - Bila ada baris yang salah, tidak ada yang disimpan. Semua kesalahan ditampilkan beserta nomor barisnya agar bisa diperbaiki sekaligus.
  - Soal menyimak boleh diimport tanpa audio; pengajar diingatkan menambahkan audionya dari bank soal sebelum terbit.
  - Post test dengan soal yang sama cukup dibuat lewat tombol **Duplikat** di halaman pretest.
- Impor bank soal kini menerima kunci pilihan ganda berhuruf besar atau bertitik (mis. "B" atau "b."), dan tipe kosong dianggap pilihan ganda.

## 1.34.0 — 10 Desember 2026

- **Duplikat quiz.** Di halaman detail quiz ada tombol **Duplikat** untuk membuat pretest dan post test dengan soal yang sama di jam berbeda.
  - Soal, poin, bagian, dan pengaturan disalin menjadi draf baru. Pengerjaan dan nilai peserta tidak ikut disalin.
  - Jenis, judul, sesi, serta jam buka dan tutup bisa diatur saat menyalin. Dari pretest, salinannya otomatis disarankan sebagai post test, dan judul "Pre-test: …" berubah menjadi "Post-test: …".
- **Pindah sesi atau ganti jenis tes yang sudah dikerjakan.** Tombol **Pindah sesi/jenis** di halaman detail quiz memindahkan pretest/post test ke sesi lain di kelas yang sama, dan bisa mengganti jenisnya.
  - Nilai peserta di tab Nilai sesi ikut pindah, dan rekap N-Gain memakai jenis yang baru.
- **Nilai manual bisa dipindah ke sesi lain.** Pada tab Nilai sesi, dialog ubah komponen punya pilihan **Pindahkan ke sesi lain**. Komponen beserta semua nilainya pindah ke sesi tujuan, misalnya nilai post test yang tercatat di sesi teori dipindah ke sesi praktik. Komponen dari quiz punya tombol menuju halaman quiz-nya.
- **Perbaikan:** mengganti sesi quiz yang sudah dikerjakan lewat *Pengaturan quiz* kini ikut memindahkan nilainya. Sebelumnya nilai tertinggal di sesi lama. Kelas quiz yang sudah dikerjakan tidak bisa diganti.

## 1.33.0 — 7 Desember 2026

- **Pengajar pendamping per sesi.** Satu sesi kini bisa diisi beberapa pengajar, misalnya praktikum lapangan yang didampingi tiga orang.
  - Di halaman *Sesi belajar*, admin program atau pengajar utama kelas memilih **Pengajar pendamping** saat menjadwalkan atau mengubah sesi. Pilihannya diambil dari tim pengajar kelas.
  - Pendamping melihat sesi itu di jadwalnya (termasuk saringan *Sesi saya*) dan bisa membukanya: kode presensi, dokumentasi, penilaian, dan mengakhiri sesi.
  - Nama pendamping tampil di kartu sesi dan di halaman sesi. Saringan per pengajar juga menampilkan sesi yang ia dampingi.

## 1.32.0 — 4 Desember 2026

- **Hapus sesi yang dibatalkan.** Di halaman *Sesi belajar*, sesi berstatus *Dibatalkan* kini punya menu **Hapus sesi** (tombol ⋮), sehingga jadwal tetap rapi.
  - Hanya sesi yang sudah dibatalkan yang bisa dihapus. Sesi terjadwal dibatalkan dulu.
  - Sesi yang masih berisi materi, quiz, tugas, presensi, komponen nilai, dokumentasi, atau catatan tidak bisa dihapus. Pindahkan atau hapus isinya dulu.
  - Sesi yang dihapus tercatat di log aktivitas dan masih bisa dipulihkan oleh admin.

## 1.31.2 — 4 Desember 2026

- **Margin kiri dan kanan cetakan kini rata.** Isi halaman cetak tidak lagi menempel di tepi kiri kertas, walaupun di dialog cetak browser dipilih *Margin: Tidak ada*. Margin kiri dan kanan tetap 12 mm. Berlaku untuk semua halaman cetak: soal dan hasil quiz, rapor, dan lainnya.

## 1.31.1 — 3 Desember 2026

- **Cetak dan PDF lebih rapi.** Halaman cetak kini memakai huruf formal yang jelas dibaca (angka 1 tidak lagi mirip huruf l). Ukuran kertas A4 dengan margin tetap. Berlaku untuk cetak soal dan hasil quiz serta rapor.
- **Tabel hasil quiz tidak lagi keluar halaman.** Lebar kolomnya tetap, dan nama yang panjang turun ke baris berikutnya. NIS yang kosong ditandai "–".

## 1.31.0 — 3 Desember 2026

- **Atur kata sandi peserta.** Di halaman *Peserta*, menu **Atur kata sandi** (per peserta atau untuk peserta terpilih) kini punya dua pilihan:
  - **Kembalikan ke sandi awal.** Peserta wajib menggantinya saat login berikutnya.
  - **Atur kata sandi baru.** Admin mengisi sendiri kata sandinya (minimal 8 karakter, huruf dan angka). Admin juga bisa memilih apakah peserta wajib menggantinya saat login berikutnya.
- Hanya akun peserta yang diubah. Kata sandi tidak tercatat di log aktivitas.

## 1.30.0 — 1 Desember 2026

- **Nama pengajar di setiap sesi.** Kartu di halaman *Sesi belajar*, judul halaman sesi, dan daftar *Sesi hari ini* peserta kini menampilkan nama pengajar sesuai jadwal. Sesi tanpa pengajar ditandai **Pengajar belum ditentukan**, dan sesi milik sendiri bertanda **Anda**.
- **Pengajar hanya melihat sesinya.** Pengajar tim hanya melihat dan membuka sesi yang dijadwalkan atas namanya. **Pengajar utama kelas**, admin, dan pimpinan tetap melihat semua sesi kelas, dengan saringan *Semua pengajar*, *Sesi saya*, atau per pengajar.
- **Tetapkan pengajar sesi.** Admin dan pengajar utama bisa memilih pengajar saat menjadwalkan atau mengubah sesi, misalnya sesi Produktivitas yang pengajarnya menyusul. Pengajar tim selalu menjadwalkan sesi atas namanya sendiri.
- Pilihan sesi saat membuat tugas, quiz, dan menyalin materi juga hanya memuat sesi yang boleh dilihat pengajar.

## 1.29.0 — 1 Desember 2026

- **Pengajuan absen terlambat.** Peserta yang datang setelah absen harian ditutup, atau lupa absen, kini bisa mengajukan **absen terlambat** dari halaman Absen. Caranya memakai swafoto, lokasi, dan alasan. Pengajuan bisa untuk hari ini (setelah jam tutup) dan untuk hari absen s.d. **2 hari sebelumnya**, satu pengajuan per tanggal.
- Wajah atau lokasi yang tidak cocok tetap boleh diajukan, tetapi diberi **tanda peringatan** untuk peninjau.
- Pengajar kelas dan admin program mendapat notifikasi, lalu meninjau di **Pendampingan → Absen Harian**. **Setujui** = absen tercatat **Terlambat** (poin terlambat berlaku, swafoto pengajuan jadi bukti). **Tolak** wajib beralasan. Peserta mendapat notifikasi hasilnya dan melihat riwayat pengajuannya.

## 1.28.2 — 27 November 2026

- **Perbaikan:** foto akhir sesi gagal terunggah saat sinyal lemah, sehingga sesi tetap *berlangsung*. Server memutus unggahan yang terlalu lambat. Foto dokumentasi kelas (kamera maupun galeri) kini **diperkecil di HP sebelum diunggah** (maks. 1600 px, ±150–300 KB). Unggahan menampilkan **persentase**, dan bila gagal ada tombol **Coba unggah lagi** tanpa perlu memotret ulang.
- Catatan izin yang ditulis saat sesi diselesaikan dipotong agar muat (masalah yang sama dengan v1.28.1).
- Perintah admin server `php artisan app:end-session {id} --at="Y-m-d H:i"` untuk menyelesaikan sesi yang macet *berlangsung* pada jam tertentu tanpa menunggu foto akhir. Foto akhir tetap bisa ditambahkan pengajar sesudahnya.

## 1.28.1 — 26 November 2026

- **Perbaikan:** menyetujui izin/sakit yang alasannya panjang (lebih dari ±240 karakter) gagal dengan *Server Error 500*, dan pengajuannya tetap menunggu. Penyebabnya: catatan "Izin disetujui: …" yang ditulis ke absen harian dan absen sesi melebihi batas kolom (255 karakter). Catatan itu kini dipotong; alasan lengkap tetap tersimpan di pengajuan izin. Pengajuan yang tadi gagal bisa langsung disetujui ulang.

## 1.28.0 — 24 November 2026

- **Tanda terima konsumsi + tanda tangan (PDF)** di Pusat Laporan → Konsumsi diterima. Setiap jadwal makan dicetak di halaman tersendiri dengan kop Poltekkes: hari/tanggal, waktu makan, vendor, menu, dan porsi, lalu daftar semua penerima dengan **jam terima dan gambar tanda tangan**. Di bawahnya ada ringkasan (berhak, menerima, diwakilkan, tidak menerima) serta kolom tanda tangan penyedia konsumsi dan penanggung jawab konsumsi. Periode lebih dari 7 hari diunduh sebagai ZIP berisi satu PDF per minggu.
- **Alasan tidak menerima konsumsi**: peserta yang berhak tetapi tidak menerima kini tercantum beserta alasannya, yaitu *Izin*, *Sakit*, *Izin keluar asrama (jenis izin)*, *Alpa di absen harian*, *Belum mengambil (jadwal belum selesai)*, atau *Tidak mengambil (tanpa keterangan)*. Alasan dicocokkan dengan tanggal dan jam jadwal makan, dan tampil di PDF tanda terima, lembar baru **Tidak menerima** (layar, Excel, PDF berkop), dan ringkasan.

## 1.27.0 — 23 November 2026

- **Unduh PDF berkop** di Pusat Laporan untuk semua jenis laporan. Formatnya PDF A4 mendatar dengan **kop surat Kemenkes Poltekkes Manado** di setiap halaman, judul, periode, cakupan, ringkasan, dan tabel yang judul kolomnya berulang di tiap halaman. Kaki setiap halaman memuat **tanggal & jam cetak, nama pencetak**, dan *Halaman X dari Y*.
- **Rapor peserta (PDF)** kini memakai kop Poltekkes, tanggal & jam cetak, dan nomor halaman.
- **Cetak soal & hasil quiz** memakai kop Poltekkes dan mencantumkan tanggal, jam, serta nama pencetak.
- Catatan: huruf Mandarin/Jepang (mis. topik sesi) belum bisa tampil di PDF dan muncul sebagai kotak. Lembar cetak quiz tidak terpengaruh karena dicetak dari browser.

## 1.26.0 — 23 November 2026

- **Hapus banyak peserta sekaligus** (Program → Peserta): centang peserta (atau *Pilih semua hasil*), lalu menu ⋮ di bilah bawah → *Hapus peserta*. Peserta terhapus tidak bisa login dan hilang dari daftar, laporan, absen, dan nilai, tetapi riwayatnya tetap tersimpan. Peserta juga otomatis keluar dari kamar asrama sehingga tempat tidurnya kosong kembali.
- **Filter *Terhapus* + tombol *Pulihkan*** (satu per satu atau banyak sekaligus). Akun kembali dengan NIS/email/No. HP semula; kamar asrama perlu diatur ulang.
- **NIS/email peserta terhapus bisa dipakai lagi** untuk peserta baru atau impor. Impor ulang dengan NIS peserta terhapus memulihkan akun lamanya. Pemulihan ditolak bila NIS/email itu sudah dipakai akun lain.

## 1.25.0 — 23 November 2026

- **Pusat Laporan memotong data sampai tanggal yang dipilih.** Sebelumnya periode mingguan/bulanan selalu mengambil seminggu atau sebulan penuh (mis. tanggal 6 Nov dengan periode bulanan = 1–30 Nov, termasuk jadwal makan dan sesi yang sudah direncanakan). Kini bulanan 6 Nov = **1–6 Nov**; label kolom tanggal menjadi *Sampai tanggal*. Panah ◀ ▶ pindah ke periode sebelum/berikutnya sampai akhir periode itu (atau hari ini).
- **Periode Rentang:** isi *Dari* dan *Sampai* untuk rentang bebas, mis. awal angkatan s.d. 6 Nov.
- **Unduh semua laporan:** satu berkas Excel berisi lembar *Ringkasan* dan semua jenis laporan yang boleh Anda lihat (absen harian, absen sesi, konsumsi, input konsumsi, nilai, mengajar) untuk periode dan cakupan yang sama.
- **Foto dokumentasi konsumsi:** laporan *Input konsumsi* menampilkan foto menu & foto total tiap input, dengan filter *Foto belum lengkap* dan ringkasan *Input tanpa foto*. Di Excel, foto ikut tersemat di lembar *Foto konsumsi*.
- **Soal & hasil quiz bisa dicetak dan diunduh Excel** (tombol *Cetak* dan *Excel* di detail quiz):
  - Cetak: lembar peserta (tanpa kunci, ada kolom nama dan garis jawaban), lembar pengajar (dengan kunci), atau hasil (peringkat, nilai, predikat). Huruf Mandarin/Jepang tercetak dengan benar.
  - Excel: lembar *Soal* (pilihan + kunci + poin), *Hasil*, *Nilai per soal*, dan *Jawaban* tiap peserta.
- Saat mencetak halaman apa pun (rapor, quiz), menu samping dan navigasi tidak ikut tercetak, dan mode gelap otomatis dicetak terang.

## 1.24.0 — 23 November 2026

- **Rekap & Rapor nilai** (menu Mengajar → *Rekap & Rapor*; pimpinan dan admin di Laporan → *Rekap & Rapor Nilai*):
  - **Gabungan quiz:** centang beberapa quiz (mis. *Pretest PG* + *Pretest Esai*), lalu poinnya dijumlahkan per peserta. Nilai akhir = total poin ÷ poin maksimal × 100, lengkap dengan predikat dan peringkat. Bagian yang tidak dikerjakan bernilai 0, esai yang belum selesai dinilai ditandai *sementara*. Tombol cepat *Pretest · Posttest · Semua*, dan bisa diunduh Excel.
  - **Rapor peserta:** akumulasi semua penilaian per peserta, yaitu kehadiran harian & sesi, nilai sesi, tugas, quiz, penilaian periodik, nilai akhir + predikat, serta pretest–posttest dan N-Gain (dari gabungan poin semua quiz pretest/posttest). Bisa dilihat di layar, dicetak, atau **diunduh PDF**. Daftar seluruh kelas juga bisa diunduh Excel.
  - Pengajar hanya melihat kelas yang ia ajar; pimpinan hanya bisa membaca.

## 1.23.0 — 21 November 2026

- **Perlu Dinilai per soal** (tampilan bawaan): pilih quiz, lalu pilih soal; semua jawaban peserta untuk soal itu tampil berurutan nama, dengan kolom nilai, tombol cepat *0 · ½ · Penuh*, dan umpan balik. Satu tombol *Simpan nilai soal ini*; setelah tersimpan, otomatis lanjut ke soal berikutnya yang masih menunggu. Tampilan *Per peserta* tetap tersedia.
- **Makro penilaian:** *Pilih semua* lalu beri nilai yang sama ke jawaban yang dicentang; **nilai otomatis dari kata kunci** (mis. "跑步/paobu, 游泳/youyong", butuh 2) — tiap kata kunci yang muncul menambah nilai, pinyin tanpa tanda nada tetap terbaca. Hasil makro hanya mengisi kolom; pengajar memeriksa lalu menyimpan.

## 1.22.0 — 21 November 2026

- Perbaikan penting: **jawaban quiz terkumpul otomatis padahal peserta baru mulai.** Penyebabnya hitung mundur memakai jam HP peserta; bila jam HP lebih cepat, waktu dianggap habis. Kini hitung mundur memakai jam server, dan server menolak kumpul otomatis sebelum waktu attempt benar-benar habis.
- **Reset pengerjaan per peserta** di tab *Hasil* quiz: peserta yang terkumpul tidak sengaja bisa mengerjakan ulang (tidak dihitung sebagai percobaan) dan mendapat pemberitahuan. Pengerjaan lama disembunyikan, tidak dihapus permanen, dan tercatat di log.
- **Perlu Dinilai dikelompokkan per peserta:** semua jawaban esai/berbicara seorang peserta tampil dalam satu kartu (urut nomor soal, gambar soal, contoh jawaban) dengan satu tombol *Simpan semua nilai*; nilai yang dikosongkan tetap menunggu. Ada filter quiz dan cari nama peserta.

## 1.21.0 — 20 November 2026

- **Atur poin otomatis** di tab *Soal* quiz, tidak perlu mengisi poin soal satu per satu:
  - *Sama rata:* masukkan total poin (mis. 100), lalu poin dibagi rata ke semua soal sehingga setiap jawaban benar bernilai sama dan jumlahnya pas sesuai total.
  - *Per jenis soal:* poin per soal untuk tiap jenis (mis. pilihan ganda 2, menjodohkan 10, esai 5).
  - *Pakai poin dari bank soal:* kembalikan semua poin ke nilai aslinya.
  Hanya bisa sebelum quiz dikerjakan peserta.

## 1.20.0 — 20 November 2026

- **Hapus quiz/post test yang tidak jadi terbit:** lewat ikon pengaturan di daftar Quiz & ujian (*Hapus quiz*, dengan konfirmasi) atau tombol *Hapus* di halaman detail quiz. Hanya bisa bila belum ada peserta yang mengerjakan; soal-soalnya tetap tersimpan di bank soal.
- Perbaikan: ikon pengaturan di daftar quiz kini membuka jendela pengaturan (sebelumnya ikut membuka halaman detail quiz).

## 1.19.0 — 20 November 2026

- **Gambar soal untuk semua jenis soal** (pilihan ganda, esai, menjodohkan, dst.), bukan hanya soal menyimak/berbicara. Gambar tampil saat peserta mengerjakan, di daftar Bank Soal, dan di halaman *Perlu Dinilai*.
- **Perlu Dinilai** menampilkan *contoh jawaban* (kolom pembahasan) di bawah soal esai, sebagai acuan pengajar.
- **Pilih semua** saat menambahkan soal dari bank ke quiz, beserta jumlah soal terpilih.

## 1.18.0 — 18 November 2026

- **Foto dokumentasi masuk ke unduhan Excel laporan Absen per sesi:** lembar baru *Dokumentasi* berisi tanggal, jam, kelas, topik, pengajar, **foto mulai sesi** dan **foto akhir sesi** yang tersemat langsung di sel, keterangan bila ada lebih dari satu berkas, dan tautan *Buka sesi*. Berkas non-foto (mis. PDF) tampil sebagai nama berkas. Foto disematkan sebagai gambar kecil agar ukuran Excel tetap ringan.

## 1.17.0 — 18 November 2026

- **Pusat Laporan → Absen per sesi menampilkan dokumentasi foto per sesi:** galeri foto/berkas *Mulai sesi* dan *Akhir sesi* tiap sesi (ketuk untuk memperbesar), tautan *Buka sesi*, dan filter *Belum lengkap* untuk melihat sesi yang wajib dokumentasi tetapi belum ada fotonya. Ringkasan laporan menampilkan jumlah *Dokumentasi belum lengkap*.
- Unduhan Excel laporan sesi mendapat kolom *Dok. mulai*, *Dok. akhir* (mis. "Ada (1)" atau "Belum ada"), dan *Tautan sesi* berupa tautan "Buka sesi" yang bisa diklik.

## 1.16.1 — 13 November 2026

- Perbaikan: **Simpan input konsumsi galat 500** saat vendor diganti ke vendor yang jadwalnya pada tanggal & waktu makan itu pernah dihapus. Jadwal terhapus yang masih kosong kini dibebaskan otomatis; bila sudah berisi tanda terima/input, muncul pesan yang jelas. Berlaku juga untuk ubah jadwal di form dan ganti vendor massal.
- Perbaikan: tanda terima makan yang terkirim dua kali bersamaan (sinyal lambat/terkirim ulang) tidak lagi galat 500; kiriman kedua mendapat pesan "sudah tercatat" dan berkas tanda tangan gandanya dibuang.

## 1.16.0 — 4 November 2026

- **Isi & ubah massal jadwal makan** (Konsumsi → Jadwal Makan → *Isi & ubah massal*): tidak perlu lagi satu per satu.
  - *Isi jadwal baru:* pilih rentang tanggal (maks. 62 hari) dan hari, centang waktu makan, lalu atur vendor, jam ambil, porsi (otomatis = jumlah penerima, atau angka), dan menu. Menu bergilir: satu baris = menu satu hari; kosong = "Menu menyusul". Jadwal yang sudah ada bisa dilewati atau diperbarui, dan jumlah yang akan dibuat tampil sebelum diproses.
  - *Ubah / hapus:* pilih jadwal menurut rentang, waktu makan, dan vendor, lalu ganti vendor, geser/atur jam, ubah porsi, ganti menu, atau hapus (mis. hari libur). Jadwal yang sudah ada tanda terimanya tidak ikut diubah.
- **Tombol Makanan terlambat** di Monitor Makan dan Jadwal Makan (hari ini): perpanjang waktu ambil & tanda terima (+15/+30/+60/+90 menit atau jam tertentu), bisa membuka lagi jadwal yang sudah ditutup pada hari yang sama, dengan catatan alasan dan pemberitahuan ke penerima yang belum mengambil.
- Perbaikan: membuat lagi jadwal makan yang pernah dihapus (vendor, tanggal, dan waktu makan sama) tidak lagi gagal; jadwal lama dipulihkan.

## 1.15.0 — 30 Oktober 2026

- **Penilaian periodik lebih sistematis:** alur 4 langkah — (1) kelas & periode, (2) aspek yang dinilai, (3) isi nilai, (4) simpan draf/terbitkan lewat bilah aksi yang selalu terlihat. Ada kemajuan "x/y peserta sudah dinilai", **filter peserta** (cari nama/NIS; Semua, Belum dinilai, Draf, Terbit), tombol *Ke periode ini*, penanda merah untuk nilai yang salah, dan baris kosong tidak lagi dibuat sebagai draf.
- **Aspek penilaian dipilih pengajar:** tombol *Atur aspek* per kelas (berlaku untuk semua periode; nilai lama tidak hilang). Kelas yang belum memilih memakai aspek bawaan.
- **Master Data → Aspek Penilaian** (admin program): tambah aspek umum atau khusus satu bahasa (mis. Hanzi), atur sumber saran nilai otomatis, tandai bawaan, nonaktifkan. Tujuh aspek lama beserta seluruh nilainya dipindahkan otomatis.
- Halaman nilai peserta & wali, grafik perkembangan, dan lencana *Pande Speaking* membaca nilai per aspek dari master baru.
- **Dokumentasi kelas wajib saat mulai & akhir sesi** (sesi tanggal 31 Oktober 2026 dan seterusnya): pengajar mengambil **foto kamera** (kamera depan/belakang, juga webcam laptop) atau **mengunggah file** (foto/PDF, maks. 10 MB) sebelum *Mulai sesi* dan *Selesai sesi*. Foto disimpan privat; tampil di detail sesi untuk pengajar kelas, admin, dan pimpinan. Bisa diatur di Pengaturan Sistem (aktif/mati dan tanggal mulai berlaku).
- **Sesi berjalan di dashboard eksekutif:** daftar sesi yang sedang berlangsung (kelas, topik, pengajar, jam mulai, hadir/total peserta, kode aktif, lewat jadwal, foto kelas) beserta ringkasan sesi hari ini; diperbarui otomatis tiap menit dan mengikuti filter angkatan/kelas.

## 1.14.0 — 3 November 2026

- **Dashboard eksekutif bertab:** *Ringkasan* (angka utama yang bisa diketuk, catatan keputusan, perlu perhatian), *Kehadiran*, *Nilai*, *Konsumsi*, dan *Peserta*. Hanya grafik tab aktif yang dimuat sehingga lebih ringan dan rapi di HP; tab tersimpan di alamat halaman.
- **Tabel peserta bisa diurutkan & difilter:** klik judul kolom (Peserta, Kehadiran, Terlambat, Tidak absen, Nilai, Status) untuk mengurutkan, klik lagi untuk membalik; filter cari nama/kelas, *Perlu perhatian*, *Kehadiran < target*, *Nilai < batas lulus*, *Sering terlambat*, dan predikat. Kolom baru *Tidak absen* dan label status per peserta.
- Perbaikan: grafik di bagian bawah dashboard tidak lagi bisa hilang karena susunan template.

## 1.13.0 — 3 November 2026

- **Absen terlambat tetap bisa, tercatat Terlambat, dan poin berkurang:**
  - Absen harian lewat batas tepat waktu: halaman absen memperingatkan sebelum absen ("tercatat TERLAMBAT, −5 poin") dan menampilkan status Terlambat setelahnya.
  - Absen asrama lewat jendela absen masih bisa sampai **batas terlambat** (Pengaturan Sistem → Asrama → *Absen terlambat s.d.*, bawaan 23.59), ditandai *Terlambat* di halaman peserta & Absen Malam; pengurangan poin berlaku saat absen dikonfirmasi.
- **Punishment point di Komponen Poin:** kelompok *Pelanggaran (pengurang poin)* kini berisi **Terlambat absen harian** dan **Terlambat absen asrama** (bawaan −5, aktif, bisa diubah/dimatikan) selain Alpa dan Terlambat kembali ke asrama.
- **Poin & Lencana peserta:** total *pengurangan minggu ini* dan filter riwayat **Semua / Penambahan / Pengurangan**.

## 1.12.0 — 2 November 2026

- **Izin keluar asrama juga disetujui admin program:** admin program kini bisa menyetujui/menolak izin di Asrama → Izin Keluar (bersama pengelola asrama) dan ikut diberi tahu saat ada izin yang perlu ditinjau.
- **Penyimpanan & cadangan** (Pengaturan Sistem): pemakaian disk VPS (terpakai, total, sisa; peringatan bila sisa < 15%) dan rincian yang dipakai Wokabulari (database, berkas privat, berkas publik, cadangan, log), tombol **Perbarui**.
- **Tombol Buat cadangan sekarang:** membuat ZIP berisi dump database + berkas privat & publik di antrean; pemberi perintah diberi tahu saat siap. Daftar 5 cadangan terbaru bisa **diunduh** atau dihapus (hanya super admin). Cadangan harian otomatis lewat `scripts/backup.sh` tetap berjalan.

## 1.11.0 — 2 November 2026

- **Konfirmasi otomatis absen asrama** (Pengaturan Sistem → Asrama): bila dinyalakan, absen malam mandiri yang lolos verifikasi wajah & lokasi langsung **terkonfirmasi** (bertanda "otomatis" di halaman Absen Malam), dan absen yang masih menunggu saat tombol dinyalakan ikut dikonfirmasi. Bila dimatikan (bawaan), pengelola asrama mengonfirmasi manual seperti sebelumnya. Apel manual & penandaan tetap bisa dilakukan di kedua mode.

## 1.10.0 — 2 November 2026

- **Tim pengajar/tim kerja penerima konsumsi:** di Pengguna & Tim, aktifkan *Menerima konsumsi*. Akun tersebut mendapat menu **Konsumsi Saya**, menandatangani penerimaan makan/snack sama seperti peserta, diberi tahu saat makanan siap, dan ikut dihitung di porsi, Monitor Makan (berlabel *Tim pengajar/kerja*), serta laporan konsumsi (lembar *Per penerima*). Jenis konsumsinya diatur tim konsumsi lewat tombol **Penerima konsumsi** di Jadwal Makan (bawaan: snack pagi, makan siang, snack sore).
- **Kehadiran & laporan mengajar:** pengajar otomatis **tercatat hadir** di sesi bila ia membuat kode kehadiran dan ada peserta yang masuk (halaman sesi menampilkan statusnya). **Laporan mengajar** tiap pengajar — jumlah sesi, hadir, kode tanpa peserta, tidak tercatat, jam mengajar, rata-rata peserta hadir, plus rincian per sesi — tersedia di Pusat Laporan (filter pengajar) dan untuk pengajar sendiri di Mengajar → **Laporan Mengajar**, dengan unduh Excel.

## 1.9.1 — 31 Oktober 2026

- Perbaikan pemasangan: daftar kata Mandarin awal dipindah ke `database/vocabulary/` (folder `database/data/` sengaja tidak ikut image Docker), dan migrasi bank kosakata aman diulang bila tabelnya sudah terbuat dari percobaan yang gagal.

## 1.9.0 — 31 Oktober 2026

- **Import Bank Kosakata dari Excel/CSV** (Pendampingan → Bank Kosakata → *Import Excel*): pilih bahasa, **unduh templat** (lembar *Kosakata* berisi contoh sesuai bahasa + lembar *Petunjuk*), isi lalu unggah. Kolom: kata, cara_baca, arti, topik, contoh, arti_contoh, urutan, aktif (kata & arti wajib). Kata yang sudah ada di bahasa itu diperbarui, bukan digandakan; baris bermasalah dilewati dan dilaporkan per nomor baris.

## 1.8.0 — 31 Oktober 2026

- **Bagikan lencana ke media sosial:** di Poin & Lencana (atau dari notifikasi lencana baru), peserta membuat kartu bergaya Wokabulari — format *Story 9:16* atau *Kotak 1:1*, nama bisa disembunyikan — lalu **Bagikan** langsung ke Instagram/WhatsApp/TikTok dari HP atau **Unduh gambar**. Gambar dibuat di HP, tidak diunggah ke server.
- **Kosakata hari ini** di beranda peserta: 5 kartu kata dari bank bahasa kelasnya, **geser** untuk kartu berikutnya, **ketuk** untuk melihat arti, tombol **Dengar** untuk pelafalan; berganti otomatis tiap hari. Bank awal **Mandarin** (122 kata: sapaan, angka & waktu, tubuh, kesehatan & perawatan, makan, kegiatan); kelas yang bank bahasanya belum diisi sementara melihat Mandarin.
- **Bank Kosakata** (Pendampingan, pengajar & admin program): tambah/ubah/nonaktifkan kata per bahasa dan lihat 5 kata hari ini.

## 1.7.0 — 31 Oktober 2026

- **Input konsumsi oleh tim konsumsi** (Konsumsi → *Input Konsumsi*): vendor dipilih per input, beserta jumlah (pcs/dos), menu, jam siap, tempat, dan foto. Makan utama selalu tampil per hari; **snack ditambahkan tim hanya bila tersedia** dan tidak ikut "Salin ke minggu depan". Akun login vendor dihapus dari alur (akun lama dinonaktifkan). Notifikasi jam & tempat makanan siap tetap jalan.
- **Master Komponen Poin** (Program → Komponen Poin): poin absen harian, kode sesi, **tanda terima konsumsi** (baru, +2), absen asrama, tugas, quiz, dll. bisa diubah; komponen tambahan bisa ditambah. **Pengajar mengajukan komponen** (mis. tugas proyek, juara quiz), admin menyetujui/menolak, lalu pengajar memberi poin ke peserta kelasnya di Mengajar → *Poin Peserta*.
- **Panduan Penggunaan** (Bantuan): langkah per role — peserta, wali, pengajar, tim konsumsi, asrama, kesehatan, admin program, pimpinan, super admin.
- **Dashboard Eksekutif** (pimpinan & admin program): angka utama, catatan untuk keputusan, tren kehadiran harian, sebaran status absen, perbandingan antarkelas, tren & sumber nilai, predikat, porsi dipesan/diterima/tanda terima, serapan per jenis konsumsi, daftar *Perlu perhatian*, dan grafik per peserta.
- **Pusat Laporan**: absen harian (siapa hadir), absen per sesi, konsumsi diterima, input konsumsi tim, dan rekap nilai — harian/mingguan/bulanan, filter angkatan & kelas, **unduh Excel**.
- **Biodata peserta** (menu profil → *Biodata*): tempat & tanggal lahir, jenis kelamin (sekali isi), alamat, sekolah & kelas, golongan darah, alergi, riwayat penyakit, kontak darurat, ukuran baju, target ujian; ada persentase kelengkapan dan pengingat di beranda. Admin melihatnya di detail peserta.
## 1.6.0 — 31 Oktober 2026

- **Akun Vendor Makanan:** dibuat tim konsumsi di Master → Vendor → *Akun login* (login pakai No. HP, wajib ganti kata sandi di awal; bisa reset/nonaktifkan).
- **Lapor pengantaran** (vendor): jumlah (pcs/dos), menu, tanggal terima, jam siap diambil, tempat makanan tersedia, foto menu, dan foto total. Bisa untuk jadwal dari tim konsumsi atau langsung (jadwal dibuat otomatis); pengambilan dibuka mulai jam siap.
- **Notifikasi makanan siap:** tepat pada jam siap, peserta yang berhak dan belum mengambil diberi tahu *jam & tempat* (plus kartu "siap diambil" di beranda dan info tempat di halaman Konsumsi).
- Monitor makan menampilkan laporan vendor (jumlah, jam siap, tempat, foto).

## 1.5.1 — 30 Oktober 2026

- **Pengguna & Tim:** satu akun bisa punya beberapa role, mis. **Tim Kerja + Pengajar**. Unit tim kerja wajib dipilih bila role Tim Kerja dicentang. Profil menampilkan semua role (mis. "Pengajar · Tim Kerja") dan beranda menampilkan akses cepat untuk tugas mengajar maupun unit.

## 1.5.0 — 30 Oktober 2026

- **Reset kata sandi massal** di halaman Peserta (centang → menu ⋯ → Reset kata sandi): kembali ke sandi awal dan wajib diganti saat login berikutnya.
- **Tampilan minimalis** halaman login dan beranda: latar putih, satu kolom, kartu datar, sapaan tanpa banner; logo mitra, versi, dan sidik HaKI tetap ada. Admin, pengajar, dan pimpinan mendapat **Akses cepat** ke menu yang paling sering dipakai.

## 1.4.0 — 30 Oktober 2026

- **Jadwal absen harian per angkatan** (Master → Angkatan): pilih hari absen (mis. Senin–Jumat), jam dibuka, batas tepat waktu, dan jam ditutup. Di luar jadwal peserta tidak bisa absen dan halaman absen menjelaskan alasannya; daftar angkatan menampilkan jadwalnya.
- Pengaturan sistem jam absen kini menjadi nilai bawaan untuk angkatan yang belum mengatur jadwal sendiri.

## 1.3.1 — 30 Oktober 2026

- Perbaikan pemasangan: nama indeks tabel survei dipersingkat (batas 64 karakter MySQL); migrasi membersihkan sisa tabel kosong dari percobaan yang gagal.

## 1.3.0 — 30 Oktober 2026

- **Survei & Evaluasi:** tim kerja membuat survei (templat *Sarana & prasarana* atau *Evaluasi program*, bisa diubah), memilih **angkatan**, responden **peserta** dan/atau **tim pengajar**, mode anonim, jadwal buka, dan **tenggat**. Responden diberi tahu saat survei dibuka dan diingatkan menjelang tenggat.
- Peserta & pengajar mengisi di menu **Survei** (pengingat juga di beranda); peserta mendapat +20 poin.
- Hasil survei: partisipasi, Indeks Kepuasan 0–100, nilai per aspek (prioritas perbaikan di atas), sebaran jawaban, dan daftar saran; pimpinan bisa melihat.
- **Kelas dengan lebih dari satu pengajar:** pengajar utama + pengajar lain; semua pengajar kelas punya akses yang sama dan dinilai peserta masing-masing.
- Tombol Keluar ganda di kanan atas dihapus (Keluar ada di menu profil).

## 1.2.0 — 26 Oktober 2026

- **Assign kelas massal:** di halaman Peserta, centang banyak peserta (atau "Pilih semua hasil" dari filter, mis. *Belum punya kelas*), lalu pindahkan ke satu kelas atau **bagi rata** ke beberapa kelas dengan pratinjau.
- **Assign asrama massal:** **isi kamar otomatis** sesuai jenis kelamin & sisa kapasitas, pindah ke kamar tertentu, atau tandai tinggal/tidak tinggal di asrama — dengan pratinjau. Jenis kelamin yang belum diisi bisa diisi massal (filter *Jenis kelamin belum diisi*).
- **Peserta tidak asrama:** tidak ikut absen malam, izin keluar, dan keluhan asrama; menu asrama disembunyikan. Bisa diatur dari form peserta atau kolom impor `asrama` (ya/tidak).
- **Konsumsi snack:** jenis baru *Snack pagi* dan *Snack sore* di jadwal makan.
- **Konsumsi peserta tidak asrama** diatur tim konsumsi (tombol *Peserta tidak asrama* di Jadwal makan); bawaan: snack pagi, makan siang, snack sore.

## 1.1.0 — 25 Oktober 2026

- Semua pengguna kecuali super admin bisa mengisi email sendiri (di Profil atau saat login pertama), lalu login memakai email atau No. HP.
- Email disimpan huruf kecil dan harus unik; No. HP dan email tidak boleh dikosongkan bersamaan.
- Email super admin hanya diatur lewat server.

## 1.0.0 — 25 Oktober 2026

Rilis pertama di https://wokabulari.poltekkes-manado.ac.id.

- Login dengan No. HP / email / NIS-NIP, wajib ganti kata sandi awal, persetujuan data pribadi.
- Absen harian (wajah + lokasi), sesi belajar & kode kehadiran, materi, izin/sakit kelas.
- Penilaian sesi & periodik, tugas/PR, quiz/pretest/posttest/tryout dengan analisis.
- Konsumsi bertanda tangan, rating vendor & pengajar mingguan.
- Asrama: absen malam, izin keluar ber-QR, keluhan & inventaris; laporan sakit + tombol darurat.
- Portal orang tua/wali, gamifikasi (poin, level, lencana, peringkat, piagam).
- Pengumuman dari Tim Kerja, Pengajar, dan Asrama.
- Tampilan mengikuti identitas Kemenkes; tombol Keluar di kanan atas; peserta wajib mengisi No. HP orang tua/wali.
- Hak cipta tertanam terenkripsi & bertanda tangan digital di kode.
