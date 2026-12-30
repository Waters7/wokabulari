<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Language extends Model
{
    use HasFactory;

    protected $fillable = ['code', 'name', 'exam_format', 'reading_label'];

    public function classrooms(): HasMany
    {
        return $this->hasMany(Classroom::class);
    }

    /** Nama lengkap untuk halaman umum, mis. "Bahasa Jepang". */
    public function label(): string
    {
        return teks('Bahasa '.$this->name);
    }

    /** Bahasa dengan aksara non-Latin (hanzi, kana, hangeul) butuh font CJK dan kolom bacaan. */
    public function isCjk(): bool
    {
        return in_array($this->code, ['zh', 'ja', 'ko'], true);
    }

    /** Contoh kalimat untuk isian soal beraksara non-Latin. */
    public function sampleSentence(): string
    {
        return match ($this->code) {
            'ja' => 'お元気ですか。',
            'ko' => '잘 지내세요?',
            default => '你好吗？',
        };
    }

    public function flag(): string
    {
        return match ($this->code) {
            'en' => '🇬🇧',
            'zh' => '🇨🇳',
            'ja' => '🇯🇵',
            'de' => '🇩🇪',
            'ko' => '🇰🇷',
            default => '🌐',
        };
    }
}
