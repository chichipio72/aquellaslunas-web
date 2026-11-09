/* IANA civil time using the browser's tzdb; no geolocation or device-zone inference. */
(function(root) {
    'use strict';
    const formats = new Map();

    function parts(t, zone) {
        let fmt = formats.get(zone);
        if (!fmt) {
            fmt = new Intl.DateTimeFormat('en-CA', {
                timeZone: zone,
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hourCycle: 'h23'
            });
            formats.set(zone, fmt);
        }
        const p = Object.fromEntries(fmt.formatToParts(new Date(t)).filter(p => p.type !== 'literal').map(
            p => [p.type, Number(p.value)]));
        return {
            y: p.year,
            m: p.month,
            d: p.day,
            H: p.hour,
            M: p.minute,
            s: p.second,
            ms: ((t % 1000) + 1000) % 1000
        };
    }
    const stamp = p => Date.UTC(p.y, p.m - 1, p.d, p.H, p.M, p.s || 0, p.ms || 0);
    const offset = (t, z) => stamp(parts(t, z)) - t;

    function candidates(p, z) {
        const target = stamp(p),
            offsets = new Set();
        for (let k = -3; k <= 3; k++) offsets.add(offset(target + k * 86400000, z));
        return [...offsets].map(o => target - o).filter(t => stamp(parts(t, z)) === target).sort((a, b) => a -
            b);
    }

    function valid(t, z) {
        if (!Number.isFinite(t)) return false;
        const p = parts(t, z),
            d = `${p.y}-${String(p.m).padStart(2,'0')}-${String(p.d).padStart(2,'0')}`;
        return d >= '1900-01-02' && d <= '2100-12-30';
    }

    function step(t, z, u, n) {
        let result;
        if (u === 'm' || u === 'H') result = t + n * (u === 'm' ? 60000 : 3600000);
        else {
            let p = parts(t, z);
            if (u === 'D') {
                const d = new Date(Date.UTC(p.y, p.m - 1, p.d + n));
                p = {
                    ...p,
                    y: d.getUTCFullYear(),
                    m: d.getUTCMonth() + 1,
                    d: d.getUTCDate()
                };
            } else {
                const d = new Date(Date.UTC(p.y, p.m - 1 + n, 1));
                p = {
                    ...p,
                    y: d.getUTCFullYear(),
                    m: d.getUTCMonth() + 1,
                    d: Math.min(p.d, new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 0))
                        .getUTCDate())
                };
            }
            const c = candidates(p, z),
                prev = offset(t, z);
            if (c.length) result = c.find(x => offset(x, z) === prev) ?? c[0];
            else {
                const target = stamp(p),
                    choices = [];
                for (let k = -3; k <= 3; k++) {
                    const o = offset(target + k * 86400000, z),
                        x = target - o;
                    if (stamp(parts(x, z)) >= target) choices.push(x);
                }
                result = Math.min(...choices);
            }
        }
        return valid(result, z) ? result : null;
    }

    function manual(date, time, z) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || !/^\d{2}:\d{2}$/.test(time)) return {
            error: 'Usá una fecha entre 1900 y 2100.'
        };
        const [y, m, d] = date.split('-').map(Number), [H, M] = time.split(':').map(Number), p = {
            y,
            m,
            d,
            H,
            M,
            s: 0,
            ms: 0
        }, s = new Date(stamp(p));
        if (s.getUTCFullYear() !== y || s.getUTCMonth() + 1 !== m || s.getUTCDate() !== d || H > 23 || M >
            59 || date < '1900-01-02' || date > '2100-12-30') return {
            error: 'Usá una fecha entre 1900 y 2100.'
        };
        const c = candidates(p, z);
        return c.length === 1 ? {
            instant: c[0]
        } : {
            error: 'La hora es inexistente o ambigua por cambio horario. Elegí otra.'
        };
    }
    root.StarMapTime = {
        parts,
        stamp,
        offset,
        candidates,
        valid,
        step,
        manual
    };
})(globalThis);
