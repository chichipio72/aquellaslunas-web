(function () {
    'use strict';
    document.querySelectorAll('[data-app-carousel]').forEach((carousel) => {
        const track = carousel.querySelector('.android-app-gallery');
        const previous = carousel.querySelector('[data-carousel-previous]');
        const next = carousel.querySelector('[data-carousel-next]');
        const positions = carousel.querySelector('[data-carousel-positions]');
        const slides = [...track.children];
        let offsets = [];
        let current = 0;
        let frame = null;
        const move = (index) => track.scrollTo({ left: offsets[Math.max(0, Math.min(offsets.length - 1, index))] });
        const showArrow = (button, visible) => {
            if (!visible && document.activeElement === button) track.focus({ preventScroll: true });
            button.hidden = !visible;
        };
        function update() {
            const maximum = Math.max(0, track.scrollWidth - track.clientWidth);
            const start = track.getBoundingClientRect().left;
            const targets = slides.map((slide) => Math.min(maximum, Math.max(0, slide.getBoundingClientRect().left - start + track.scrollLeft)));
            offsets = targets.filter((offset, index) => index === 0 || Math.abs(offset - targets[index - 1]) > 2);
            current = offsets.reduce((nearest, offset, index) => Math.abs(offset - track.scrollLeft) < Math.abs(offsets[nearest] - track.scrollLeft) ? index : nearest, 0);
            if (positions.children.length !== offsets.length) {
                const hadFocus = positions.contains(document.activeElement);
                positions.replaceChildren(...offsets.map((_, index) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.setAttribute('aria-label', `Ir a posición ${index + 1} de ${offsets.length}`);
                    button.setAttribute('aria-controls', track.id);
                    button.addEventListener('click', () => move(index));
                    return button;
                }));
                if (hadFocus) positions.children[current]?.focus({ preventScroll: true });
            }
            [...positions.children].forEach((button, index) => {
                if (index === current) button.setAttribute('aria-current', 'true');
                else button.removeAttribute('aria-current');
            });
            positions.hidden = maximum <= 2;
            showArrow(previous, track.scrollLeft > 2);
            showArrow(next, track.scrollLeft < maximum - 2);
        }
        const scheduleUpdate = () => {
            if (frame !== null) return;
            frame = requestAnimationFrame(() => { frame = null; update(); });
        };
        previous.addEventListener('click', () => move(current - 1));
        next.addEventListener('click', () => move(current + 1));
        track.addEventListener('scroll', scheduleUpdate, { passive: true });
        track.addEventListener('keydown', (event) => {
            if (event.target !== track || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            move(event.key === 'Home' ? 0 : event.key === 'End' ? offsets.length - 1 : current + (event.key === 'ArrowRight' ? 1 : -1));
        });
        if ('ResizeObserver' in window) new ResizeObserver(scheduleUpdate).observe(track);
        else window.addEventListener('resize', scheduleUpdate);
        update();
    });
})();
