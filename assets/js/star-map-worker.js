/* Local, fixed-provider ephemerides and catalog work, outside the UI thread. */
'use strict';
let C, A, catalog, figures, entries, initPromise, resourceConfig, lastScene, textureData, texturePromise,
    revision = 0,
    backgroundRevision = 0;
const bodySpecs = [
    ['Sun', 'Sol', '#FFE09A', 695700],
    ['Moon', 'Luna', '#E5E7EA', 1737.4],
    ['Mercury', 'Mercurio', '#D0C4B4', 2440.53],
    ['Venus', 'Venus', '#F5E8C8', 6051.8],
    ['Mars', 'Marte', '#E2AC90', 3396.19],
    ['Jupiter', 'Júpiter', '#E0CFB3', 71492],
    ['Saturn', 'Saturno', '#DBCCAB', 60268],
    ['Uranus', 'Urano', '#B5D4D7', 25559],
    ['Neptune', 'Neptuno', '#AEBFDC', 24764]
];
async function checkedBytes(url, hash) {
    const r = await fetch(url);
    if (!r.ok) throw Error('resource');
    const bytes = await r.arrayBuffer();
    const digest = crypto.subtle ? Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', bytes)))
        .map(x => x.toString(16).padStart(2, '0')).join('') : C.sha256(bytes);
    if (digest !== hash) throw Error('integrity');
    return bytes;
}
async function resource(url, hash) {
    return JSON.parse(new TextDecoder().decode(await checkedBytes(url, hash)));
}
async function initialize(config) {
    resourceConfig = config;
    importScripts(config.core, config.engine);
    C = StarMapCore;
    A = Astronomy;
    catalog = await resource(config.stars, config.starsHash);
    if (catalog.stars.length !== 8406 || catalog.stars.filter(s => s.ordinary).length !== 8387) throw Error(
        'catalog');
    catalog.stars.forEach(s => {
        if (!Number.isSafeInteger(s.id) || !Number.isFinite(s.ra) || s.ra < 0 || s.ra >= 360 || !Number
            .isFinite(s.dec) || Math.abs(s.dec) > 90 || !Number.isFinite(s.m)) throw Error('catalog');
        s.style = C.starStyle(s.m, s.bv);
    });
    entries = catalog.stars.map(s => ({
        type: 'star',
        key: 's' + s.id,
        id: s.id,
        title: s.title,
        terms: [...new Set([s.title, ...s.aliases].map(C.normalize))]
    }));
    try {
        figures = await resource(config.figures,
            'd3adab6cd353a0cda6eb67eba0ea4708efa79a883244945da6d02a532d952405');
        if (figures.anchors.length !== 710 || figures.constellations.length !== 88) throw Error('figures');
        entries.push(...figures.constellations.map(f => ({
            type: 'constellation',
            key: 'c' + f.iau_code,
            id: f.iau_code,
            title: f.name_latin,
            terms: [f.name_latin, f.name_es, f.iau_code].map(C.normalize)
        })));
    } catch {
        figures = null;
    }
    entries.push(...bodySpecs.map(([id, title]) => ({
        type: 'body',
        id,
        key: 'b' + id,
        title,
        terms: [C.normalize(title)]
    })));
    postMessage({
        type: 'ready',
        stars: catalog.stars,
        figures,
        counts: {
            identities: 8406,
            points: 8387
        }
    });
}
const arr = v => [v.x, v.y, v.z];

