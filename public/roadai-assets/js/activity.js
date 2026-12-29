// One indicator for overlapping foreground operations. Background polls stay silent.
const jobs = new Map();
const bar = document.createElement('div');
bar.className = 'vputActivity';
bar.role = 'status';
bar.hidden = true;
document.body.append(bar);

function refresh() {
    bar.textContent = [...jobs.values()].at(-1) || '';
    bar.hidden = !jobs.size;
}

export function begin(label) {
    const key = Symbol();
    const timer = setTimeout(() => {
        jobs.set(key, label);
        refresh();
    }, 180);
    return () => {
        clearTimeout(timer);
        if (jobs.delete(key)) refresh();
    };
}

let finish;
export function navigating(url) {
    finish?.();
    finish = begin(url.pathname.endsWith('/drivers') ? 'Ищем поездки…' : 'Загружаем…');
    setTimeout(finish, 20000);
}
window.addEventListener('pageshow', () => finish?.());
window.addEventListener('submit', event => {
    const form = event.target;
    if (!event.defaultPrevented && !form.target && form.method !== 'dialog')
        navigating(new URL(form.action));
});
window.addEventListener('click', event => {
    const a = event.target.closest('a[href]');
    if (!(a instanceof HTMLAnchorElement) || a.target || a.hasAttribute('download') || event.defaultPrevented ||
        event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const url = new URL(a.href, location.href);
    if (url.origin === location.origin && (url.pathname !== location.pathname || url.search !== location.search))
        navigating(url);
});

const notice = document.querySelector('#cookieNotice');
if (notice) {
    const key = 'vput.cookieNotice.v1';
    try { notice.hidden = localStorage.getItem(key) === 'seen'; }
    catch { notice.hidden = false; }
    notice.querySelector('button').onclick = () => {
        notice.hidden = true;
        try { localStorage.setItem(key, 'seen'); } catch { /* Storage is optional. */ }
    };
}
