// Belanga 3D halaman depan: kata-kata naik berputar dari kuah seperti uap (gagasan dari logo).
// Dimuat lazy oleh landing.js; tanpa WebGL halaman tetap memakai gambar logo dan kata biasa.
import {
    AmbientLight,
    CanvasTexture,
    CircleGeometry,
    ConeGeometry,
    CylinderGeometry,
    DirectionalLight,
    DoubleSide,
    ExtrudeGeometry,
    Group,
    HemisphereLight,
    LatheGeometry,
    MathUtils,
    Mesh,
    MeshBasicMaterial,
    MeshStandardMaterial,
    PerspectiveCamera,
    PlaneGeometry,
    Raycaster,
    RingGeometry,
    Scene,
    Shape,
    ShapeGeometry,
    SphereGeometry,
    SplineCurve,
    SRGBColorSpace,
    TorusGeometry,
    Vector2,
    Vector3,
    WebGLRenderer,
} from 'three';

const HUTAN = '#0b3b38';
const PLATES = {
    zh: { color: '#f2a81d', ink: HUTAN },
    ja: { color: '#c8312a', ink: '#ffffff' },
    en: { color: '#1abbcb', ink: HUTAN },
    de: { color: '#d5e022', ink: HUTAN },
    ko: { color: '#007d71', ink: '#ffffff' },
};
const PLATE_HEIGHT = 0.54;
const PLATE_DEPTH = 0.09;
const RIM_Y = 1.28;
const RISE = 3.75; // tinggi kepulan kata di atas bibir belanga
const PERIOD = 34; // detik satu kata naik sampai hilang
const TURNS = 1.4;

const easeOut = (x) => 1 - (1 - x) ** 3;
const smooth = (x) => x * x * (3 - 2 * x);
// Sedikit cahaya sendiri supaya warna tetap secerah logo di sisi yang teduh.
const clay = (color, roughness = 0.62, glow = 0.16) => new MeshStandardMaterial({ color, roughness, metalness: 0, emissive: color, emissiveIntensity: glow });

/** Tulisan ke tekstur; lebar mengikuti teks. Mengembalikan tekstur dan rasio lebar : tinggi. */
function textTexture(big, small, { ink, font, lang }) {
    const canvas = document.createElement('canvas');
    canvas.lang = lang;
    const ctx = canvas.getContext('2d');
    const height = 192;
    const maxWidth = 760;
    const smallFont = `600 40px "Plus Jakarta Sans", system-ui, sans-serif`;
    let bigSize = small ? 92 : 104;
    const measure = () => {
        ctx.font = `800 ${bigSize}px ${font}`;
        const bigWidth = ctx.measureText(big).width;
        ctx.font = smallFont;
        return Math.max(bigWidth, small ? ctx.measureText(small).width : 0);
    };
    while (measure() > maxWidth && bigSize > 48) {
        bigSize -= 6;
    }
    canvas.width = Math.ceil(Math.min(measure(), maxWidth) + 96);
    canvas.height = height;
    ctx.fillStyle = ink;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.font = `800 ${bigSize}px ${font}`;
    ctx.fillText(big, canvas.width / 2, small ? height * 0.4 : height * 0.53, maxWidth);
    if (small) {
        ctx.font = smallFont;
        ctx.fillText(small, canvas.width / 2, height * 0.79, maxWidth);
    }
    const texture = new CanvasTexture(canvas);
    texture.colorSpace = SRGBColorSpace;
    texture.anisotropy = 4;

    return { texture, ratio: canvas.width / height };
}

/** Bentuk balon percakapan seperti di logo: persegi membulat dengan ekor kecil. */
function bubbleShape(width, height) {
    const w = width / 2;
    const h = height / 2;
    const r = Math.min(0.24, h);
    const shape = new Shape();
    shape.moveTo(-w + r, h);
    shape.lineTo(w - r, h);
    shape.quadraticCurveTo(w, h, w, h - r);
    shape.lineTo(w, -h + r);
    shape.quadraticCurveTo(w, -h, w - r, -h);
    shape.lineTo(0.12, -h);
    shape.quadraticCurveTo(0.06, -h - 0.12, -0.12, -h - 0.17);
    shape.quadraticCurveTo(-0.04, -h - 0.08, -0.08, -h);
    shape.lineTo(-w + r, -h);
    shape.quadraticCurveTo(-w, -h, -w, -h + r);
    shape.lineTo(-w, h - r);
    shape.quadraticCurveTo(-w, h, -w + r, h);

    return shape;
}