function calculate(t, location, layers, fullSphere = false) {
    const time = A.MakeTime(new Date(t)),
        observer = new A.Observer(location.latitude, location.longitude, location.elevation_meters),
        frame = C.frame(A.SiderealTime(time) * 15, location.latitude, location.longitude),
        axes = [frame(0, 0), frame(90, 0), frame(0, 90)],
        o = arr(A.ObserverVector(time, observer, false)),
        moon = arr(A.GeoMoon(time)),
        sun = arr(A.GeoVector('Sun', time, true)),
        sight = C.unit(C.add(moon, C.mul(o, -1))),
        toObserver = C.mul(sight, -1),
        toSun = C.unit(C.add(sun, C.mul(moon, -1))),
        fraction = (1 + C.dot(toObserver, toSun)) / 2,
        north = arr(A.RotateVector(A.Rotation_EQD_EQJ(time), new A.Vector(0, 0, 1, time))),
        tangentNorth = C.unit(C.add(north, C.mul(sight, -C.dot(north, sight)))),
        east = C.cross(tangentNorth, sight),
        pa = Math.atan2(C.dot(toSun, east), C.dot(toSun, tangentNorth));
    const objects = bodySpecs.map(([id, title, color, radius]) => {
        const eq = A.Equator(id, time, observer, true, true),
            v = frame(eq.ra * 15, eq.dec),
            h = C.horizontal(v),
            m = A.Illumination(id, time).mag;
        let light = null;
        if (id === 'Moon') {
            const ra = eq.ra * 15 * C.D,
                dec = eq.dec * C.D,
                u = [Math.cos(dec) * Math.cos(ra), Math.cos(dec) * Math.sin(ra), Math.sin(dec)],
                n = [-Math.sin(dec) * Math.cos(ra), -Math.sin(dec) * Math.sin(ra), Math.cos(dec)],
                e = [-Math.sin(ra), Math.cos(ra), 0],
                q = C.add(C.mul(u, Math.cos(1e-5)), C.mul(C.add(C.mul(n, Math.cos(pa)), C.mul(e, Math.sin(
                    pa))), Math.sin(1e-5)));
            light = frame(C.wrap(Math.atan2(q[1], q[0]) / C.D), Math.atan2(q[2], Math.hypot(q[0], q[1])) /
                C.D);
        }
        return {
            id,
            title,
            color,
            v,
            ...h,
            m,
            distanceKm: eq.dist * A.KM_PER_AU,
            diameter: 2 * Math.asin(radius / (eq.dist * A.KM_PER_AU)) / C.D,
            fraction: id === 'Moon' ? fraction : null,
            light,
            r: id === 'Sun' ? 7 : id === 'Moon' ? 7.5 : 1.25 + 1.75 * C.clamp((7 - m) / 12, 0, 1),
            alpha: id === 'Sun' || id === 'Moon' ? 1 : .5 + .5 * C.clamp((8 - m) / 13, 0, 1)
        };
    });
    const stars = catalog.stars.map(s => ({
        id: s.id,
        v: frame(s.ra, s.dec)
    }));
    const lines = [],
        labels = [];
    const line = (layer, values) => {
        let run = [];
        for (const v of values) {
            if (fullSphere || v[2] >= 0) run.push(v);
            else {
                if (run.length > 1) lines.push({
                    layer,
                    points: run
                });
                run = [];
            }
        }
        if (run.length > 1) lines.push({
            layer,
            points: run
        });
    };
    const range = (a, b) => Array.from({
        length: b - a + 1
    }, (_, i) => i + a);
    const label = (layer, v, text) => {
        if (fullSphere || v[2] >= 0) labels.push({
            layer,
            v,
            text
        });
    };
    if (layers & 1) {
        for (const h of (fullSphere ? [-75,-60,-45,-30,-15,15,30,45,60,75] : [15,30,45,60,75])) {
            line(0, range(0, 360).map(a => C.ray(a, h)));
            label(0, C.ray(45, h), h + '°');
        }
        for (let a = 0; a < 360; a += 30) line(0, range(fullSphere ? -90 : 0, 90).map(h => C.ray(a, h)));
        for (const a of [30, 120, 210, 300]) label(0, C.ray(a, 4), a + '°');
    }
    if (layers & 2) {
        for (const d of [-60, -30, 0, 30, 60]) line(1, range(0, 360).map(ra => frame(ra, d)));
        for (let ra = 0; ra < 360; ra += 30) {
            line(1, range(-90, 90).map(d => frame(ra, d)));
            if (ra % 60 === 0) label(1, frame(ra, 0), ra / 15 + 'h');
        }
        for (const d of [-60, -30, 30, 60]) label(1, frame(0, d), (d > 0 ? '+' : '') + d + '°');
    }
    if (layers & 4) line(2, range(0, 360).map(ra => frame(ra, 0)));
    if (layers & 8) {
        const rotation = A.Rotation_ECT_EQD(time);
        line(3, range(0, 360).map(l => {
            const eq = A.EquatorFromVector(A.RotateVector(rotation, A.VectorFromSphere(new A.Spherical(
                0, l, 1), time)));
            return frame(eq.ra * 15, eq.dec);
        }));
    }
    if (layers & 16) {
        line(4, range(fullSphere ? -90 : 0, 90).map(h => C.ray(0, h)));
        line(4, range(0, fullSphere ? 180 : 90).map(h => C.ray(180, 90 - h)));
    }
    const constellations = [];
    if (figures) {
        const anchors = new Map(figures.anchors.map(a => [a.hip, frame(a.ra_deg, a.dec_deg)]));
        for (const f of figures.constellations) {
            const vectors = [...new Set(f.segments.flat())].map(id => anchors.get(id)),
                sum = vectors.reduce(C.add, [0, 0, 0]),
                center = C.dot(sum, sum) < 1e-10 ? vectors[0] : C.unit(sum),
                n = vectors.filter(v => v[2] >= 0).length;
            constellations.push({
                id: f.iau_code,
                title: f.name_latin,
                vectors,
                center,
                radius: Math.max(...vectors.map(v => Math.acos(C.clamp(C.dot(v, center), -1, 1)) / C.D)),
                status: n === 0 ? 'Bajo el horizonte' : n === vectors.length ? 'Sobre el horizonte' :
                    'Parcialmente sobre el horizonte'
            });
            if (layers & 32)
                for (const [a, b] of f.segments) {
                    const points = C.arc(anchors.get(a), anchors.get(b), !fullSphere);
                    if (points.length > 1) lines.push({
                        layer: 5,
                        points
                    });
                }
            if (layers & 64) label(6, frame(f.label_ra_deg, f.label_dec_deg), f.name_latin);
        }
    }
    return {
        t,
        location,
        axes,
        pathAxes: [[1,0,0],[0,1,0],[0,0,1]].map(v => {
            const eq = A.EquatorFromVector(A.RotateVector(A.Rotation_EQJ_EQD(time), new A.Vector(...v, time)));
            return frame(eq.ra * 15, eq.dec);
        }),
        stars,
        objects,
        lines,
        labels,
        constellations,
        fullSphere,
        fraction
    };
}
onmessage = async ({
    data: m
}) => {
    try {
        if (m.type === 'init') {
            initPromise = initialize(m.config);
            await initPromise;
            return;
        }
        await initPromise;
        if (m.type === 'trajectories') {
            await trajectories(m);
        } else if (m.type === 'search') {
            const found = C.search(entries.filter(e => m.instruments || !(e.type === 'body' && ['Uranus',
                'Neptune'
            ].includes(e.id))), m.query);
            postMessage({
                type: 'search',
                request: m.request,
                results: found
            });
        } else if (m.type === 'background') {
            const id = ++backgroundRevision;
            await new Promise(r => setTimeout(r, 0));
            if (id !== backgroundRevision) return;
            const bitmap = await renderBackground(m);
            if (id === backgroundRevision && bitmap) postMessage({
                type: 'background',
                request: m.request,
                bitmap
            }, [bitmap]);
            else bitmap?.close();
        } else if (m.type === 'scene') {
            const id = ++revision; /* yield so obsolete queued requests can invalidate this batch */
            await new Promise(r => setTimeout(r, 0));
            if (id !== revision) return;
            const scene = calculate(m.t, m.location, m.layers, m.fullSphere === true);
            lastScene = scene;
            if (id === revision) postMessage({
                type: 'scene',
                request: m.request,
                scene
            });
        }
    } catch (e) {
        postMessage({
            type: 'error',
            request: m.request,
            scope: m.type,
            message: String(e)
        });
    }
};

