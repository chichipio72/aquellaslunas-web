/* Pure geometry/presentation contracts, ported from the Android transfer specification. */
(function(root) {
    'use strict';
    const D = Math.PI / 180,
        clamp = (x, a, b) => Math.max(a, Math.min(b, x)),
        wrap = (x, n = 360) => ((x % n) + n) % n;
    const dot = (a, b) => a.reduce((s, v, i) => s + v * b[i], 0),
        add = (a, b) => a.map((x, i) => x + b[i]),
        mul = (a, k) => a.map(x => x * k),
        unit = a => mul(a, 1 / Math.hypot(...a));
    const cross = (a, b) => [a[1] * b[2] - a[2] * b[1], a[2] * b[0] - a[0] * b[2], a[0] * b[1] - a[1] * b[0]];
    const ray = (a, h) => [Math.cos(h * D) * Math.sin(a * D), Math.cos(h * D) * Math.cos(a * D), Math.sin(h *
        D)];
    const horizontal = v => ({
        a: wrap(Math.atan2(v[0], v[1]) / D),
        h: Math.atan2(v[2], Math.hypot(v[0], v[1])) / D
    });

    function frame(gast, lat, lon) {
        const s = Math.sin(lat * D),
            c = Math.cos(lat * D);
        return (ra, dec) => {
            const h = (gast + lon - ra) * D,
                d = dec * D;
            return [-Math.cos(d) * Math.sin(h), c * Math.sin(d) - s * Math.cos(d) * Math.cos(h), s * Math
                .sin(d) + c * Math.cos(d) * Math.cos(h)
            ];
        };
    }

    function disk(v) {
        const {
            a,
            h
        } = horizontal(v), r = (90 - h) / 90;
        return [-r * Math.sin(a * D), -r * Math.cos(a * D)];
    }

    function diskRay(p) {
        return ray(wrap(Math.atan2(-p[0], -p[1]) / D), 90 - 90 * Math.hypot(...p));
    }

    function zoom(c, f, k, move = [0, 0]) {
        const z = clamp(c.z * k, 1, 12);
        if (z === 1) return {
            z: 1,
            p: [0, 0]
        };
        let p = f.map((v, i) => v - (v - c.p[i]) * z / c.z + move[i]);
        if (Math.hypot(...p) > z) p = mul(p, z / Math.hypot(...p));
        return {
            z,
            p
        };
    }

    function camera(c, aspect) {
        const a = c.a * D,
            h = c.h * D,
            ty = Math.tan(c.f * D / 2);
        return {
            f: ray(c.a, c.h),
            r: [Math.cos(a), -Math.sin(a), 0],
            v: [-Math.sin(h) * Math.sin(a), -Math.sin(h) * Math.cos(a), Math.cos(h)],
            ty,
            tx: ty * aspect
        };
    }

    function project(v, c) {
        const z = dot(v, c.f);
        return z > 1e-6 ? [dot(v, c.r) / (z * c.tx), -dot(v, c.v) / (z * c.ty)] : null;
    }

    function inverse(p, c) {
        return unit(add(add(c.f, mul(c.r, p[0] * c.tx)), mul(c.v, -p[1] * c.ty)));
    }

    function clipSegment(a, b, c, showGround = true) {
        let lo = 0,
            hi = 1;
        const planes = v => {
                const z = dot(v, c.f),
                    x = dot(v, c.r),
                    y = dot(v, c.v);
                return [z - 1e-6, z * c.tx + x, z * c.tx - x, z * c.ty + y, z * c.ty - y, ...(showGround ? [v[2]] : [])];
            },
            pa = planes(a),
            pb = planes(b);
        for (let i = 0; i < pa.length; i++) {
            if (pa[i] < 0 && pb[i] < 0) return null;
            if (pa[i] < 0) lo = Math.max(lo, pa[i] / (pa[i] - pb[i]));
            if (pb[i] < 0) hi = Math.min(hi, pa[i] / (pa[i] - pb[i]));
        }
        return lo <= hi ? [add(a, mul(add(b, mul(a, -1)), lo)), add(a, mul(add(b, mul(a, -1)), hi))] : null;
    }

    function skyPolygon(c, showGround = true) {
        if (!showGround) return [[-1,-1],[1,-1],[1,1],[-1,1]];
        let p = [
                [-1, -1],
                [1, -1],
                [1, 1],
                [-1, 1]
            ],
            out = [];
        const u = p => c.f[2] + p[0] * c.tx * c.r[2] - p[1] * c.ty * c.v[2];
        for (let i = 0; i < 4; i++) {
            const a = p[i],
                b = p[(i + 1) % 4],
                ua = u(a),
                ub = u(b);
            if (ua >= 0) out.push(a);
            if ((ua >= 0) !== (ub >= 0)) {
                const t = ua / (ua - ub);
                out.push(a.map((v, j) => v + (b[j] - v) * t));
            }
        }
        return out;
    }

    function arc(a, b, showGround = true) {
        if (showGround && a[2] < 0 && b[2] < 0) return [];
        if (showGround && (a[2] < 0 || b[2] < 0)) {
            const t = a[2] / (a[2] - b[2]),
                v = unit([a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t, 0]);
            if (a[2] < 0) a = v;
            else b = v;
        }
        const w = Math.acos(clamp(dot(a, b), -1, 1)),
            n = Math.max(1, Math.ceil(w / D / .5));
        return Array.from({
            length: n + 1
        }, (_, i) => w < 1e-9 ? a : unit(add(mul(a, Math.sin((1 - i / n) * w)), mul(b, Math.sin(i / n *
            w)))));
    }
    const smooth = (a, b, x) => {
        const t = clamp((x - a) / (b - a), 0, 1);
        return t * t * (3 - 2 * t);
    };

    function background(v, s, l, f) {
        const hs = horizontal(s).h,
            hl = horizontal(l).h,
            d = smooth(-6, 10, hs),
            t = smooth(-18, -3, hs) * (1 - smooth(-2, 12, hs)),
            L = .012 * f * f * smooth(0, 20, hl) * (1 - d),
            H = (1 - clamp(v[2], 0, 1)) ** 3,
            P = clamp((dot(v, s) + 1) / 2, 0, 1) ** 4,
            W = t * H * P,
            Q = L * (.15 + .85 * Math.max(0, dot(v, l)) ** 8),
            rgb = [.00015 + d * (.018 + .32 * H + .08 * P) + .38 * W + .025 * Q, .00025 + d * (.12 + .32 * H +
                    .08 * P) + .08 * W + .012 * t + .035 * Q, .0006 + d * (.38 + .20 * H + .06 * P) + .025 *
                W + .045 * t + .055 * Q
            ],
            Y = dot(rgb, [.2126, .7152, .0722]),
            E = Math.max(0, Y - .000254);
        return {
            rgb: rgb.map(c => clamp(Math.round(255 * (c <= .0031308 ? 12.92 * c : 1.055 * c ** (1 / 2.4) -
                .055)), 0, 255)),
            Y,
            limit: 6.9 - 20 * E ** .35,
            texture: Math.exp(-100 * E)
        };
    }
    const M = [
        [-.0019456876302114678, -.8906788429595257, -.4546288739223743],
        [.4795513035696569, -.39977471789331054, .7811598569934111],
        [-.8775116874117908, -.21649797605891002, .42790403692663065]
    ];

    function uv(v) {
        const [a, b, c] = M.map(row => dot(row, v));
        return [wrap(.5 - Math.atan2(b, a) / (2 * Math.PI), 1), Math.acos(clamp(c, -1, 1)) / Math.PI];
    }

    function starStyle(m, bv) {
        const q = clamp((6.5 - m) / 8, 0, 1),
            anchors = [
                [-.4, [142, 177, 255]],
                [0, [210, 228, 255]],
                [.4, [255, 250, 238]],
                [.65, [255, 235, 158]],
                [1, [255, 184, 103]],
                [1.5, [255, 116, 67]],
                [2, [225, 68, 48]]
            ];
        let rgb = [232, 235, 239];
        if (bv !== null) {
            bv = clamp(bv, -.4, 2);
            let i = 1;
            while (i < anchors.length - 1 && bv > anchors[i][0]) i++;
            const [a, x] = anchors[i - 1], [b, y] = anchors[i];
            rgb = x.map((v, j) => Math.round(235 * .6 + (v + (y[j] - v) * (bv - a) / (b - a)) * .4));
        }
        return {
            r: .62 + 1.14 * q ** 1.45,
            alpha: .46 + .54 * q ** .65,
            halo: .12 * clamp((1.5 - m) / 3, 0, 1),
            rgb
        };
    }
    const normalize = s => s.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replace(/[^\p{L}\p{N}]/gu,
        '');

    function search(entries, q) {
        q = normalize(q);
        if (!q) return entries.filter(e => e.type === 'body');
        return entries.map(e => {
            let rank = 3;
            for (const a of e.terms) {
                if (a === q) rank = 0;
                else if (a.startsWith(q)) rank = Math.min(rank, 1);
                else if (a.includes(q)) rank = Math.min(rank, 2);
            }
            return {
                e,
                rank
            };
        }).filter(x => x.rank < 3).sort((a, b) => a.rank - b.rank || (a.e.title < b.e.title ? -1 : a.e
            .title > b.e.title ? 1 : 0) || (String(a.e.key) < String(b.e.key) ? -1 : 1)).slice(0, 40).map(
            x => x.e);
    }

    function filter(points, limit, pin) {
        const out = points.filter(p => p.m <= limit);
        if (pin && !out.some(p => p.id === pin.id)) out.push(pin);
        return out;
    }
    const sqm = s => clamp(7.93 - 5 * Math.log10(10 ** (4.316 - s / 5) + 1), -1.5, 6.5);

    function lunarPolygon(f, theta) {
        const out = [];
        for (let i = 0; i <= 96; i++) {
            const y = -1 + 2 * i / 96;
            out.push([Math.sqrt(Math.max(0, 1 - y * y)), y]);
        }
        for (let i = 96; i >= 0; i--) {
            const y = -1 + 2 * i / 96;
            out.push([(1 - 2 * f) * Math.sqrt(Math.max(0, 1 - y * y)), y]);
        }
        return out.map(([x, y]) => [x * Math.cos(theta) - y * Math.sin(theta), x * Math.sin(theta) + y * Math
            .cos(theta)
        ]);
    }
    // Visual preferences never contain camera, date, event token or temporary ground state.
    function visualPreferences(saved, legacy = null) {
        const result = {layers:96, background:'realistic', milky:true, intensity:.65,
            instruments:false, showGround:true, planets:[], period:6};
        for (const source of [legacy, saved]) {
            if (!source || typeof source !== 'object' || Array.isArray(source)) continue;
            if (Array.isArray(source.planets)) result.planets = [...new Set(source.planets.filter(id => ['Mercury','Venus','Mars','Jupiter','Saturn','Uranus','Neptune'].includes(id)))];
            if ([1,3,6,12].includes(source.period)) result.period = source.period;
            if (Number.isInteger(source.layers) && source.layers >= 0 && source.layers <= 127) result.layers = source.layers;
            if (['black','realistic'].includes(source.background)) result.background = source.background;
            for (const key of ['milky','instruments','showGround']) if (typeof source[key] === 'boolean') result[key] = source[key];
            if (Number.isFinite(source.intensity) && source.intensity >= 0 && source.intensity <= 1) result.intensity = source.intensity;
        }
        return result;
    }

    root.StarMapCore = {
        visualPreferences,
        D,
        clamp,
        wrap,
        dot,
        add,
        mul,
        unit,
        cross,
        ray,
        horizontal,
        frame,
        disk,
        diskRay,
        zoom,
        camera,
        project,
        inverse,
        clipSegment,
        skyPolygon,
        arc,
        smooth,
        background,
        uv,
        celestialUV: v => [wrap(.5 - Math.atan2(v[1], v[0]) / (2 * Math.PI), 1), Math.acos(clamp(v[2], -1, 1)) / Math.PI],
        starStyle,
        normalize,
        search,
        filter,
        sqm,
        lunarPolygon
    };
})(globalThis);
/* SHA-256 fallback for ordinary HTTP LAN previews where SubtleCrypto is absent.
 * Operates on bytes (not strings), keeping catalog integrity independent of TLS APIs. */
