// The lens at the edge of thick glass (header, menus, sheets, tab bar): it bends what is behind the rim like the bevel
// of a real pane. The optics come from @avenra/liquid-glass (MIT): a convex-squircle bevel refracted with Snell's law,
// baked into an SVG displacement map at the element's real pixel size, plus a specular rim.
//
// It is an enhancement on top of plain CSS glass (blur, fill, rim: see the Glass section of app.css) and only for browsers
// that accept an SVG filter inside backdrop-filter (Chromium). Elsewhere, and for people who asked for less
// transparency, nothing here runs and the glass is simply frosted.
import { buildMaps, createFilterSVG, injectImages } from '@avenra/liquid-glass';

const SELECTOR = '.glass-strong';

const supported = () => {
    try {
        return /Chrome\//.test(navigator.userAgent) && CSS.supports('backdrop-filter', 'url(#lens)') && !matchMedia('(prefers-reduced-transparency: reduce)').matches;
    } catch (e) {
        return false;
    }
};

if (supported()) {
    const lenses = new Map(); // element -> { id, key, svg, refs }
    const attrs = new MutationObserver((records) => {
        // Livewire's morphing removes the inline style we set; put it back before the next paint.
        for (const { target } of records) if (lenses.has(target)) apply(target);
    });
    let next = 1;
    let queued = false;

    const holder = () => {
        let el = document.getElementById('lens-defs');
        if (!el) {
            el = document.createElement('div');
            el.id = 'lens-defs';
            el.setAttribute('aria-hidden', 'true');
            document.body.appendChild(el);
        }
        return el;
    };

    function apply(el) {
        const width = Math.round(el.offsetWidth);
        const height = Math.round(el.offsetHeight);
        let lens = lenses.get(el);
        if (!width || !height) {
            // Not shown at the moment (a closed menu): nothing to refract yet.
            el.style.removeProperty('--lens');
            return;
        }
        const radius = Math.min(parseFloat(getComputedStyle(el).borderTopLeftRadius) || 16, width / 2, height / 2);
        const key = `${width}x${height}x${radius}`;
        if (!lens) {
            const id = `lens-${next++}`;
            const { svg, refs } = createFilterSVG({ filterId: id, width, height, blur: 0.4, scale: 30, saturation: 1.25, specularSlope: 0.45 });
            holder().appendChild(svg);
            lens = { id, key: '', svg, refs };
            lenses.set(el, lens);
            attrs.observe(el, { attributes: true, attributeFilter: ['style'] });
            new ResizeObserver(() => schedule()).observe(el);
        }
        if (lens.key !== key) {
            const bezelWidth = Math.max(6, Math.min(16, radius, Math.min(width, height) / 3));
            const maps = buildMaps({ width, height, radius, bezelWidth, glassThickness: 80, refractiveIndex: 1.5 });
            for (const image of [lens.refs.dispImgEl, lens.refs.specImgEl]) {
                image.setAttribute('width', width);
                image.setAttribute('height', height);
            }
            injectImages(lens.refs, maps.dispUrl, maps.specUrl);
            lens.refs.dispMapEl.setAttribute('scale', Math.round(Math.max(14, Math.min(34, bezelWidth * 2))));
            lens.key = key;
        }
        if (el.style.getPropertyValue('--lens') !== `url(#${lens.id})`) el.style.setProperty('--lens', `url(#${lens.id})`);
    }

    function scan() {
        queued = false;
        for (const [el, lens] of lenses) {
            if (!el.isConnected) {
                lens.svg.remove();
                lenses.delete(el);
            }
        }
        document.querySelectorAll(SELECTOR).forEach(apply);
    }

    function schedule() {
        if (!queued) {
            queued = true;
            requestAnimationFrame(scan);
        }
    }

    // Panels come and go as Livewire renders (a booking sheet opens): look again when the page changes.
    new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true });
    document.addEventListener('livewire:navigated', schedule);
    window.addEventListener('resize', schedule);
    schedule();
}
