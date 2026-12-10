<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Templat Excel import quiz/pretest/posttest: lembar Petunjuk, Pengaturan, Soal (diisi pengajar), dan Contoh.
 * Hanya lembar "Pengaturan" dan "Soal" yang dibaca saat import (lihat ImportQuiz).
 */
class QuizImportTemplate
{
    public const HEADINGS = ['no', 'bagian', 'tipe', 'soal', 'bacaan', 'opsi_a', 'opsi_b', 'opsi_c', 'opsi_d', 'opsi_e', 'jawaban', 'poin', 'pembahasan'];

    public const TYPE_CODES = ['pg', 'bs', 'isian', 'jodoh', 'esai', 'menyimak', 'berbicara', 'nada'];

    /** Baris lembar Pengaturan: kunci, isi bawaan, keterangan, pilihan dropdown. */
    public const SETTINGS = [
        ['judul', '', 'Wajib. Nama quiz yang tampil ke peserta, mis. "Pre-test: Memandikan Lansia". Maks. 200 karakter.', null],
        ['jenis', 'pretest', 'Wajib: quiz, pretest, posttest, atau tryout.', 'quiz,pretest,posttest,tryout'],
        ['aspek', 'kosakata', 'menyimak, berbicara, membaca, menulis, kosakata, tata bahasa, sikap, atau partisipasi.', 'menyimak,berbicara,membaca,menulis,kosakata,tata bahasa,sikap,partisipasi'],
        ['petunjuk', '', 'Opsional. Petunjuk pengerjaan untuk peserta.', null],
        ['durasi_menit', 30, 'Lama pengerjaan dalam menit (1–300).', null],
        ['nilai_lulus', 70, 'Nilai minimal lulus dalam persen (0–100).', null],
        ['jumlah_percobaan', 1, 'Berapa kali peserta boleh mengerjakan (1–10). Pretest/posttest sebaiknya 1.', null],
        ['acak_soal', 'ya', 'ya atau tidak. Urutan soal diacak untuk tiap peserta.', 'ya,tidak'],
        ['acak_opsi', 'ya', 'ya atau tidak. Urutan opsi pilihan ganda diacak.', 'ya,tidak'],
        ['hasil_ditampilkan', 'setelah ditutup', 'langsung, setelah ditutup, atau manual. Pretest/posttest sebaiknya "setelah ditutup".', 'langsung,setelah ditutup,manual'],
    ];

    public function build(): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->getProperties()->setCreator('Wokabulari')->setTitle('Templat import quiz');

        $this->instructions($book->getActiveSheet()->setTitle('Petunjuk'));
        $this->settings($book->createSheet()->setTitle('Pengaturan'));
        $this->questions($book->createSheet()->setTitle('Soal'));
        $this->examples($book->createSheet()->setTitle('Contoh'));

        $book->setActiveSheetIndex(0);

