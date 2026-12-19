const tabs = [...document.querySelectorAll(".staff > nav a[href^='#']")];
if (tabs.length) {
    const select = () => {
        const selected = tabs.find(a => a.hash === location.hash) || tabs[0];
        for (const link of tabs) {
            document.getElementById(link.hash.slice(1)).hidden = link !== selected;
            if (link === selected) link.setAttribute("aria-current","page");
            else link.removeAttribute("aria-current");
        }
    };
    select();
    window.addEventListener("hashchange", select);
}
