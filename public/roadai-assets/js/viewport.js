// Some mobile browsers resize only the visual viewport when the keyboard opens.
const viewport = window.visualViewport;
const compact = matchMedia("(max-width: 930px)");
let frame;
function keepEditorVisible() {
    cancelAnimationFrame(frame);
    frame = requestAnimationFrame(() => {
        const field = document.activeElement;
        if (!compact.matches || !field.matches("textarea,input:not([type=checkbox],[type=radio])")) return;
        const editor = field.closest("#ask,.chatCompose") || field;
        const rect = editor.getBoundingClientRect();
        const top = viewport?.offsetTop || 0;
        const bottom = top + (viewport?.height || innerHeight);
        const menu = document.querySelector(".primaryNav");
        const dock = menu?.offsetHeight ? menu.getBoundingClientRect().top : innerHeight;
        if (rect.bottom > Math.min(dock, bottom) - 8 || rect.top < top + 64)
            editor.scrollIntoView({block:"center", behavior:"instant"});
    });
}
viewport?.addEventListener("resize", keepEditorVisible);
window.addEventListener("resize", keepEditorVisible);