        return $book;
    }

    /**
     * Simpan templat ke berkas sementara dan kembalikan path-nya.
     */
    public function store(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'quiz-template-').'.xlsx';
        (new Xlsx($this->build()))->save($path);

        return $path;
    }

    protected function instructions(Worksheet $sheet): void
    {
        $rows = [
            ['Templat import quiz / pretest / posttest — WOKABULARI'],
            [],
            ['Langkah'],
            ['1', 'Isi lembar "Pengaturan". Judul dan jenis wajib; yang lain boleh dibiarkan memakai isi bawaan.'],
            ['2', 'Isi lembar "Soal": satu baris untuk satu soal, urut dari atas. Lihat lembar "Contoh" untuk tiap tipe soal.'],
            ['3', 'Di aplikasi: Mengajar → Quiz & ujian → Import Excel. Pilih kelas, sesi (opsional), dan jadwal buka–tutup, lalu unggah berkas ini.'],
            ['4', 'Quiz dibuat sebagai draf, dan soalnya disimpan di bank soal baru yang namanya sama dengan judul quiz. Periksa soal, tambahkan audio/gambar bila perlu, lalu Terbitkan.'],
            ['5', 'Post test dengan soal yang sama: buka pretest yang sudah diimport → tombol Duplikat → pilih jenis Posttest dan jamnya.'],
            ['', 'Bila ada baris yang salah, tidak ada yang disimpan. Perbaiki baris yang disebutkan, lalu unggah ulang.'],
            [],
            ['Kolom lembar Soal', 'Keterangan'],
            ['no', 'Opsional. Penanda nomor untuk Anda; urutan soal mengikuti urutan baris.'],
            ['bagian', 'Opsional. Judul kelompok soal, mis. "Bagian A: Kosakata" (maks. 50 karakter).'],
            ['tipe', 'Kode tipe soal (lihat tabel di bawah). Kosong = pg.'],
            ['soal', 'Wajib. Teks pertanyaan. Baris yang kolom soalnya kosong dilewati.'],
            ['bacaan', 'Opsional. Pinyin/romaji/cara baca teks soal.'],
            ['opsi_a – opsi_e', 'Pilihan jawaban untuk tipe pg dan menyimak (minimal 2 opsi).'],
            ['jawaban', 'Kunci jawaban sesuai tipe (lihat tabel di bawah).'],
            ['poin', 'Opsional. Bobot soal. Kosong = 1.'],
            ['pembahasan', 'Opsional. Penjelasan/contoh jawaban, tampil ke peserta setelah hasil dibuka dan ke pengajar saat menilai esai.'],
            [],
            ['Kode tipe', 'Nama', 'Isi kolom jawaban', 'Contoh jawaban'],
            ['pg', 'Pilihan ganda', 'Huruf opsi yang benar: a, b, c, d, atau e', 'b'],
            ['bs', 'Benar/Salah', 'benar atau salah', 'salah'],
            ['isian', 'Isian singkat', 'Jawaban yang diterima; lebih dari satu dipisah tanda |', 'doctor|a doctor'],
            ['jodoh', 'Menjodohkan', 'Pasangan kiri=kanan dipisah tanda | (minimal 2 pasangan)', '医生=dokter|护士=perawat'],
            ['esai', 'Esai', 'Kosongkan (dinilai pengajar di menu Perlu Dinilai)', ''],
            ['menyimak', 'Menyimak (audio)', 'Huruf opsi yang benar. Audio diunggah dari bank soal setelah import.', 'a'],
            ['berbicara', 'Berbicara (rekam suara)', 'Kosongkan (peserta merekam suara, dinilai pengajar)', ''],
            ['nada', 'Nada Mandarin', 'Angka nada yang benar: 1, 2, 3, atau 4', '3'],
        ];

        $sheet->fromArray($rows, null, 'A1', true);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        foreach (['A3', 'A11:B11', 'A22:D22'] as $range) {
            $sheet->getStyle($range)->getFont()->setBold(true);
        }
        foreach (['A11:B11', 'A22:D22'] as $range) {
            $this->fill($sheet, $range, 'DCEFE3');
        }
        $sheet->getColumnDimension('A')->setWidth(18);
        $sheet->getColumnDimension('B')->setWidth(70);
        $sheet->getColumnDimension('C')->setWidth(48);
        $sheet->getColumnDimension('D')->setWidth(26);
        $sheet->getStyle('A1:D31')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
    }

    protected function settings(Worksheet $sheet): void
    {
        $sheet->fromArray(['pengaturan', 'isi', 'keterangan'], null, 'A1');
        $sheet->fromArray(array_map(fn ($row) => array_slice($row, 0, 3), self::SETTINGS), null, 'A2', true);

        $this->header($sheet, 'A1:C1');
        $sheet->getColumnDimension('A')->setWidth(20);
        $sheet->getColumnDimension('B')->setWidth(40);
        $sheet->getColumnDimension('C')->setWidth(80);
        $sheet->getStyle('C2:C'.(count(self::SETTINGS) + 1))->getAlignment()->setWrapText(true);
        // Kolom isi diberi warna agar jelas bagian yang diisi.
        $this->fill($sheet, 'B2:B'.(count(self::SETTINGS) + 1), 'FFF4D6');

        foreach (self::SETTINGS as $i => [, , , $choices]) {
            if ($choices) {
                $this->dropdown($sheet, 'B'.($i + 2), $choices);
            }
        }
    }

    protected function questions(Worksheet $sheet): void
    {
        $sheet->fromArray(self::HEADINGS, null, 'A1');
        $this->header($sheet, 'A1:M1');
        $this->columns($sheet);
        $sheet->freezePane('A2');
        $this->dropdown($sheet, 'C2:C500', implode(',', self::TYPE_CODES), 'Tipe soal', 'pg, bs, isian, jodoh, esai, menyimak, berbicara, nada. Kosong = pg.');
        $sheet->getStyle('A2:M500')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        // Kolom jawaban dan poin disimpan sebagai teks agar "1" atau "b" tidak diubah Excel.
        $sheet->getStyle('K2:K500')->getNumberFormat()->setFormatCode('@');
    }

    protected function examples(Worksheet $sheet): void
    {
        $sheet->fromArray(self::HEADINGS, null, 'A1');
        $sheet->fromArray([
            [1, 'Bagian A: Kosakata', 'pg', 'Nurse artinya …', '', 'Dokter', 'Perawat', 'Pasien', 'Apoteker', '', 'b', 1, 'Nurse = perawat'],
            [2, 'Bagian A: Kosakata', 'bs', 'Thermometer adalah alat pengukur tekanan darah.', '', '', '', '', '', '', 'salah', 1, 'Thermometer = termometer (suhu tubuh)'],
            [3, 'Bagian A: Kosakata', 'isian', 'Bahasa Inggris dari "dokter" adalah …', '', '', '', '', '', '', 'doctor|a doctor', 1, ''],
            [4, 'Bagian A: Kosakata', 'jodoh', 'Jodohkan kata berikut dengan artinya.', '', '', '', '', '', '', '医生=dokter|护士=perawat|病人=pasien', 3, ''],
            [5, 'Bagian B: Nada & menyimak', 'nada', '马', 'ma', '', '', '', '', '', '3', 1, '马 (mǎ) = kuda, nada 3'],
            [6, 'Bagian B: Nada & menyimak', 'menyimak', 'Dengarkan audio. Apa yang diminta pasien?', '', 'Air minum', 'Selimut', 'Obat', '', '', 'a', 2, 'Audio ditambahkan dari bank soal setelah import'],
            [7, 'Bagian C: Uraian', 'esai', 'Jelaskan langkah memandikan lansia di tempat tidur (min. 5 kalimat).', '', '', '', '', '', '', '', 5, 'Contoh jawaban sebagai acuan penilaian'],
            [8, 'Bagian C: Uraian', 'berbicara', 'Perkenalkan dirimu sebagai caregiver dalam 30 detik.', '', '', '', '', '', '', '', 5, ''],
        ], null, 'A2', true);
        $this->header($sheet, 'A1:M1');
        $this->columns($sheet);
        $sheet->freezePane('A2');
        $sheet->getStyle('A2:M9')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
    }

    protected function columns(Worksheet $sheet): void
    {
        foreach (['A' => 5, 'B' => 20, 'C' => 11, 'D' => 45, 'E' => 14, 'F' => 16, 'G' => 16, 'H' => 16, 'I' => 16, 'J' => 16, 'K' => 24, 'L' => 6, 'M' => 32] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
    }

    protected function header(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $this->fill($sheet, $range, '2E7D4F');
    }

    protected function fill(Worksheet $sheet, string $range, string $rgb): void
    {
        $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($rgb);
    }

    protected function dropdown(Worksheet $sheet, string $range, string $choices, ?string $title = null, ?string $prompt = null): void
    {
        $validation = new DataValidation;
        $validation->setType(DataValidation::TYPE_LIST)
            ->setErrorStyle(DataValidation::STYLE_WARNING)
            ->setAllowBlank(true)
            ->setShowDropDown(true)
            ->setShowErrorMessage(true)
            ->setErrorTitle('Isian tidak dikenal')
            ->setError('Pilih salah satu dari daftar.')
            ->setFormula1('"'.$choices.'"');

        if ($prompt) {
            $validation->setShowInputMessage(true)->setPromptTitle((string) $title)->setPrompt($prompt);
        }

        $sheet->setDataValidation($range, $validation);
    }
}
