// Only soften the edge if there is actually more content behind it.
const tracks = document.querySelectorAll(".journeyTrack,.deskMenu,.railTrack,.msReplies,.msFilters,.staffNav");
function edges(track) {
    const end = track.scrollWidth - track.clientWidth - track.scrollLeft;
    const value = [track.scrollLeft > 2 ? "left" : "",end > 2 ? "right" : ""].join(" ").trim();
    if (value !== (track.dataset.edge || "")) {
        if (value) track.dataset.edge = value;
        else delete track.dataset.edge;
    }
}
const observer = new ResizeObserver(entries => entries.forEach(entry => edges(entry.target)));
for (const track of tracks) {
    observer.observe(track);
    track.addEventListener("scroll", () => edges(track), {passive:true});
}
document.fonts.ready.then(() => tracks.forEach(edges));
for (const quote of document.querySelectorAll("blockquote,#reviews .tile p,.reviewText")) {
    if (/^[«“„"]/.test(quote.textContent.trim())) quote.dataset.quoted = "";
}