async function loadTexture() {
    if (!texturePromise) texturePromise = (async () => {
        const bytes = await checkedBytes(resourceConfig.textureSmall, resourceConfig.textureSmallHash);
        const blob = new Blob([bytes], { type: 'image/webp' }),
            bitmap = await createImageBitmap(blob),
            canvas = new OffscreenCanvas(bitmap.width, bitmap.height),
            context = canvas.getContext('2d', {
                willReadFrequently: true
            });
        context.drawImage(bitmap, 0, 0);
        bitmap.close();
        textureData = context.getImageData(0, 0, canvas.width, canvas.height);
        return textureData;
    })().catch(e => {
        texturePromise = null;
        throw e;
    });
    return texturePromise;
}
async function renderBackground(m) {
    const scene = m.scene ?? lastScene;
    if (!scene || scene.t !== m.sceneTime) return null;
    if (m.milky) await loadTexture();
    const camera = m.camera,
        scale = Math.min(1, 1024 / Math.max(camera.w, camera.h));
    const w = Math.max(1, Math.round(camera.w * scale)),
        h = Math.max(1, Math.round(camera.h * scale));
    const canvas = new OffscreenCanvas(w, h),
        context = canvas.getContext('2d');
    const image = context.createImageData(w, h),
        data = image.data;
    const direction = C.camera(camera.direction, camera.w / camera.h);
    const sun = scene.objects[0].v,
        moon = scene.objects[1].v;
    const columns = 40,
        rows = Math.min(64, Math.max(24, Math.round(40 * camera.h / camera.w)));
    const vertices = [];
    // Match Android's mesh: evaluate sky/UV only at vertices, interpolate sRGB
    // and quantized texture alpha, and unwrap U separately for each triangle.
    for (let y = 0; y <= rows; y++)
        for (let x = 0; x <= columns; x++) {
            const sx = x / columns * camera.w,
                sy = y / rows * camera.h;
            const v = camera.view === 'circular' ?
                C.diskRay([(sx - camera.w / 2 - camera.r * camera.circle.p[0]) / (camera.r * camera.circle.z),
                    (sy - camera.h / 2 - camera.r * camera.circle.p[1]) / (camera.r * camera.circle.z)
                ]) :
                C.inverse([2 * sx / camera.w - 1, 2 * sy / camera.h - 1], direction);
            const sky = m.background === 'realistic' ? C.background(v, sun, moon, scene.fraction) : null;
            vertices.push({
                rgb: sky?.rgb ?? [0, 0, 0],
                uv: C.celestialUV(scene.axes.map(a => C.dot(v, a))),
                alpha: Math.round(255 * m.intensity * (sky?.texture ?? 1)) / 255
            });
        }
    const triangles = [];

    function triangle(ids) {
        const points = ids.map(id => vertices[id]),
            u = points.map(p => p.uv[0]);
        if (Math.max(...u) - Math.min(...u) > .5)
            for (let i = 0; i < 3; i++)
                if (u[i] < .5) u[i] += 1;
        return {
            points,
            u
        };
    }
    for (let y = 0; y < rows; y++)
        for (let x = 0; x < columns; x++) {
            const a = y * (columns + 1) + x,
                b = a + 1,
                c = a + columns + 1,
                d = c + 1;
            triangles.push(triangle([a, b, c]), triangle([b, d, c]));
        }
    const texture = m.milky && m.intensity > 0 ? textureData : null;
    for (let y = 0; y < h; y++)
        for (let x = 0; x < w; x++) {
            const gx = (x + .5) * columns / w,
                gy = (y + .5) * rows / h;
            const col = Math.floor(gx),
                row = Math.floor(gy),
                fx = gx - col,
                fy = gy - row;
            const second = fx + fy > 1,
                t = triangles[2 * (row * columns + col) + (second ? 1 : 0)];
            const k0 = second ? 1 - fy : 1 - fx - fy,
                k1 = second ? fx + fy - 1 : fx,
                k2 = second ? 1 - fx : fy;
            const [p0, p1, p2] = t.points;
            let alpha = 0,
                ix = 0,
                iy = 0,
                tx = 0,
                ty = 0;
            if (texture) {
                const u = k0 * t.u[0] + k1 * t.u[1] + k2 * t.u[2];
                const v = k0 * p0.uv[1] + k1 * p1.uv[1] + k2 * p2.uv[1];
                const px = C.wrap(u, 1) * texture.width - .5;
                const py = C.clamp(v * texture.height - .5, 0, texture.height - 1);
                ix = Math.floor(px);
                iy = Math.floor(py);
                tx = px - ix;
                ty = py - iy;
                alpha = k0 * p0.alpha + k1 * p1.alpha + k2 * p2.alpha;
            }
            const index = 4 * (y * w + x);
            for (let channel = 0; channel < 3; channel++) {
                let color = k0 * p0.rgb[channel] + k1 * p1.rgb[channel] + k2 * p2.rgb[channel];
                if (texture) {
                    const sample = (xx, yy) => texture.data[4 * (Math.min(texture.height - 1, yy) * texture
                        .width + C.wrap(xx, texture.width)) + channel];
                    const top = sample(ix, iy) * (1 - tx) + sample(ix + 1, iy) * tx;
                    const bottom = sample(ix, iy + 1) * (1 - tx) + sample(ix + 1, iy + 1) * tx;
                    color = color * (1 - alpha) + (top * (1 - ty) + bottom * ty) * alpha;
                }
                data[index + channel] = Math.round(color);
            }
            data[index + 3] = 255;
        }
    context.putImageData(image, 0, 0);
    return canvas.transferToImageBitmap();
}

