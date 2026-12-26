const form = document.querySelector('#rideFilters');
const dock = form.closest('.rideDock');
const header = document.querySelector('.siteHeader');
const summary = dock.querySelector('.rideCompact');
const { from, to, seats, date, sort } = form.elements;
const swap = form.querySelector('.rideSwap');
const mobile = matchMedia('(max-width: 740px)');
const stepButtons = form.querySelectorAll('[data-step]');
const dateText = form.querySelector('.rideDateField b');
const clearDate = form.querySelector('.rideClearDate');
const filters = document.querySelector('.filterToggle');
const filterOptions = document.getElementById('filterOptions');

function measure() {
    document.body.style.setProperty('--header-h', header.offsetHeight + 'px');
    document.body.style.setProperty('--dock-h', dock.offsetHeight + 'px');
}

const observer = new ResizeObserver(measure);
observer.observe(header);
observer.observe(dock);
measure();

// Keep the full form's footprint so collapsing it never shifts the results.
let expandedAt = null;
function compact(active) {
    dock.classList.toggle('isCompact', active);
    summary.hidden = !active;
    form.inert = active;
}
function onScroll() {
    if (expandedAt !== null && Math.abs(scrollY - expandedAt) > 90) expandedAt = null;
    const reduce = mobile.matches && scrollY > dock.offsetHeight && expandedAt === null;
    if (reduce && form.querySelector('input:focus')) return;
    if (reduce !== form.inert) compact(reduce);
}
function expand() {
    expandedAt = scrollY;
    compact(false);
}
summary.onclick = () => {
    expand();
    form.focus({preventScroll:true});
};
window.addEventListener('scroll', onScroll, {passive:true});
mobile.addEventListener('change', onScroll);
form.addEventListener('road:show', expand);
window.addEventListener('invalid', event => {
    if (form.contains(event.target)) expand();
    if (filterOptions.hidden && filterOptions.contains(event.target)) filters.click();
}, true);

function displayDate() {
    if (!date.value) return 'Любая дата';
    const value = new Date(date.value + 'T12:00');
    return value.toLocaleDateString('ru-RU', {
        day:'numeric', month:'short', year:date.value.slice(0,4) === date.min.slice(0,4) ? undefined : 'numeric'
    });
}
function updateBar() {
    const n = seats.valueAsNumber || 1;
    const wording = n === 1 ? 'место' : n >= 2 && n <= 4 ? 'места' : 'мест';
    summary.querySelector('strong').textContent =
        (from.value.trim() || 'Откуда угодно') + ' → ' + (to.value.trim() || 'Любой город');
    summary.querySelector('small').textContent = displayDate() + ' · ' + n + ' ' + wording;
    dateText.textContent = displayDate();
    clearDate.hidden = !date.value;
    for (const button of stepButtons) {
        button.disabled = Number(button.dataset.step) < 0 ? n <= Number(seats.min) : n >= Number(seats.max);
    }
}
function changed(field) {
    field.dispatchEvent(new Event('input',{bubbles:true}));
}

swap.hidden = false;
swap.onclick = () => {
    [from.value,to.value] = [to.value,from.value];
    changed(from);
    changed(to);
};
for (const button of stepButtons) {
    button.hidden = false;
    button.onclick = () => {
        seats.value = Math.max(Number(seats.min),Math.min(Number(seats.max),
            Math.round(seats.valueAsNumber || 1) + Number(button.dataset.step)));
        changed(seats);
    };
}
if (typeof date.showPicker === 'function') {
    dateText.hidden = false;
    date.onclick = () => {
        try { date.showPicker(); }
        catch { dateText.hidden = true; }
    };
}
clearDate.onclick = () => {
    date.value = '';
    changed(date);
};
form.addEventListener('input',updateBar);
window.addEventListener('pageshow', () => {updateBar(); onScroll()});
updateBar();

// Enhanced city suggestions. Keep partial searches and off-catalog destinations valid.
const normalize = s => s.trim().toLocaleLowerCase('ru').replaceAll('ё','е');
const towns = [...document.getElementById('rideTowns').options].map(option =>
    ({name:option.value,key:normalize(option.value)}));
function suggest(field) {
    const list = document.getElementById('suggest-' + field.name);
    field.removeAttribute('list');
    field.setAttribute('role','combobox');
    field.setAttribute('aria-autocomplete','list');
    field.setAttribute('aria-controls',list.id);
    field.setAttribute('aria-expanded','false');
    let index = -1;
    function close() {
        list.hidden = true;
        index = -1;
        field.removeAttribute('aria-activedescendant');
        field.setAttribute('aria-expanded','false');
    }
    function choose(row) {
        field.value = row.textContent;
        changed(field);
        close();
        field.blur();
    }
    function render() {
        close();
        if (document.activeElement !== field) return;
        const query = normalize(field.value);
        const other = normalize(field === from ? to.value : from.value);
        const matches = towns.filter(t => t.key !== other && t.key.startsWith(query)).slice(0,6);
        if (!matches.length || (matches.length === 1 && matches[0].key === query)) return;
        list.replaceChildren(...matches.map((town,i) => {
            const row = document.createElement('li');
            row.id = list.id+'-'+i;
            row.setAttribute('role','option');
            row.textContent = town.name;
            row.onclick = () => choose(row);
            return row;
        }));
        list.hidden = false;
        list.scrollTop = 0;
        field.setAttribute('aria-expanded','true');
    }
    field.onfocus = () => {field.select();render()};
    field.oninput = render;
    field.onblur = close;
    list.onmousedown = e => e.preventDefault();
    field.onkeydown = e => {
        if (e.isComposing) return;
        if (e.key === 'Escape') {close();return}
        if (e.key === 'Enter' && index >= 0) {
            e.preventDefault();
            choose(list.children[index]);
        }
        if (!['ArrowDown','ArrowUp'].includes(e.key)) return;
        if (list.hidden) render();
        if (list.hidden) return;
        e.preventDefault();
        const length = list.children.length;
        index = e.key === 'ArrowDown' ? (index+1)%length : (index<=0?length-1:index-1);
        for (const row of list.children) row.setAttribute('aria-selected',String(row === list.children[index]));
        const current = list.children[index];
        field.setAttribute('aria-activedescendant',current.id);
        current.scrollIntoView({block:'nearest'});
    };
}
suggest(from);
suggest(to);

// Sort the edited criteria too, even if the user has not yet pressed Search.
const sortSmall = document.querySelector('.rideSortSmall');
sortSmall.hidden = false;
function sortBy(mode) {
    const previous = sort.value;
    sort.value = mode;
    form.requestSubmit();
    sort.value = previous;
    sortSmall.querySelector('select').value = previous;
}
sortSmall.querySelector('select').onchange = e => sortBy(e.target.value);
document.querySelectorAll('[data-sort]').forEach(link => link.onclick = e => {
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    sortBy(link.dataset.sort);
});
form.addEventListener('formdata',e => {
    for(const [name,value] of [...e.formData]) {
        if (value === '') e.formData.delete(name);
    }
});
