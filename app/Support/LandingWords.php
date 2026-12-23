<?php

namespace App\Support;

/**
 * Kata yang menguap dari belanga di halaman depan: sapaan dan ungkapan yang berguna saat merawat orang.
 * Jangan memakai kata dari soal pretest/posttest. Bila bahasa kata sama dengan bahasa halaman, artinya diberi dalam bahasa Indonesia.
 */
class LandingWords
{
    /** @var list<array{text: string, lang: string, reading: ?string, meaning: array<string, string>}> */
    private const WORDS = [
        ['text' => '你好', 'lang' => 'zh', 'reading' => 'nǐ hǎo', 'meaning' => ['id' => 'halo', 'en' => 'hello', 'ja' => 'こんにちは']],
        ['text' => 'Thank you', 'lang' => 'en', 'reading' => null, 'meaning' => ['id' => 'terima kasih', 'en' => 'terima kasih', 'ja' => 'ありがとう']],
        ['text' => 'お大事に', 'lang' => 'ja', 'reading' => 'odaiji ni', 'meaning' => ['id' => 'semoga lekas sembuh', 'en' => 'get well soon', 'ja' => 'semoga lekas sembuh']],
        ['text' => 'Guten Tag', 'lang' => 'de', 'reading' => null, 'meaning' => ['id' => 'selamat siang', 'en' => 'good day', 'ja' => 'こんにちは']],
        ['text' => '加油', 'lang' => 'zh', 'reading' => 'jiāyóu', 'meaning' => ['id' => 'semangat!', 'en' => 'keep going!', 'ja' => 'がんばって']],
        ['text' => 'ありがとう', 'lang' => 'ja', 'reading' => 'arigatō', 'meaning' => ['id' => 'terima kasih', 'en' => 'thank you', 'ja' => 'terima kasih']],
        ['text' => '慢慢来', 'lang' => 'zh', 'reading' => 'màn màn lái', 'meaning' => ['id' => 'pelan-pelan saja', 'en' => 'take your time', 'ja' => 'ゆっくりどうぞ']],
        ['text' => 'こんにちは', 'lang' => 'ja', 'reading' => 'konnichiwa', 'meaning' => ['id' => 'halo', 'en' => 'hello', 'ja' => 'halo']],
        ['text' => 'Take care', 'lang' => 'en', 'reading' => null, 'meaning' => ['id' => 'jaga diri, ya', 'en' => 'jaga diri, ya', 'ja' => 'お気をつけて']],
        ['text' => 'Gute Besserung', 'lang' => 'de', 'reading' => null, 'meaning' => ['id' => 'semoga lekas sembuh', 'en' => 'get well soon', 'ja' => 'お大事に']],
    ];

    /**
     * Kata dengan arti dalam bahasa halaman.
     *
     * @return list<array{text: string, lang: string, reading: ?string, meaning: string, language: string}>
     */
    public static function all(): array
    {
        $locale = app()->getLocale();
        $languages = ['zh' => teks('Bahasa Mandarin'), 'en' => teks('Bahasa Inggris'), 'ja' => teks('Bahasa Jepang'), 'de' => teks('Bahasa Jerman')];

        $words = [];

        foreach (self::WORDS as $word) {
            $words[] = [
                'text' => $word['text'],
                'lang' => $word['lang'],
                'reading' => $word['reading'],
                'meaning' => $word['meaning'][$locale] ?? $word['meaning']['id'],
                'language' => $languages[$word['lang']],
            ];
        }

        return $words;
    }
}