function buildPlate(word, font) {
    const { color, ink } = PLATES[word.lang] ?? PLATES.en;
    const front = textTexture(word.text, word.reading, { ink, font, lang: word.lang });
    const back = textTexture(word.meaning, word.language, { ink, font, lang: document.documentElement.lang });
    const width = PLATE_HEIGHT * Math.max(front.ratio, back.ratio, 1.2);
    const geometry = new ExtrudeGeometry(bubbleShape(width, PLATE_HEIGHT), {
        depth: PLATE_DEPTH,
        bevelEnabled: true,
        bevelSize: 0.03,
        bevelThickness: 0.03,
        bevelSegments: 3,
        curveSegments: 10,
    });
    geometry.translate(0, 0, -PLATE_DEPTH / 2);

    const group = new Group();
    const body = new Mesh(geometry, clay(color, 0.55, 0.24));
    body.userData.word = word;
    group.add(body);
    for (const [side, sign] of [
        [front, 1],
        [back, -1],
    ]) {
        const label = new Mesh(
            new PlaneGeometry(PLATE_HEIGHT * side.ratio, PLATE_HEIGHT),
            new MeshBasicMaterial({ map: side.texture, transparent: true, depthWrite: false }),
        );
        label.position.z = sign * (PLATE_DEPTH / 2 + 0.036);
        label.rotation.y = sign > 0 ? 0 : Math.PI;
        group.add(label);
    }

    return { group, body, width };
}

/** Lengkungkan geometri tegak ke arah x, makin ke ujung makin melengkung. */
function bend(geometry, amount) {
    const position = geometry.attributes.position;
    geometry.computeBoundingBox();
    const { min, max } = geometry.boundingBox;
    for (let i = 0; i < position.count; i++) {
        const t = (position.getY(i) - min.y) / (max.y - min.y);
        position.setX(i, position.getX(i) + amount * t * t);
    }
    geometry.computeVertexNormals();

    return geometry;
}

function buildChili() {
    const chili = new Group();
    const body = new Mesh(bend(new ConeGeometry(0.15, 1.05, 18, 14), 0.38), clay('#c8312a', 0.35));
    const cap = new Mesh(new SphereGeometry(0.15, 18, 10, 0, Math.PI * 2, 0, Math.PI / 2), clay('#c8312a', 0.35));
    cap.rotation.x = Math.PI;
    cap.position.y = -0.52;
    const stem = new Mesh(bend(new CylinderGeometry(0.028, 0.04, 0.3, 8, 6), 0.08), clay('#2e7d4f'));
    stem.rotation.z = Math.PI;
    stem.position.y = -0.76;
    chili.add(body, cap, stem);

    return chili;
}

function buildLeaf(size, color) {
    const shape = new Shape();
    shape.moveTo(0, 0);
    shape.bezierCurveTo(0.34, 0.22, 0.34, 0.72, 0, 1);
    shape.bezierCurveTo(-0.34, 0.72, -0.34, 0.22, 0, 0);
    const geometry = new ShapeGeometry(shape, 14);
    const position = geometry.attributes.position;
    for (let i = 0; i < position.count; i++) {
        const y = position.getY(i);
        position.setZ(i, 0.34 * y * y - 0.9 * position.getX(i) ** 2);
    }
    geometry.computeVertexNormals();
    const leaf = new Mesh(geometry, new MeshStandardMaterial({ color, roughness: 0.55, side: DoubleSide }));
    leaf.scale.setScalar(size);

    return leaf;
}

function buildPot() {
    const pot = new Group();
    const side = [
        [0.66, 0],
        [0.92, 0.09],
        [1.18, 0.34],
        [1.35, 0.68],
        [1.43, 1],
        [1.44, 1.22],
    ].map(([x, y]) => new Vector2(x, y));
    const outer = [new Vector2(0, 0), ...new SplineCurve(side).getPoints(40)];
    pot.add(new Mesh(new LatheGeometry(outer, 80), clay('#2e7d4f', 0.48)));

    const inner = [
        [1.36, 1.24],
        [1.34, 0.95],
        [1.2, 0.6],
    ].map(([x, y]) => new Vector2(x, y));
    pot.add(new Mesh(new LatheGeometry(inner, 72), new MeshStandardMaterial({ color: '#0f4a36', roughness: 0.7, side: DoubleSide })));

    // Bibir belanga dan pita hijau muda, sama seperti di logo.
    const rim = new Mesh(new TorusGeometry(1.42, 0.1, 18, 96), clay('#123b2d', 0.42));
    rim.rotation.x = Math.PI / 2;
    rim.position.y = RIM_Y - 0.04;
    const band = new Mesh(new TorusGeometry(1.385, 0.035, 12, 96), clay('#7ccf97', 0.5));
    band.rotation.x = Math.PI / 2;
    band.position.y = 0.73;
    pot.add(rim, band);

    for (const side of [-1, 1]) {
        const handle = new Mesh(new TorusGeometry(0.25, 0.075, 14, 28, Math.PI), clay('#123b2d', 0.42));
        handle.position.set(side * 1.46, 1.02, 0);
        handle.rotation.set(Math.PI / 2, 0, side > 0 ? -Math.PI / 2 : Math.PI / 2);
        pot.add(handle);
    }

    return pot;
}