StarMapCore.sha256 = function(bytes) {
    const k = [0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
        0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
        0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
        0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
        0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
        0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
        0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
        0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2
    ];
    const input = new Uint8Array(bytes),
        data = new Uint8Array(Math.ceil((input.length + 9) / 64) * 64);
    data.set(input);
    data[input.length] = 128;
    const view = new DataView(data.buffer);
    view.setUint32(data.length - 8, Math.floor(input.length / 0x20000000));
    view.setUint32(data.length - 4, (input.length * 8) >>> 0);
    const H = [0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19],
        W = new Uint32Array(64),
        rot = (x, n) => (x >>> n) | (x << (32 - n));
    for (let offset = 0; offset < data.length; offset += 64) {
        for (let i = 0; i < 16; i++) W[i] = view.getUint32(offset + i * 4);
        for (let i = 16; i < 64; i++) {
            const a = W[i - 15],
                b = W[i - 2];
            W[i] = (W[i - 16] + (rot(a, 7) ^ rot(a, 18) ^ (a >>> 3)) + W[i - 7] + (rot(b, 17) ^ rot(b, 19) ^ (
                b >>> 10))) >>> 0;
        }
        let [a, b, c, d, e, f, g, h] = H;
        for (let i = 0; i < 64; i++) {
            const t1 = (h + (rot(e, 6) ^ rot(e, 11) ^ rot(e, 25)) + ((e & f) ^ (~e & g)) + k[i] + W[i]) >>> 0,
                t2 = ((rot(a, 2) ^ rot(a, 13) ^ rot(a, 22)) + ((a & b) ^ (a & c) ^ (b & c))) >>> 0;
            h = g;
            g = f;
            f = e;
            e = (d + t1) >>> 0;
            d = c;
            c = b;
            b = a;
            a = (t1 + t2) >>> 0;
        } [a, b, c, d, e, f, g, h].forEach((v, i) => H[i] = (H[i] + v) >>> 0);
    }
    return H.map(x => x.toString(16).padStart(8, '0')).join('');
};
