const compact = matchMedia('(max-width:930px)');
for (const label of document.querySelectorAll('.primaryNav [data-short]')) {
    const full = label.textContent;
    const update = () => { label.textContent = compact.matches ? label.dataset.short : full; };
    update();
    compact.addEventListener('change', update);
}
