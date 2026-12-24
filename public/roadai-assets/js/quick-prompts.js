// Decreasing scrollLeft moves the visible chips to the right. One extra
// copy makes the wrap seamless without duplicating keyboard stops.
export function bindPrompts(rail, toggle, field) {
    const set = rail.firstElementChild;
    const copy = set.cloneNode(true);
    copy.setAttribute('aria-hidden', 'true');
    for (const chip of copy.children) chip.tabIndex = -1;
    rail.prepend(copy);
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    let paused = reduced.matches, hover = false, focus = false, touching = false;
    let frame = 0, last = 0, position = 0, width = 0;
    function tick(now) {
        position -= Math.min(60, now - last) * .032;
        last = now;
        if (position <= 0) position += width;
        rail.scrollLeft = position;
        frame = requestAnimationFrame(tick);
    }
    function sync() {
        cancelAnimationFrame(frame);
        toggle.hidden = false;
        toggle.textContent = paused ? '▶' : 'Ⅱ';
        toggle.title = paused ? 'Запустить ленту запросов' : 'Остановить ленту запросов';
        toggle.setAttribute('aria-label', toggle.title);
        if (paused || hover || focus || touching || document.hidden || !width) return;
        position = rail.scrollLeft % width || width;
        last = performance.now();
        frame = requestAnimationFrame(tick);
    }
    new ResizeObserver(() => {
        width = set.offsetWidth;
        sync();
    }).observe(set);
    toggle.onclick = () => { paused = !paused; sync(); };
    reduced.onchange = () => { paused = reduced.matches; sync(); };
    document.addEventListener('visibilitychange', sync);
    rail.onpointerenter = e => { hover = e.pointerType === 'mouse'; sync(); };
    rail.onpointerleave = () => { hover = false; sync(); };
    rail.ontouchstart = () => { touching = true; sync(); };
    rail.ontouchend = rail.ontouchcancel = () => { touching = false; sync(); };
    rail.onfocusin = () => { focus = true; sync(); };
    rail.onfocusout = () => { focus = false; sync(); };
    rail.onclick = e => {
        const chip = e.target.closest('button');
        if (!chip) return;
        field.value = chip.textContent.trim();
        field.focus();
    };
}
