const panel = document.querySelector('.plannerPanel');
const toggle = document.querySelector('#sheetToggle');
const compact = matchMedia('(max-width: 860px)');
function collapse(value) {
    panel.classList.toggle('folded', value);
    toggle.setAttribute('aria-expanded', String(!value));
    toggle.setAttribute('aria-label', value ? 'Развернуть планировщик' : 'Свернуть планировщик');
}
toggle.onclick = () => collapse(!panel.classList.contains('folded'));
compact.onchange = () => collapse(false);
const picker = document.querySelector('#pickMode');
new MutationObserver(() => {
    if (compact.matches) collapse(!picker.hidden);
}).observe(picker, {attributes:true, attributeFilter:['hidden']});
