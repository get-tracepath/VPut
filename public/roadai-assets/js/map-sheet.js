export function bindMapSheet(root) {
    const handle = root.querySelector('#sheetHandle');
    const mobile = matchMedia('(max-width: 740px)');
    const panel = root.querySelector('.plannerPanel');
    const stops = [0.09, 0.49, 0.94];
    let level = 1, start, dragged = false;
    function snap(index) {
        level = index;
        root.dataset.sheet = ['map','half','full'][level];
        root.style.removeProperty('--sheet-drag');
        handle.setAttribute('aria-expanded', String(level > 0));
        handle.title = ['Открыть маршрут', 'Развернуть панель', 'Свернуть к карте'][level];
        handle.setAttribute('aria-label',handle.title);
        handle.querySelector('span').textContent = ['Маршрут и расходы', 'Развернуть', 'К карте'][level];
        for (const child of panel.children) {
            if (child !== handle) child.inert = mobile.matches && level === 0;
        }
    }
    handle.onpointerdown = e => {
        if (!e.isPrimary || e.button !== 0) return;
        handle.setPointerCapture(e.pointerId);
        dragged = false;
        start = { y:e.clientY, height:panel.offsetHeight };
    };
    handle.onpointermove = e => {
        if (!start || !handle.hasPointerCapture(e.pointerId)) return;
        const dy = start.y - e.clientY;
        if (!dragged && Math.abs(dy) < 6) return;
        dragged = true;
        root.style.setProperty('--sheet-drag', Math.max(50, Math.min(root.clientHeight*.94, start.height+dy))+'px');
    };
    handle.onpointerup = e => {
        if (!start) return;
        const dy = start.y - e.clientY;
        if (dragged) {
            const ratio = panel.offsetHeight / root.clientHeight;
            snap(Math.abs(dy) < 28 ? level : dy > 0 ? (level === 1 || ratio > .72 ? 2 : 1) : (level === 1 || ratio < .27 ? 0 : 1));
        }
        start = null;
    };
    handle.onpointercancel = () => {start=null; snap(level)};
    handle.onclick = e => { if (!dragged || !e.detail) snap((level+1)%3); dragged=false; };
    handle.onkeydown = e => {
        if (['ArrowDown','ArrowUp'].includes(e.key)) {
            e.preventDefault();
            snap(Math.max(0,Math.min(2,level+(e.key==='ArrowUp'?1:-1))));
        }
    };
    root.addEventListener('sheet-change', e => { if (mobile.matches) snap(e.detail); });
    panel.addEventListener('focusin', e => {
        if (!mobile.matches || !e.target.matches('input:not([type=radio],[type=checkbox]),textarea,select')) return;
        snap(2);
        setTimeout(() => { if (document.activeElement===e.target) e.target.scrollIntoView({block:'nearest'}); },250);
    });
    root.querySelector('#budget').addEventListener('invalid', () => { if(mobile.matches) snap(2); },true);
    mobile.addEventListener('change',()=>snap(1));
    snap(1);
}
