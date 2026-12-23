// Halaman depan: memutuskan apakah belanga 3D dimuat, dan menghubungkan tombol kata.
// Keadaan wadah (data-state): pending -> ready (3D) atau fallback (gambar logo dan kata biasa).

function canRender3d() {
    const connection = navigator.connection;
    if (connection && (connection.saveData || /(^|-)2g$/.test(connection.effectiveType || ''))) {
        return false;
    }
    try {
        return Boolean(document.createElement('canvas').getContext('webgl2'));
    } catch {
        return false;
    }
}

const whenIdle = (callback) => ('requestIdleCallback' in window ? window.requestIdleCallback(callback, { timeout: 1500 }) : setTimeout(callback, 200));

export function startLanding(root) {
    const words = JSON.parse(root.querySelector('[data-words]').textContent);
    const part = (name) => root.querySelector(`[data-landing="${name}"]`);
    const [host, hint, card, next, speak, pause] = ['canvas', 'hint', 'card', 'next', 'speak', 'pause'].map(part);
    const text = Object.fromEntries(['word', 'reading', 'meaning', 'language'].map((name) => [name, part(name)]));
    let current = null;
    let scene = null;

    const voiceFor = (lang) => window.speechSynthesis?.getVoices().find((voice) => voice.lang.toLowerCase().startsWith(lang));

    function show(index) {
        current = index;
        const word = index === null ? null : words[index];
        hint.hidden = Boolean(word);
        card.hidden = !word;
        speak.hidden = !word || !voiceFor(word.lang);
        if (!word) {
            return;
        }
        text.word.textContent = word.text;
        text.word.lang = word.lang;
        text.reading.textContent = word.reading ?? '';
        text.meaning.textContent = word.meaning;
        text.language.textContent = word.language;
    }

    next.addEventListener('click', () => {
        const index = current === null ? 0 : (current + 1) % words.length;
        if (scene) {
            scene.select(index);
        } else {
            show(index);
        }
    });

    speak.addEventListener('click', () => {
        const word = words[current];
        const voice = word && voiceFor(word.lang);
        if (!voice) {
            return;
        }
        const utterance = new SpeechSynthesisUtterance(word.text);
        utterance.voice = voice;
        utterance.lang = voice.lang;
        utterance.rate = 0.85;
        window.speechSynthesis.cancel();
        window.speechSynthesis.speak(utterance);
    });
    // Daftar suara sering baru tersedia beberapa saat setelah halaman dibuka.
    window.speechSynthesis?.addEventListener?.('voiceschanged', () => show(current));

    const fallback = () => {
        scene = null;
        root.dataset.state = 'fallback';
        hint.textContent = hint.dataset.fallback;
        pause.hidden = true;
    };
    root.dataset.live = '';

    if (!canRender3d()) {
        fallback();

        return;
    }

    const load = async () => {
        try {
            const [{ mountLandingScene }] = await Promise.all([import('./modules/landing-scene.js'), document.fonts?.ready]);
            const heading = getComputedStyle(document.querySelector('h1')).fontFamily;
            scene = await mountLandingScene(host, {
                words,
                font: `${heading}, "Noto Sans SC", "Noto Sans JP", "Microsoft YaHei", "Yu Gothic", sans-serif`,
                reducedMotion: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
                onSelect: show,
            });
            host.addEventListener('scene-lost', fallback);
            root.dataset.state = 'ready';

            const label = () => {
                pause.textContent = scene.isPaused() ? pause.dataset.play : pause.dataset.pause;
            };
            pause.hidden = false;
            label();
            pause.addEventListener('click', () => {
                scene.setPaused(!scene.isPaused());
                label();
            });
            root.landingScene = scene;
        } catch {
            fallback();
        }
    };
    whenIdle(load);
}