// Celestial geocentric curves: no observer rotation at the sampling dates.
let trajectoryRevision = 0;
const trajectoryCache = new Map();
async function trajectories(m) {
    const rev = ++trajectoryRevision, result = [];
    for (const window of m.windows) {
        const spec = bodySpecs.slice(2).find(s => s[0] === window.id);
        if (!spec || !Number.isFinite(window.start) || !Number.isFinite(window.end) ||
            window.end <= window.start || window.end-window.start > 367*86400000) throw Error('trajectory interval');
        const key = JSON.stringify(window);
        let curve = trajectoryCache.get(key);
        if (!curve) {
            const points = [], step = (window.id === 'Mercury' ? .5 : 1)*86400000;
            const count = Math.ceil((window.end-window.start)/step);
            for (let i=0;i<=count;i++) {
                if (i%24===0) {
                    await new Promise(r=>setTimeout(r,0));
                    if (rev!==trajectoryRevision) return;
                }
                const t = Math.min(window.end,window.start+i*step), time = A.MakeTime(new Date(t));
                const v = A.GeoVector(window.id,time,true), longitude = A.Ecliptic(v).elon;
                points.push({t,v:C.unit(arr(v)),longitude});
            }
            points.forEach((p,i)=>{
                const next=points[Math.min(i+1,points.length-1)], prev=points[Math.max(0,i-1)];
                p.retrograde = C.wrap(next.longitude-prev.longitude+180)-180 < 0;
            });
            curve = {...window,title:spec[1],color:spec[2],points};
            trajectoryCache.set(key,curve);
            while(trajectoryCache.size>14) trajectoryCache.delete(trajectoryCache.keys().next().value);
        }
        result.push(curve);
    }
    if (rev===trajectoryRevision) postMessage({type:'trajectories',request:m.request,curves:result});
}
