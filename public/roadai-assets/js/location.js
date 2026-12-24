// Only the choice is stored per account. Coordinates stay in memory on the chat page.
const key = 'vput.ai.geolocation.' + document.body.dataset.locationUser;
const dialog = document.querySelector('#geoChoice');
const state = document.querySelector('#originState');
const initial = state?.textContent;
let choice, attempt = 0;
try { choice = localStorage.getItem(key); } catch { /* Private window */ }
function remember(value) {
    try { localStorage.setItem(key, value); } catch { /* Private window */ }
}
export let locationReady = Promise.resolve({});
function locate() {
    const current = ++attempt;
    return new Promise(resolve => {
        const failed = error => {
            if (current === attempt) {
                const message = error?.code === 1 ? 'Доступ запрещён в браузере. Измените разрешения сайта или укажите город.' :
                    'Не удалось определить местоположение. Укажите город или повторите попытку.';
                if (state) state.textContent = message;
                if (dialog.open) dialog.querySelector('[role=status]').textContent = message;
            }
            resolve({});
        };
        if (!navigator.geolocation) return failed();
        navigator.geolocation.getCurrentPosition(({coords}) => {
            if (current !== attempt) return resolve({});
            remember('allow');
            dialog.close();
            if (state) state.textContent = 'Старт · ваше местоположение';
            resolve(state ? {lat:+coords.latitude.toFixed(2), lon:+coords.longitude.toFixed(2)} : {});
        }, failed, {timeout:6000, maximumAge:300000});
    });
}
if (dialog) {
    const open = () => dialog.showModal();
    const skip = () => {
        ++attempt;
        remember('city');
        locationReady = Promise.resolve({});
        if (state) state.textContent = initial;
        dialog.close();
    };
    document.querySelector('#geoSettings')?.addEventListener('click', open);
    document.querySelector('#geoSkip').onclick = skip;
    dialog.oncancel = skip;
    document.querySelector('#geoAllow').onclick = () => {
        dialog.querySelector('[role=status]').textContent = 'Ожидаем разрешения браузера…';
        locationReady = locate();
    };
    if (choice === 'allow' && state) locationReady = locate();
    if (!['allow','city'].includes(choice)) {
        const setup = document.querySelector('dialog[data-auto]');
        if (setup) setup.addEventListener('close', open, {once:true});
        else open();
    }
}