/** Kuah kuning dengan riak yang ikut berputar, plus isinya. */
function buildBroth() {
    const broth = new Group();
    const base = new Mesh(new CircleGeometry(1.35, 64), clay('#f2a81d', 0.28));
    base.rotation.x = -Math.PI / 2;
    broth.add(base);
    [
        [0.34, 0.05, 1.5, 0.2],
        [0.62, 0.05, 1.9, 2.4],
        [0.9, 0.05, 1.3, 4.1],
        [1.1, 0.04, 1.7, 1.1],
    ].forEach(([radius, thickness, length, start]) => {
        const ripple = new Mesh(new RingGeometry(radius, radius + thickness, 48, 1, start, length), new MeshBasicMaterial({ color: '#ffd77a' }));
        ripple.rotation.x = -Math.PI / 2;
        ripple.position.y = 0.012;
        broth.add(ripple);
    });
    [
        [0.75, 0.5, 0.36, '#5db57b'],
        [-0.85, 0.35, 0.32, '#43ba7d'],
        [-0.1, -0.9, 0.34, '#5db57b'],
    ].forEach(([x, z, size, color], i) => {
        const leaf = buildLeaf(size, color);
        leaf.position.set(x, 0.05, z);
        leaf.rotation.set(-Math.PI / 2 + 0.12, 0, i * 2.1);
        broth.add(leaf);
    });
    [
        [0.5, -0.45],
        [-0.45, -0.55],
        [-0.25, 0.8],
    ].forEach(([x, z]) => {
        const slice = new Mesh(new TorusGeometry(0.075, 0.035, 10, 20), clay('#c8312a', 0.35));
        slice.position.set(x, 0.03, z);
        slice.rotation.x = Math.PI / 2;
        broth.add(slice);
    });
    broth.position.y = 1.08;

    return broth;
}

function buildSpoon() {
    const spoon = new Group();
    const wood = clay('#b9783f', 0.7);
    const handle = new Mesh(new CylinderGeometry(0.05, 0.07, 2.1, 14), wood);
    handle.position.y = 1.05;
    const bowl = new Mesh(new SphereGeometry(0.26, 24, 16), wood);
    bowl.scale.set(1, 1.3, 0.45);
    spoon.add(handle, bowl);

    return spoon;
}

function buildShadow() {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 128;
    const ctx = canvas.getContext('2d');
    const gradient = ctx.createRadialGradient(64, 64, 8, 64, 64, 64);
    gradient.addColorStop(0, 'rgba(5, 29, 27, .42)');
    gradient.addColorStop(0.55, 'rgba(5, 29, 27, .2)');
    gradient.addColorStop(1, 'rgba(5, 29, 27, 0)');
    ctx.fillStyle = gradient;
    ctx.fillRect(0, 0, 128, 128);
    const shadow = new Mesh(new PlaneGeometry(3.8, 2.7), new MeshBasicMaterial({ map: new CanvasTexture(canvas), transparent: true, depthWrite: false }));
    shadow.rotation.x = -Math.PI / 2;
    shadow.position.y = -0.01;

    return shadow;
}

/**
 * @param {HTMLElement} host wadah kanvas
 * @param {{words: Array, font: string, reducedMotion: boolean, onSelect: (index: number|null) => void}} options
 */
