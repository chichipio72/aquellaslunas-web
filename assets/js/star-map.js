/* Aquellas Lunas: scene orchestration, Canvas renderer and accessible browser interactions. */
(function() {
    'use strict';
    const root = document.querySelector('.star-map'),
        config = JSON.parse(document.querySelector('#star-map-config').textContent),
        C = StarMapCore,
        T = StarMapTime,
        $ = s => root.querySelector(s),
        $$ = s => [...root.querySelectorAll(s)],
        stage = $('.star-map-stage'),
        canvas = $('canvas'),
        ctx = canvas.getContext('2d'),
        selection = $('.star-map-selection'),
        bar = $('[data-time-bar]');
    const defaults = () => ({
        t: Date.parse(config.now),
        live: true,
        view: 'circular',
        circle: {
            z: 1,
            p: [0, 0]
        },
        direction: {
            a: 0,
            h: 30,
            f: 60
        },
        ...C.visualPreferences(null),
        selected: null,
        tab: 'references',
        context: null
    });
    let state = defaults(),
        scene = null,
        stars = new Map(),
        pointList = [],
        worker, request = 0,
        searchRequest = 0,
        bgRequest = 0,
        bg = null,
        bgKey = '',
        bgReadyKey = '',
        bgFailedKey = '',
        bgInFlight = null,
        bgPending = null,
        backgroundRenderer = null,
        pendingDraw = false,
        ready = false,
        immersive = false,
        clock = null,
        searchTimer = null,
        disposed = false;
    let legacyVisual = null, temporaryGroundHidden = false;
    try {
        const saved = JSON.parse(sessionStorage.getItem('al.star-map.screen.v1'));
        if (saved && saved.version !== 2) legacyVisual = saved;
        if (saved && T.valid(saved.t, config.location.timezone)) {
            state = {
                ...state,
                ...saved
            };
            if (!['circular', 'directional'].includes(state.view)) state.view = 'circular';
            if (!['black', 'realistic'].includes(state.background)) state.background = 'black';
            state.circle = {
                z: C.clamp(Number(state.circle?.z) || 1, 1, 12),
                p: Array.isArray(state.circle?.p) && state.circle.p.length === 2 && state.circle.p.every(
                    Number.isFinite) ? state.circle.p : [0, 0]
            };
            state.direction = {
                a: Number(state.direction?.a) >= 0 && Number(state.direction?.a) < 360 ? Number(state
                    .direction.a) : C.wrap(Number(state.direction?.a) || 0),
                h: C.clamp(Number(state.direction?.h) || 0, -90, 90),
                f: C.clamp(Number(state.direction?.f) || 60, 15, 100)
            };
            state.layers = Number(state.layers) & 127;
            state.intensity = C.clamp(Number(state.intensity) || 0, 0, 1);
            state.milky = state.milky === true;
            state.live = state.live === true;
        }
    } catch {}
    let storedVisual = null;
    try { storedVisual = JSON.parse(localStorage.getItem('al.star-map.visual.v1')); } catch {}
    Object.assign(state, C.visualPreferences(storedVisual, legacyVisual));
    if (state.showGround) state.direction.h = Math.max(0, state.direction.h);

    function groundVisible() { return state.showGround && !temporaryGroundHidden; }
    function saveVisual() {
        const visual = C.visualPreferences(state);
        try { localStorage.setItem('al.star-map.visual.v1', JSON.stringify(visual)); } catch {}
    }
    saveVisual();
    let manual = null;
    try {
        const raw = localStorage.getItem('al.star-map.magnitude.v1'),
            value = Number(raw);
        if (raw !== null && raw !== '' && Number.isFinite(value) && value >= -1.5 && value <= 6.5) manual =
            value;
    } catch {}
    const limit = () => manual ?? 6.5,
        zone = config.location.timezone;
    let contextualCenter = false;
    if (config.context && config.context.token !== state.context) {
        state.t = Date.parse(config.context.instant);
        state.live = false;
        state.selected = null;
        state.context = config.context.token;
        contextualCenter = true;
    }
    if (state.live) state.t = now();

    function now() {
        return globalThis.siteTimeContext?.simulated ? Date.parse(siteTimeContext.now) : Date.now();
    }

    function save() {
        try {
            const {t,live,view,circle,direction,selected,tab,context} = state;
            sessionStorage.setItem('al.star-map.screen.v1', JSON.stringify({version:2,t,live,view,circle,direction,selected,tab,context}));
        } catch {}
    }

    function status(message, retry = false) {
        const el = $('[data-map-status]');
        el.replaceChildren();
        el.hidden = !message;
        if (message) {
            el.append(document.createTextNode(message));
            if (retry) {
                const b = document.createElement('button');
                b.textContent = 'Reintentar';
                b.onclick = () => {
                    if (ready) calculate();
                    else start();
                };
                el.append(' ', b);
            }
        }
    }

    function layerError(message, action) {
        const el = $('.star-map-layer-error');
        el.replaceChildren();
        el.hidden = !message;
        if (message) {
            el.append(document.createTextNode(message));
            if (action) {
                const b = document.createElement('button');
                b.textContent = 'Reintentar';
                b.onclick = action;
                el.append(' ', b);
            }
        }
    }

    function start() {
        stage.setAttribute('aria-busy', 'true');
        root.dataset.catalog = 'loading';
        bgKey = '';
        bgInFlight = null;
        bgPending = null;
        bgFailedKey = '';
        worker?.terminate();
        ready = false;
        if (state.live) state.t = now();
        status('Cargando catálogo…');
        worker = new Worker(config.worker);
        worker.onmessage = receive;
        worker.onerror = () => {
            stage.setAttribute('aria-busy', 'false');
            status('No se pudo abrir el catálogo de estrellas.', true);
        };
        const assets = {};
        for (const k of ['core', 'engine', 'stars', 'figures', 'texture']) assets[k] = new URL(config[k],
            document.baseURI).href;
        worker.postMessage({
            type: 'init',
            config: {
                ...assets,
                starsHash: config.starsHash
            }
        });
    }

    function receive({
        data: m
    }) {
        if (disposed) return;
        if (m.type === 'ready') {
            stars = new Map(m.stars.map(s => [s.id, s]));
            pointList = m.stars.filter(s => s.ordinary).sort((a, b) => b.m - a.m || a.id - b.id);
            ready = true;
            root.dataset.catalog = 'ready';
            root.dataset.points = pointList.length;
            root.dataset.figures = m.figures?.constellations.length ?? 0;
            calculate();
            if ($('[data-search-dialog]').open) query();
        } else if (m.type === 'scene' && m.request === request) {
            scene = m.scene;
            diskCache = new WeakMap();
            scene.attenuations = new Map();
            scene.byStar = new Map(scene.stars.map(s => [s.id, s.v]));
            stage.setAttribute('aria-busy', 'false');
            root.dataset.sceneInstant = new Date(scene.t).toISOString();
            status('');
            if (!Number(root.dataset.figures) && (state.layers & 96)) layerError(
                'No se pudieron cargar las constelaciones.', start);
            else layerError('');
            if (contextualCenter) {
                state.selected = {
                    type: 'body',
                    id: config.context?.kind === 'solar_eclipse' ? 'Sun' : 'Moon',
                    located: true
                };
                centerEvent();
                contextualCenter = false;
            }
            sync();
            draw();
        } else if (m.type === 'background') {
            if (bgInFlight && m.request === bgInFlight.request) {
                const job = bgInFlight;
                bgInFlight = null;
                if (job.key === bgKey) {
                    bg?.close?.();
                    bg = m.bitmap;
                    bgReadyKey = job.key;
                    bgFailedKey = '';
                    clearBackgroundError();
                } else m.bitmap?.close();
                pumpBackground();
                draw();
            } else m.bitmap?.close();
        } else if (m.type === 'search' && m.request === searchRequest) showResults(m.results);
        else if (m.type === 'error') {
            if (m.scope === 'background' && bgInFlight && m.request === bgInFlight.request) {
                const job = bgInFlight;
                bgInFlight = null;
                if (job.key === bgKey && (state.milky || state.background === 'realistic')) {
                    bgFailedKey = job.key;
                    bg?.close?.();
                    bg = null;
                    layerError(state.milky ? 'No se pudo cargar la Vía Láctea.' : 'No se pudo cargar el fondo del cielo.', () => {
                        bgFailedKey = '';
                        draw();
                    });
                }
                pumpBackground();
                draw();
            } else if (m.scope === 'search') {
                searchError();
            } else if (m.scope === 'scene' && m.request === request) {
                status('No se pudo calcular el cielo para ese instante.', true);
                stage.setAttribute('aria-busy', 'false');
            } else if (m.scope === 'init') {
                stage.setAttribute('aria-busy', 'false');
                status('No se pudo abrir el catálogo de estrellas.', true);
                if ($('[data-search-dialog]').open) searchError();
            }
        }
    }

    function calculate() {
        if (!ready) return;
        stage.setAttribute('aria-busy', 'true');
        worker.postMessage({
            type: 'scene',
            request: ++request,
            t: state.t,
            location: config.location,
            layers: state.layers,
            fullSphere: state.view === 'directional' && !groundVisible()
        });
        sync();
    }

    function size() {
        const r = canvas.getBoundingClientRect(),
            d = Math.min(devicePixelRatio || 1, 2);
        if (canvas.width !== Math.round(r.width * d) || canvas.height !== Math.round(r.height * d)) {
            canvas.width = Math.round(r.width * d);
            canvas.height = Math.round(r.height * d);
        }
        return {
            w: r.width,
            h: r.height,
            d,
            r: Math.max(1, Math.min(r.width, r.height) / 2 - 28)
        };
    }
    let dimensions = size(),
        diskCache = new WeakMap(),
        cachedCamera = null,
        cachedPose = null;

    function projectionCamera() {
        const c = state.direction;
        if (!cachedPose || cachedPose.a !== c.a || cachedPose.h !== c.h || cachedPose.f !== c.f || cachedPose
            .w !== dimensions.w || cachedPose.height !== dimensions.h) {
            cachedCamera = C.camera(c, dimensions.w / dimensions.h);
            cachedPose = {
                ...c,
                w: dimensions.w,
                height: dimensions.h
            };
        }
        return cachedCamera;
    }

    function screen(v, extended = false) {
        if (!extended && v[2] < -1e-12 && (state.view === 'circular' || groundVisible())) return null;
        const {
            w,
            h,
            r
        } = dimensions;
        if (state.view === 'circular') {
            let p = diskCache.get(v);
            if (!p) {
                p = C.disk(v);
                diskCache.set(v, p);
            }
            return [w / 2 + r * (state.circle.z * p[0] + state.circle.p[0]), h / 2 + r * (state.circle.z * p[
                1] + state.circle.p[1])];
        }
        const p = C.project(v, projectionCamera());
        return p ? [(p[0] + 1) * w / 2, (p[1] + 1) * h / 2] : null;
    }

    function screenRay(p) {
        const {
            w,
            h,
            r
        } = dimensions;
        return state.view === 'circular' ? C.diskRay([(p[0] - w / 2 - r * state.circle.p[0]) / (r * state
            .circle.z), (p[1] - h / 2 - r * state.circle.p[1]) / (r * state.circle.z)]) : C.inverse([2 * p[
            0] / w - 1, 2 * p[1] / h - 1], projectionCamera());
    }

    function inView(p, margin = 0) {
        return p && p[0] >= -margin && p[1] >= -margin && p[0] <= dimensions.w + margin && p[1] <= dimensions
            .h + margin;
    }

    function skyPath() {
        const {
            w,
            h,
            r
        } = dimensions;
        ctx.beginPath();
        if (state.view === 'circular') ctx.arc(w / 2 + r * state.circle.p[0], h / 2 + r * state.circle.p[1],
            r * state.circle.z, 0, Math.PI * 2);
        else {
            const p = C.skyPolygon(projectionCamera(), groundVisible());
            p.forEach(([x, y], i) => ctx[i ? 'lineTo' : 'moveTo']((x + 1) * w / 2, (y + 1) * h / 2));
            ctx.closePath();
        }
    }

    function draw() {
        if (pendingDraw) return;
        pendingDraw = true;
        requestAnimationFrame(() => {
            pendingDraw = false;
            if (disposed) return;
            dimensions = size();
            const {
                w,
                h,
                d
            } = dimensions;
            // Choose the background for this exact camera before changing the visible canvas.
            // CPU fallback retains the entire prior frame while its paired background is pending.
            let backgroundImage = null;
            if (scene && (state.background === 'realistic' || state.milky)) {
                backgroundRenderer ??= new StarMapBackground(config.texture, () => {
                    if (backgroundRenderer?.textureReady) clearBackgroundError();
                    draw();
                }, () => {
                    if (state.milky) layerError('No se pudo cargar la Vía Láctea.', () => backgroundRenderer.retryTexture());
                });
                if (backgroundRenderer.draw(scene, state, dimensions)) {
                    backgroundImage = backgroundRenderer.canvas;
                    root.dataset.backgroundBackend = 'webgl';
                } else {
                    root.dataset.backgroundBackend = 'worker';
                    if (!background()) return;
                    if (bgReadyKey === bgKey) backgroundImage = bg;
                }
            } else {
                bgPending = null;
                bgKey = '';
                root.dataset.backgroundBackend = 'black';
                clearBackgroundError();
            }
            ctx.setTransform(d, 0, 0, d, 0, 0);
            ctx.clearRect(0, 0, w, h);
            ctx.fillStyle = '#000';
            ctx.fillRect(0, 0, w, h);
            if (!scene) return;
            ctx.save();
            skyPath();
            ctx.clip();
            if (backgroundImage) ctx.drawImage(backgroundImage, 0, 0, w, h);
            references();
            drawStars();
            drawBodies();
            ctx.restore();
            border();
            root.dataset.drawn = 'true';
        });
    }

    function clearBackgroundError() {
        if (/^No se pudo cargar (la Vía Láctea|el fondo del cielo)\./.test($('.star-map-layer-error').textContent)) layerError('');
    }

    function pumpBackground() {
        if (!bgInFlight && bgPending && ready) {
            bgInFlight = bgPending;
            bgPending = null;
            worker.postMessage(bgInFlight);
        }
    }

    function background() {
        const {w,h,r} = dimensions;
        const key = JSON.stringify([scene.t,w,h,state.view,state.circle,state.direction,state.background,state.milky,state.intensity]);
        bgKey = key;
        if (bg && bgReadyKey === key) return true;
        if (bgFailedKey === key) return true;
        if (bgInFlight?.key === key) bgPending = null;
        else bgPending = {
            type:'background', key, request:++bgRequest, sceneTime:scene.t,
            camera:{view:state.view,circle:structuredClone(state.circle),direction:{...state.direction},w,h,r},
            background:state.background,milky:state.milky,intensity:state.intensity
        };
        pumpBackground();
        return false;
    }
    const colors = ['#718B92', '#8C849D', '#6CADA5', '#B59C69', '#A17E83', '#8197AC', '#A2B4C6'];

    function stroke(points, color, width = .8) {
        ctx.beginPath();
        let active = false;
        const camera = projectionCamera();
        for (let i = 1; i < points.length; i++) {
            let a = points[i - 1],
                b = points[i];
            if (state.view === 'directional') {
                const clipped = C.clipSegment(a, b, camera, groundVisible());
                if (!clipped) {
                    active = false;
                    continue;
                } [a, b] = clipped;
            }
            const p = screen(a, true),
                q = screen(b, true);
            if (!p || !q) {
                active = false;
                continue;
            }
            if (!active) ctx.moveTo(...p);
            else ctx.lineTo(...p);
            ctx.lineTo(...q);
            active = true;
        }
        ctx.strokeStyle = color;
        ctx.lineWidth = width;
        ctx.stroke();
    }

    function references() {
        for (const line of scene.lines) {
            if (!(state.layers & (1 << line.layer))) continue;
            ctx.globalAlpha = .48;
            stroke(line.points, colors[line.layer], [0, 1, 5].includes(line.layer) ? .55 : .8);
        }
        ctx.globalAlpha = 1;
        const boxes = [];
        for (const label of scene.labels) {
            if (!(state.layers & (1 << label.layer))) continue;
            const p = screen(label.v);
            if (!inView(p)) continue;
            ctx.font = (label.layer === 6 ? '11.5' : '10') + 'px system-ui';
            const width = ctx.measureText(label.text).width,
                box = [p[0] - width / 2 - 4, p[1] - 11, p[0] + width / 2 + 4, p[1] + 6];
            if (box[0] < 0 || box[1] < 0 || box[2] > dimensions.w || box[3] > dimensions.h || boxes.some(b =>
                    box[0] < b[2] && box[2] > b[0] && box[1] < b[3] && box[3] > b[1])) continue;
            if (label.layer === 6) {
                const {
                    w,
                    h
                } = dimensions;
                if (box[0] < 110 && box[1] < 56 || box[2] > w - 220 && box[1] < 104 || state.view ===
                    'directional' && state.selected && box[3] > h - (immersive ? 178 : 110)) continue;
                if ([
                        [box[0], box[1]],
                        [box[2], box[1]],
                        [box[0], box[3]],
                        [box[2], box[3]]
                    ].some(p => (state.view === 'circular' || groundVisible()) && screenRay(p)[2] < 0)) continue;
            }
            boxes.push(box);
            ctx.textAlign = 'center';
            ctx.fillStyle = colors[label.layer];
            ctx.shadowColor = '#000';
            ctx.shadowBlur = 2;
            ctx.fillText(label.text, ...p);
            ctx.shadowBlur = 0;
        }
    }

    function selectedStar() {
        if (state.selected?.type !== 'star') return null;
        const s = stars.get(state.selected.id);
        return stars.get(s?.render) ?? s;
    }

    function drawStars() {
        let pin = state.selected?.located ? selectedStar() : null;
        const selectedId = selectedStar()?.id;
        const points = C.filter(pointList, limit(), pin),
            sun = scene.objects[0].v,
            moon = scene.objects[1].v;
        for (const s of points) {
            const v = scene.byStar.get(s.id),
                p = v && screen(v);
            if (!inView(p)) continue;
            const style = s.style;
            let attenuation = 1;
            if (state.background === 'realistic') {
                attenuation = scene.attenuations.get(s.id);
                if (attenuation === undefined) {
                    const b = C.background(v, sun, moon, scene.fraction);
                    attenuation = 1 - C.smooth(b.limit - .7, b.limit + .7, s.m);
                    scene.attenuations.set(s.id, attenuation);
                }
            }
            const rgb = style.rgb.join(',');
            if (style.halo > 0 && attenuation > 0) {
                const gradient = ctx.createRadialGradient(...p, 0, ...p, style.r * 2.4);
                gradient.addColorStop(0, `rgba(${rgb},${style.halo*attenuation})`);
                gradient.addColorStop(.45, `rgba(${rgb},${style.halo*attenuation*.45})`);
                gradient.addColorStop(1, `rgba(${rgb},0)`);
                ctx.fillStyle = gradient;
                ctx.beginPath();
                ctx.arc(...p, style.r * 2.4, 0, Math.PI * 2);
                ctx.fill();
            }
            ctx.globalAlpha = style.alpha * attenuation;
            ctx.fillStyle = `rgb(${rgb})`;
            ctx.beginPath();
            ctx.arc(...p, style.r, 0, Math.PI * 2);
            ctx.fill();
            ctx.globalAlpha = 1;
            if (selectedId === s.id) ring(p, 6);
        }
    }

    function allowedBodies() {
        return scene?.objects.filter(b => state.instruments || !['Uranus', 'Neptune'].includes(b.id)) ?? [];
    }

    function drawBodies() {
        for (const b of allowedBodies()) {
            const p = screen(b.v);
            if (!inView(p, b.r)) continue;
            ctx.globalAlpha = b.alpha;
            ctx.fillStyle = b.id === 'Moon' ? '#15181d' : b.color;
            ctx.beginPath();
            ctx.arc(...p, b.r, 0, Math.PI * 2);
            ctx.fill();
            if (b.id === 'Moon') {
                const q = b.light && screen(b.light, true);
                let theta = q ? Math.atan2(q[1] - p[1], q[0] - p[0]) : 0;
                ctx.fillStyle = '#e5e7ea';
                ctx.beginPath();
                C.lunarPolygon(b.fraction, theta).forEach(([x, y], i) => ctx[i ? 'lineTo' : 'moveTo'](p[0] + b
                    .r * x, p[1] + b.r * y));
                ctx.closePath();
                ctx.fill();
                ctx.strokeStyle = '#737b85';
                ctx.lineWidth = .5;
                ctx.beginPath();
                ctx.arc(...p, b.r, 0, Math.PI * 2);
                ctx.stroke();
            }
            ctx.globalAlpha = 1;
            if (state.selected?.type === 'body' && state.selected.id === b.id) ring(p, b.r + 4);
        }
    }

    function ring(p, r) {
        ctx.beginPath();
        ctx.arc(...p, r, 0, Math.PI * 2);
        ctx.lineWidth = 1;
        ctx.strokeStyle = '#b8cbdc';
        ctx.stroke();
    }

    function border() {
        if (state.view === 'circular') {
            skyPath();
            ctx.strokeStyle = '#778696';
            ctx.lineWidth = 1;
            ctx.stroke();
            const {
                w,
                h,
                r
            } = dimensions;
            ctx.font = '14px system-ui';
            ctx.fillStyle = '#bfcbd7';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            for (const [a, text] of [
                    [0, 'N'],
                    [90, 'E'],
                    [180, 'S'],
                    [270, 'O']
                ]) {
                const p = screen(C.ray(a, 0), true),
                    x = -Math.sin(a * C.D),
                    y = -Math.cos(a * C.D);
                ctx.fillText(text, p[0] + x * (a % 180 ? 14 : 12), p[1] + y * 12);
            }
            ctx.textBaseline = 'alphabetic';
        } else {
            stroke(Array.from({
                length: 361
            }, (_, a) => C.ray(a, 0)), '#778696', 1);
            ctx.font = '14px system-ui';
            ctx.fillStyle = '#bfcbd7';
            ctx.textAlign = 'center';
            for (let a = 0; a < 360; a += 45) {
                const p = screen(C.ray(a, 0), true);
                if (inView(p, 14)) ctx.fillText(cardinal(a), p[0], p[1] - 5);
            }
        }
    }

    function cardinal(a) {
        return ['N', 'NE', 'E', 'SE', 'S', 'SO', 'O', 'NO'][Math.floor(C.wrap(a + 22.5) / 45)];
    }

    function height(h) {
        return h < 0 ? 'Bajo el horizonte' : h > 85 ? 'Prácticamente encima nuestro' : h > 60 ? 'Muy alto' : h > 30 ? 'Alto' : h > 10 ?
            'A media altura' : 'Bajo';
    }

    function formatNumber(x, n = 1) {
        return x.toFixed(n).replace('.', ',');
    }

    function selectedObject() {
        if (!scene || !state.selected) return null;
        const s = state.selected;
        if (s.type === 'body') return scene.objects.find(b => b.id === s.id);
        if (s.type === 'constellation') return scene.constellations.find(c => c.id === s.id);
        const identity = stars.get(s.id),
            proxy = stars.get(identity?.render) ?? identity;
        return proxy ? {
            ...proxy,
            title: s.located ? identity.title : proxy.name,
            v: scene.byStar.get(proxy.id),
            identity
        } : null;
    }

    function description(type, o, located = false) {
        if (type === 'constellation') return 'Constelación · ' + o.status;
        const h = C.horizontal(o.v),
            status = h.h < 0 ? 'Bajo el horizonte' : 'Sobre el horizonte';
        if (type === 'body') return (h.h < 0 ? status : cardinal(h.a) + ' · ' + (h.h > 60 ? 'Muy alto' :
            height(h.h))) + ' · Magnitud ' + formatNumber(o.m) + (o.id === 'Moon' ? ' · ' + Math.round(
            o.fraction * 100) + '% iluminada' : '');
        return 'Magnitud del punto ' + formatNumber(o.m, 2) + ' · ' + o.constellation + (located || h.h < 0 ? ' · ' +
            status + (o.m > limit() ? ' · Fuera del límite de magnitud' : '') : '') + (o.identity && o
            .identity.id !== o.id ? ' · Punto representado: ' + o.name : '');
    }

    function sync() {
        root.dataset.view = state.view;
        $$('[data-view]').forEach(b => b.setAttribute('aria-pressed', b.dataset.view === state.view));
        const p = T.parts(state.t, zone),
            pad = x => String(x).padStart(2, '0');
        $('[data-map-date]').textContent = `${pad(p.d)}/${pad(p.m)}/${p.y} · ${pad(p.H)}:${pad(p.M)}`;
        $('[data-map-date]').dateTime = new Date(state.t).toISOString();
        $$('[data-step]').forEach(b => {
            if (b.dataset.step !== 'now') b.disabled = T.step(state.t, zone, b.dataset.step, Number(b
                .dataset.direction)) === null;
        });
        $('[data-reset]').hidden = state.view === 'circular' && state.circle.z === 1;
        $('[data-reset]').textContent = state.view === 'circular' ? 'Vista completa' : 'Vista inicial';
        $('[data-fullscreen]').hidden = state.view !== 'directional';
        $('[data-fullscreen]').textContent = immersive ? 'Salir' : 'Pantalla completa';
        $('[data-map-help]').textContent = state.view === 'circular' ? 'Mirá hacia arriba · Tocá un astro' :
            cardinal(state.direction.a) + ' · ' + height(state.direction.h) + ' · Arrastrá para mirar';
        $$('[data-layer]').forEach(b => b.checked = !!(state.layers & (1 << Number(b.dataset.layer))));
        $$('[data-instruments]').forEach(b => b.setAttribute('aria-pressed', String(state.instruments) === b
            .dataset.instruments));
        $$('[data-background]').forEach(b => b.setAttribute('aria-pressed', b.dataset.background === state
            .background));
        $('[data-ground]').checked = groundVisible();
        $('[data-restore-ground]').hidden = state.view !== 'directional' || groundVisible();
        $('[data-milky-way]').checked = state.milky;
        $('[data-intensity]').value = state.intensity;
        $('[data-magnitude]').value = limit();
        $('[data-magnitude-value]').textContent = formatNumber(limit());
        $('[data-magnitude-status]').textContent = manual === null ?
            'Valor predeterminado · sin estimación local' : 'Ajuste manual';
        $$('[data-tab]').forEach(b => b.setAttribute('aria-pressed', b.dataset.tab === state.tab));
        $$('[data-panel]').forEach(p => p.hidden = p.dataset.panel !== state.tab);
        const o = selectedObject();
        selection.hidden = !o;
        const target = o?.center ?? o?.v;
        $('[data-show-below]').hidden = !target || target[2] >= 0 || (state.view === 'directional' && !groundVisible());
        $('[data-eclipse-note]').hidden = !config.context?.kind?.endsWith('_eclipse');
        if (o) {
            $('[data-selection-title]').textContent = o.title;
            $('[data-selection-description]').textContent = description(state.selected.type, o, state.selected
                .located);
        }
        if (state.view === 'circular' && !immersive) {
            if (selection.parentElement === stage) stage.after(selection);
        } else if (selection.parentElement !== stage) stage.append(selection);
        save();
    }

    function center() {
        const o = selectedObject();
        if (!o) return;
        let v = o.center ?? o.v,
            h = C.horizontal(v);
        h.h = C.clamp(h.h, state.view === 'directional' && !groundVisible() ? -90 : 0, 90);
        v = C.ray(h.a, h.h);
        const p = C.disk(v);
        if (state.view === 'circular') {
            let z = Math.max(2, state.circle.z);
            if (o.vectors) {
                const visible = o.vectors.filter(v => v[2] >= 0),
                    d = visible.length ? Math.max(...visible.map(v => Math.hypot(...C.add(C.disk(v), C.mul(p, -
                        1))))) : 1;
                z = C.clamp(.82 / Math.max(d, .06), 1, 12);
            }
            state.circle = z <= 1 ? {
                z: 1,
                p: [0, 0]
            } : {
                z,
                p: C.mul(p, -z)
            };
        } else {
            state.direction.a = h.a;
            state.direction.h = h.h;
            if (o.vectors) {
                const aspect = dimensions.w / dimensions.h;
                state.direction.f = C.clamp(2 * Math.atan(Math.tan(Math.min(o.radius, 89) * C.D) / Math.min(1,
                    aspect)) / C.D * 1.12 + 4, 15, 100);
            }
        }
        sync();
        draw();
    }

    function centerEvent() {
        const kind = config.context?.kind;
        const targets = [scene.objects.find(b => b.id === (kind === 'solar_eclipse' ? 'Sun' : 'Moon'))];
        if (kind === 'solar_eclipse') targets.push(scene.objects.find(b => b.id === 'Moon'));
        if (kind === 'conjunction' && config.context.object) {
            const term = C.normalize(config.context.object);
            const body = allowedBodies().find(b => C.normalize(b.id) === term);
            const star = [...stars.values()].find(s => [s.title,...s.aliases].some(a => C.normalize(a) === term));
            if (body) targets.push(body);
            else if (star) targets.push({v:scene.byStar.get(star.render ?? star.id)});
        }
        const vectors = targets.filter(o => o?.v).map(o => o.v);
        if (!vectors.length) return;
        const centerVector = C.unit(vectors.reduce(C.add, [0,0,0]));
        const h = C.horizontal(centerVector), minAltitude = state.view === 'directional' && !groundVisible() ? -90 : 0;
        const aim = C.ray(h.a, Math.max(minAltitude, h.h));
        const radius = Math.max(...vectors.map(v => Math.acos(C.clamp(C.dot(v,centerVector),-1,1))/C.D));
        const fov = C.clamp(2*Math.atan(Math.tan(Math.max(5,radius)*C.D)/Math.min(1,dimensions.w/dimensions.h))/C.D*1.12+4,15,100);
        if (state.view === 'directional') state.direction = {a:h.a,h:Math.max(minAltitude,h.h),f:fov};
        else {
            const p = C.disk(aim), visible = vectors.filter(v => v[2]>=0);
            const distance = visible.length ? Math.max(...visible.map(v => Math.hypot(...C.add(C.disk(v),C.mul(p,-1))))) : 1;
            const z = C.clamp(.82/Math.max(distance,.12),2,8);
            state.circle = {z,p:C.mul(p,-z)};
        }
    }

    function restoreTemporaryGround() {
        const wasHidden = temporaryGroundHidden;
        temporaryGroundHidden = false;
        if (groundVisible()) state.direction.h = Math.max(0, state.direction.h);
        return wasHidden;
    }

    function select(type, id, located = false) {
        const restored = restoreTemporaryGround();
        state.selected = {
            type,
            id,
            located
        };
        if (type === 'constellation' && !(state.layers & 32)) {
            state.layers |= 32;
            calculate();
        }
        if (restored) calculate();
        if (located) center();
        else {
            sync();
            draw();
        }
    }

    function changeTime(t, live = false) {
        if (!T.valid(t, zone)) return;
        restoreTemporaryGround();
        state.t = t;
        state.live = live;
        scheduleClock();
        if (state.selected?.type === 'star') state.selected = null;
        calculate();
    }

    function actionStep(button) {
        if (button.dataset.step === 'now') changeTime(now(), true);
        else {
            const t = T.step(state.t, zone, button.dataset.step, Number(button.dataset.direction));
            if (t !== null) changeTime(t);
        }
    }

    function dateDialog() {
        const p = T.parts(state.t, zone),
            pad = x => String(x).padStart(2, '0');
        $('[data-date]').value = `${p.y}-${pad(p.m)}-${pad(p.d)}`;
        $('[data-clock]').value = `${pad(p.H)}:${pad(p.M)}`;
        $('[data-date-error]').textContent = '';
        $('[data-date-dialog]').showModal();
    }
    let hold = null;

    function stopHold() {
        if (hold) {
            clearTimeout(hold.timer);
            hold = null;
        }
    }
    $$('[data-step]').forEach(b => {
        b.addEventListener('pointerdown', e => {
            if (e.button !== 0 || b.disabled) return;
            e.preventDefault();
            stopHold();
            b.setPointerCapture(e.pointerId);
            const active = {
                repeated: false,
                count: 0,
                timer: null
            };
            hold = active;
            const repeat = () => {
                if (hold !== active) return;
                active.repeated = true;
                if (b.dataset.step === 'now') {
                    dateDialog();
                    return;
                }
                actionStep(b);
                if (b.disabled) {
                    stopHold();
                    return;
                }
                active.timer = setTimeout(repeat, active.count < 5 ? 240 : active.count <
                    15 ? 120 : 60);
                active.count++;
            };
            active.timer = setTimeout(repeat, 450);
        });
        b.addEventListener('pointerup', e => {
            e.preventDefault();
            const active = hold;
            stopHold();
            if (active && !active.repeated) actionStep(b);
        });
        b.addEventListener('pointercancel', stopHold);
        b.addEventListener('lostpointercapture', stopHold);
        b.addEventListener('click', e => {
            if (e.detail === 0) actionStep(b);
        });
        b.addEventListener('contextmenu', e => e.preventDefault());
    });
    $('[data-date-form]').onsubmit = e => {
        e.preventDefault();
        const r = T.manual($('[data-date]').value, $('[data-clock]').value, zone);
        if (r.error) $('[data-date-error]').textContent = r.error;
        else {
            $('[data-date-dialog]').close();
            changeTime(r.instant);
        }
    };
    $$('[data-close-dialog]').forEach(b => b.onclick = () => b.closest('dialog').close());
    $$('[data-view]').forEach(b => b.onclick = () => {
        if (state.view === b.dataset.view) return;
        if (b.dataset.view === 'directional' && state.circle.z > 1) {
            const h = C.horizontal(C.diskRay(C.mul(state.circle.p, -1 / state.circle.z)));
            state.direction.a = h.a;
            state.direction.h = C.clamp(h.h, groundVisible() ? 0 : -90, 90);
        } else if (b.dataset.view === 'circular') {
            const p = C.disk(C.ray(state.direction.a, Math.max(0, state.direction.h))),
                z = Math.max(2, state.circle.z);
            state.circle = {
                z,
                p: C.mul(p, -z)
            };
        }
        state.view = b.dataset.view;
        calculate();
        sync();
        draw();
    });
    $('[data-reset]').onclick = () => {
        if (state.view === 'circular') state.circle = {
            z: 1,
            p: [0, 0]
        };
        else state.direction = {
            a: 0,
            h: 30,
            f: 60
        };
        sync();
        draw();
    };
    $('[data-options]').onclick = () => {
        const panel = $('#map-options');
        panel.hidden = !panel.hidden;
        $('[data-options]').setAttribute('aria-expanded', !panel.hidden);
    };

    function closeOptions() {
        $('#map-options').hidden = true;
        $('[data-options]').setAttribute('aria-expanded', 'false');
    }
    document.addEventListener('pointerdown', e => {
        if (!e.target.closest('#map-options') && !e.target.closest('[data-options]')) closeOptions();
    });
    $$('[data-tab]').forEach(b => b.onclick = () => {
        state.tab = b.dataset.tab;
        sync();
    });
    $$('[data-layer]').forEach(b => b.onchange = () => {
        state.layers ^= 1 << Number(b.dataset.layer);
        saveVisual();
        calculate();
    });
    $$('[data-instruments]').forEach(b => b.onclick = () => {
        state.instruments = b.dataset.instruments === 'true';
        saveVisual();
        if (!state.instruments && state.selected?.type === 'body' && ['Uranus', 'Neptune'].includes(
                state.selected.id)) state.selected = null;
        sync();
        draw(false);
    });
    $$('[data-background]').forEach(b => b.onclick = () => {
        state.background = b.dataset.background;
        saveVisual();
        sync();
        draw();
    });
    $('[data-milky-way]').onchange = e => {
        state.milky = e.target.checked;
        saveVisual();
        if (!state.milky && $('.star-map-layer-error').textContent.startsWith(
                'No se pudo cargar la Vía Láctea.')) layerError('');
        sync();
        draw();
    };
    $('[data-intensity]').oninput = e => {
        state.intensity = Number(e.target.value);
        saveVisual();
        save();
        draw();
    };
    $('[data-magnitude]').oninput = e => {
        manual = Number(e.target.value);
        try {
            localStorage.setItem('al.star-map.magnitude.v1', String(manual));
        } catch {}
        sync();
        draw(false);
    };
    $('[data-magnitude-default]').onclick = () => {
        manual = null;
        try {
            localStorage.removeItem('al.star-map.magnitude.v1');
        } catch {}
        sync();
        draw(false);
    };
    $('[data-background-info]').onclick = () => {
        closeOptions();
        $('[data-info-dialog]').showModal();
    };
    $('[data-clear]').onclick = () => {
        if (restoreTemporaryGround()) calculate();
        state.selected = null;
        sync();
        draw(false);
    };
    $('[data-center]').onclick = center;
    function setGround(value) {
        temporaryGroundHidden = false;
        state.showGround = value;
        if (value) state.direction.h = Math.max(0, state.direction.h);
        saveVisual();
        calculate(); sync(); draw();
    }
    $('[data-ground]').onchange = e => setGround(e.target.checked);
    $('[data-restore-ground]').onclick = () => setGround(true);
    $('[data-show-below]').onclick = () => {
        temporaryGroundHidden = true;
        state.view = 'directional';
        center();
        calculate();
    };

    $('[data-locate]').onclick = () => {
        closeOptions();
        $('[data-search-dialog]').showModal();
        $('[data-search]').value = '';
        $('[data-search]').focus();
        query();
    };

    function searchError() {
        const el = $('[data-search-status]');
        el.replaceChildren(document.createTextNode('No se pudo abrir el buscador. '));
        const retry = document.createElement('button');
        retry.type = 'button';
        retry.textContent = 'Reintentar';
        retry.onclick = () => ready ? query() : start();
        el.append(retry);
    }

    function query() {
        if (!ready) {
            $('[data-search-status]').textContent = 'Cargando catálogo…';
            return;
        }
        $('[data-search-status]').textContent = '';
        worker.postMessage({
            type: 'search',
            request: ++searchRequest,
            query: $('[data-search]').value,
            instruments: state.instruments
        });
    }
    $('[data-search]').oninput = () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(query, 70);
    };

    function showResults(results) {
        const container = $('[data-results]');
        container.replaceChildren();
        for (const r of results) {
            let o;
            if (r.type === 'body') o = scene?.objects.find(o => o.id === r.id);
            else if (r.type === 'constellation') o = scene?.constellations.find(o => o.id === r.id);
            else {
                const s = stars.get(r.id),
                    p = stars.get(s?.render) ?? s;
                o = p ? {
                    ...p,
                    v: scene?.byStar.get(p.id)
                } : null;
            }
            const b = document.createElement('button');
            b.type = 'button';
            b.textContent = r.title;
            const small = document.createElement('small');
            small.textContent = r.type === 'constellation' ? 'Constelación' : r.type === 'star' ? 'Estrella' :
                r.id === 'Sun' ? 'Sol' : r.id === 'Moon' ? 'Luna' : 'Planeta';
            if (o?.v) {
                small.textContent += ' · ' + (o.v[2] < 0 ? 'Bajo el horizonte' : 'Sobre el horizonte');
                if (r.type === 'star' && o.m > limit()) small.textContent += ' · Fuera del límite de magnitud';
            } else if (o?.status) small.textContent += ' · ' + o.status;
            b.append(small);
            b.disabled = !o;
            b.onclick = () => {
                $('[data-search-dialog]').close();
                select(r.type, r.id, true);
            };
            container.append(b);
        }
        $('[data-search-status]').textContent = !results.length ? 'Sin coincidencias' : results.length === 40 ?
            'Primeras 40 coincidencias. Afiná la búsqueda.' : '';
    }

    function toggleImmersive(value) {
        immersive = value;
        document.body.classList.toggle('star-map-immersive', value);
        if (value) {
            history.pushState({
                starMapImmersive: true
            }, '');
            root.requestFullscreen?.().catch(() => {});
        } else if (document.fullscreenElement) document.exitFullscreen?.().catch(() => {});
        sync();
        draw();
    }
    $('[data-fullscreen]').onclick = () => {
        if (immersive) {
            if (history.state?.starMapImmersive) history.back();
            else toggleImmersive(false);
        } else toggleImmersive(true);
    };
    window.addEventListener('popstate', () => {
        if (immersive) toggleImmersive(false);
    });
    document.addEventListener('fullscreenchange', () => {
        if (immersive && !document.fullscreenElement) {
            if (history.state?.starMapImmersive) history.back();
            else toggleImmersive(false);
        }
    });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') {
            closeOptions();
            if (immersive && !document.fullscreenElement) history.back();
        }
    });
    const pointers = new Map();
    let gesture = null,
        gestureFrame = null;

    function pointerPos(e) {
        const r = canvas.getBoundingClientRect();
        return [e.clientX - r.left, e.clientY - r.top];
    }

    function metrics() {
        const p = [...pointers.values()];
        return p.length > 1 ? {
            focus: C.mul(C.add(p[0], p[1]), .5),
            distance: Math.hypot(...C.add(p[0], C.mul(p[1], -1)))
        } : {
            focus: p[0],
            distance: 0
        };
    }
    canvas.addEventListener('pointerdown', e => {
        if (e.button !== 0) return;
        flushGesture();
        canvas.setPointerCapture(e.pointerId);
        const p = pointerPos(e);
        pointers.set(e.pointerId, p);
        gesture = {
            ...metrics(),
            start: p,
            moved: false,
            pinch: pointers.size > 1
        };
    });
    // Pointer events arrive once per contact. Combine them per frame so a
    // symmetric pinch does not introduce a fictitious translation between fingers.
    function flushGesture() {
        if (gestureFrame !== null) cancelAnimationFrame(gestureFrame);
        gestureFrame = null;
        if (!gesture || !pointers.size) return;
        const old = gesture,
            m = metrics(),
            delta = C.add(m.focus, C.mul(old.focus, -1));
        const k = m.distance && old.distance ? m.distance / old.distance : 1;
        if (Math.hypot(...C.add(m.focus, C.mul(old.start, -1))) > 4 || pointers.size > 1) old.moved = true;
        if (old.moved && (delta[0] || delta[1] || k !== 1)) {
            move(delta, k, old.focus);
            draw();
        }
        gesture = {
            ...old,
            ...m
        };
    }
    canvas.addEventListener('pointermove', e => {
        if (!pointers.has(e.pointerId) || !gesture) return;
        pointers.set(e.pointerId, pointerPos(e));
        if (gestureFrame === null) gestureFrame = requestAnimationFrame(flushGesture);
    });

    function endPointer(e, cancel = false) {
        if (!pointers.has(e.pointerId)) return;
        flushGesture();
        const old = gesture;
        pointers.delete(e.pointerId);
        if (!cancel && !old?.moved && !old?.pinch && pointers.size === 0) pick(pointerPos(e));
        if (pointers.size) {
            gesture = {
                ...metrics(),
                start: [...pointers.values()][0],
                moved: true,
                pinch: true
            };
        } else {
            gesture = null;
            sync();
        }
    }
    canvas.addEventListener('pointerup', e => endPointer(e));
    canvas.addEventListener('pointercancel', e => endPointer(e, true));
    canvas.addEventListener('lostpointercapture', e => endPointer(e, true));

    function move(delta, k, focus = [dimensions.w / 2, dimensions.h / 2]) {
        if (state.view === 'circular') {
            const r = dimensions.r,
                f = [(focus[0] - dimensions.w / 2) / r, (focus[1] - dimensions.h / 2) / r];
            state.circle = C.zoom(state.circle, f, k, C.mul(delta, 1 / r));
        } else {
            const q = Math.tan(state.direction.f * C.D / 2);
            state.direction.a = C.wrap(state.direction.a - Math.atan(2 * delta[0] * q / dimensions.h) / C.D);
            state.direction.h = C.clamp(state.direction.h + Math.atan(2 * delta[1] * q / dimensions.h) / C.D,
                groundVisible() ? 0 : -90, 90);
            state.direction.f = C.clamp(2 * Math.atan(q / k) / C.D, 15, 100);
        }
        save();
    }
    canvas.addEventListener('wheel', e => {
        e.preventDefault();
        move([0, 0], Math.exp(-C.clamp(e.deltaY, -200, 200) * .002), pointerPos(e));
        sync();
        draw();
    }, {
        passive: false
    });
    canvas.addEventListener('dblclick', e => {
        if (state.view === 'circular') {
            move([0, 0], 2, pointerPos(e));
            sync();
            draw();
        }
    });
    canvas.addEventListener('keydown', e => {
        const deltas = {
            ArrowLeft: [25, 0],
            ArrowRight: [-25, 0],
            ArrowUp: [0, 25],
            ArrowDown: [0, -25]
        };
        if (deltas[e.key] || ['+', '=', '-'].includes(e.key)) {
            e.preventDefault();
            move(deltas[e.key] ?? [0, 0], e.key === '-' ? .8 : ['+', '='].includes(e.key) ? 1.25 : 1);
            sync();
            draw();
        }
    });

    function pick(p) {
        if (!scene || ((state.view === 'circular' || groundVisible()) && screenRay(p)[2] < 0)) {
            if (restoreTemporaryGround()) calculate();
            state.selected = null;
            sync();
            draw(false);
            return;
        }
        const nearest = list => list.map(o => ({
            o,
            p: screen(o.v)
        })).filter(x => inView(x.p, x.o.r || 0)).map(x => ({
            ...x,
            d: Math.hypot(x.p[0] - p[0], x.p[1] - p[1])
        })).filter(x => x.d <= Math.max(18, x.o.r || 0)).sort((a, b) => a.d - b.d)[0]?.o;
        let o = nearest(allowedBodies());
        if (o) {
            select('body', o.id);
            return;
        }
        const pin = state.selected?.located ? selectedStar() : null;
        o = nearest(C.filter(pointList, limit(), pin).map(s => ({
            ...s,
            v: scene.byStar.get(s.id)
        })));
        if (o) select('star', o.id);
        else {
            if (restoreTemporaryGround()) calculate();
            state.selected = null;
            sync();
            draw(false);
        }
    }
    new ResizeObserver(() => {
        draw();
    }).observe(stage);

    function scheduleClock() {
        clearInterval(clock);
        clock = null;
        if (!document.hidden && state.live) clock = setInterval(() => {
            if (ready) changeTime(now(), true);
        }, 30000);
    }

    function resumeClock() {
        if (!document.hidden && state.live && ready) changeTime(now(), true);
        scheduleClock();
        if (document.hidden) stopHold();
    }
    document.addEventListener('visibilitychange', resumeClock);
    window.addEventListener('blur', stopHold);
    window.addEventListener('pagehide', () => {
        save();
        stopHold();
        clearInterval(clock);
        worker?.terminate();
        disposed = true;
    });
    window.addEventListener('pageshow', e => {
        if (e.persisted) {
            disposed = false;
            start();
            resumeClock();
        }
    });
    sync();
    start();
    resumeClock();
})();
