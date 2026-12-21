// Terjemahan teks skrip. Kamus diisi server (App\Support\ScriptTranslations) di <script id="js-i18n">;
// kuncinya teks Indonesia, jadi tanpa kamus (bahasa Indonesia) teks tampil apa adanya.
let dictionary = null;

function load() {
    if (dictionary === null) {
        try {
            dictionary = JSON.parse(document.getElementById('js-i18n')?.textContent || '{}');
        } catch {
            dictionary = {};
        }
    }

    return dictionary;
}

/** Terjemahkan teks; placeholder ":nama" diganti dari `replace`, seperti __() di Laravel. */
export function t(text, replace = {}) {
    let out = load()[text] ?? text;
    for (const [key, value] of Object.entries(replace)) {
        out = out.replaceAll(`:${key}`, String(value));
    }

    return out;
}