export async function mountLandingScene(host, { words, font, reducedMotion, onSelect }) {
    const renderer = new WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'low-power' });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    const canvas = renderer.domElement;
    canvas.className = 'block size-full cursor-grab touch-pan-y active:cursor-grabbing';
    canvas.setAttribute('aria-hidden', 'true');

    const scene = new Scene();
    const camera = new PerspectiveCamera(30, 1, 0.1, 40);
    const lookAt = new Vector3(0, 2.36, 0);

    scene.add(new AmbientLight('#ffffff', 0.55), new HemisphereLight('#ffffff', '#9fd8cf', 1.5));
    const sun = new DirectionalLight('#fff6e3', 2);
    sun.position.set(3.5, 6, 5);
    const back = new DirectionalLight('#7fe6d8', 0.9);
    back.position.set(-4, 3, -4);
    scene.add(sun, back);

    const stage = new Group(); // diputar oleh jari atau tetikus
    const pot = buildPot();
    const broth = buildBroth();
    const spoon = buildSpoon();
    const chili = buildChili();
    chili.position.set(-1.18, 1.72, 0.42);
    chili.rotation.set(0.25, 0.4, 0.95);
    const leafA = buildLeaf(0.85, '#43ba7d');
    leafA.position.set(1.2, 1.24, 0.1);
    leafA.rotation.set(-0.15, -0.35, -0.7);
    const leafB = buildLeaf(0.7, '#2e9e63');
    leafB.position.set(1.2, 1.24, 0.3);
    leafB.rotation.set(0.3, -0.2, -1.4);
    stage.add(pot, broth, spoon, chili, leafA, leafB, buildShadow());
    scene.add(stage);

    const plates = words.map((word, index) => {
        const plate = buildPlate(word, font);
        plate.body.userData.index = index;
        scene.add(plate.group);

        return { ...plate, index, focus: 0, home: new Vector3(), homeScale: 0, homeTurn: 0 };
    });

    let selected = null;
    let paused = reducedMotion;
    // Mulai kosong lalu mengepul cepat sebentar; saat gerakan dikurangi langsung tampil penuh.
    let time = reducedMotion ? PERIOD : 0;
    let boost = reducedMotion ? 0 : 1;
    let yaw = 0;
    let yawVelocity = 0;
    let lean = 0;
    let leanTarget = 0;
    let visible = true;
    let frame = 0;
    let last = 0;
    let dirty = true;
    let slowFrames = 0;
    let measuredFrames = 0;
    const focusPoint = new Vector3();
    const reach = { radius: 1.45 };

    function resize() {
        const { clientWidth: width, clientHeight: height } = host;
        if (!width || !height) {
            return;
        }
        renderer.setSize(width, height, false);
        camera.aspect = width / height;
        // Jarak kamera dipilih supaya belanga dan kata paling lebar selalu muat.
        const half = Math.tan(MathUtils.degToRad(camera.fov / 2));
        const distance = Math.max(2.85 / half, 2.15 / (half * camera.aspect));
        reach.radius = MathUtils.clamp(1.6 * camera.aspect, 1.3, 1.62);
        camera.position.set(0, 3.7, distance);
        camera.updateProjectionMatrix();
        dirty = true;
    }

    function placePlates(delta) {
        for (const plate of plates) {
            const age = time / PERIOD - plate.index / plates.length;
            const u = age < 0 ? -1 : age % 1;
            if (u < 0) {
                plate.homeScale = 0;
            } else {
                const angle = u * TURNS * Math.PI * 2 + yaw + 0.6;
                const radius = 0.25 + easeOut(Math.min(u * 1.7, 1)) * (reach.radius - 0.25);
                plate.home.set(Math.sin(angle) * radius, RIM_Y - 0.25 + u * RISE + 0.25 * easeOut(Math.min(u * 6, 1)), Math.cos(angle) * radius);
                plate.homeScale = smooth(Math.min(u / 0.1, 1)) * smooth(Math.min((1 - u) / 0.1, 1));
                plate.homeTurn = Math.sin(angle) * 0.55;
            }
            const target = selected === plate.index ? 1 : 0;
            plate.focus = reducedMotion ? target : MathUtils.damp(plate.focus, target, 5.5, delta);
            if (Math.abs(plate.focus - target) < 0.002) {
                plate.focus = target;
            } else {
                dirty = true;
            }
            const f = smooth(plate.focus);
            const grown = Math.min(1.75, 2.75 / plate.width);
            plate.group.position.lerpVectors(plate.home, focusPoint, f);
            plate.group.scale.setScalar(Math.max(0.0001, MathUtils.lerp(plate.homeScale * (0.72 + 0.34 * Math.max(u, 0)), grown, f)));
            plate.group.rotation.y = MathUtils.lerp(plate.homeTurn, Math.PI, f);
            plate.group.visible = plate.homeScale > 0.03 || f > 0.001;
            // Kata terpilih selalu di depan yang lain.
            plate.group.renderOrder = f > 0.01 ? 2 : 0;
        }
    }

    function update(delta) {
        if (!paused) {
            boost = MathUtils.damp(boost, 0, 0.55, delta);
            time += delta * (1 + boost * 11);
            dirty = true;
        }
        if (Math.abs(yawVelocity) > 0.0005) {
            yaw += yawVelocity * delta;
            yawVelocity = MathUtils.damp(yawVelocity, 0, 2.6, delta);
            dirty = true;
        }
        if (Math.abs(lean - leanTarget) > 0.001) {
            lean = MathUtils.damp(lean, leanTarget, 4, delta);
            dirty = true;
        }
        stage.rotation.y = yaw;
        const stir = -time * 0.85;
        broth.rotation.y = -stir * 0.35;
        // Sendok mengaduk di sisi belakang supaya tidak menutupi kata.
        spoon.position.set(Math.cos(stir) * 0.42, 0.96, -0.5 + Math.sin(stir) * 0.3);
        spoon.rotation.set(Math.sin(stir) * 0.34, -stir, -Math.cos(stir) * 0.34, 'XZY');
        camera.position.x = lean * 1.1;
        camera.lookAt(lookAt);
        focusPoint.set(camera.position.x * 0.4, 2.7, 2.5);
        placePlates(delta);
    }

    function tick(now) {
        frame = requestAnimationFrame(tick);
        const elapsed = last ? (now - last) / 1000 : 0.016;
        last = now;
        update(Math.min(elapsed, 0.05));
        if (dirty) {
            dirty = false;
            renderer.render(scene, camera);
            // HP lambat: turunkan ketajaman sekali supaya gerakan tetap halus.
            if (measuredFrames < 60) {
                measuredFrames += 1;
                slowFrames += elapsed > 0.036 ? 1 : 0;
                if (measuredFrames === 60 && slowFrames > 30) {
                    renderer.setPixelRatio(1);
                    resize();
                }
            }
        }
    }

    function run() {
        cancelAnimationFrame(frame);
        last = 0;
        if (visible && !document.hidden) {
            frame = requestAnimationFrame(tick);
        }
    }

    function select(index) {
        selected = index;
        dirty = true;
        onSelect(index);
    }

    // Ketuk memilih kata, geser memutar belanga. Geser tegak tetap menggulir halaman.
    const raycaster = new Raycaster();
    const pointer = new Vector2();
    let drag = null;
    canvas.addEventListener('pointerdown', (event) => {
        drag = { x: event.clientX, y: event.clientY, moved: 0, at: event.timeStamp };
        yawVelocity = 0;
    });
    canvas.addEventListener('pointermove', (event) => {
        const box = canvas.getBoundingClientRect();
        if (event.pointerType === 'mouse' && !reducedMotion) {
            leanTarget = ((event.clientX - box.left) / box.width) * 2 - 1;
        }
        if (!drag) {
            return;
        }
        const dx = event.clientX - drag.x;
        drag.moved += Math.abs(dx) + Math.abs(event.clientY - drag.y);
        const turn = (dx / box.width) * 3.4;
        yaw += turn;
        yawVelocity = reducedMotion ? 0 : MathUtils.clamp((turn / Math.max(event.timeStamp - drag.at, 8)) * 1000, -5, 5);
        Object.assign(drag, { x: event.clientX, y: event.clientY, at: event.timeStamp });
        dirty = true;
    });
    canvas.addEventListener('pointerup', (event) => {
        const tapped = drag && drag.moved < 8;
        drag = null;
        if (!tapped) {
            return;
        }
        const box = canvas.getBoundingClientRect();
        pointer.set(((event.clientX - box.left) / box.width) * 2 - 1, -((event.clientY - box.top) / box.height) * 2 + 1);
        raycaster.setFromCamera(pointer, camera);
        const hit = raycaster.intersectObjects(
            plates.filter((plate) => plate.group.visible).map((plate) => plate.body),
            false,
        )[0];
        const index = hit ? hit.object.userData.index : null;
        select(index === selected ? null : index);
    });
    const release = () => {
        drag = null;
        leanTarget = 0;
    };
    canvas.addEventListener('pointercancel', release);
    canvas.addEventListener('pointerleave', release);
    canvas.addEventListener('webglcontextlost', () => {
        cancelAnimationFrame(frame);
        host.dispatchEvent(new CustomEvent('scene-lost'));
    });

    new ResizeObserver(resize).observe(host);
    new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        run();
    }).observe(host);
    document.addEventListener('visibilitychange', run);

    host.append(canvas);
    resize();
    update(0);
    renderer.render(scene, camera);
    run();

    return {
        select,
        isPaused: () => paused,
        setPaused(value) {
            paused = value;
            dirty = true;
        },
        /** Majukan waktu tanpa menunggu (pemeriksaan tampilan). */
        advance(seconds) {
            time += seconds;
            boost = 0;
            update(0.016);
            renderer.render(scene, camera);
        },
    };
}
