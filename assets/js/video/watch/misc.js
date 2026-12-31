document.addEventListener("keydown", (e) => {
  if (window.meelResumeModalActive) return;
  if (window.meelKeyShortcutIgnored?.(e)) return;
  const n = e.key.toLowerCase();
  "l" === n && (e.preventDefault(), e.stopPropagation(), window.toggleLoop?.());
  "a" === n &&
    (e.preventDefault(), e.stopPropagation(), window.toggleAutoNext?.());
  "s" === n &&
    (e.preventDefault(), e.stopPropagation(), window.toggleUpscale?.());
  "b" === n &&
    (e.preventDefault(), e.stopPropagation(), window.toggleGlow?.());
});
function updateSearchExcludeId(e) {
  ["v-search-form", "v-mobile-search-form"].forEach((id) => {
    const form = document.getElementById(id);
    if (!form) return;
    const semantic = form.querySelector('input[name="semantic"]') ? "&semantic=1" : "";
    form.setAttribute("hx-get", `search?exclude=${e}${semantic}`);
    if (window.htmx) htmx.process(form);
  });
}
window.toggleDescription = function () {
  const e = document.getElementById("desc-text"),
    t = document.getElementById("btn-read-more");
  if (!e || !t) return;
  const n = e.classList.toggle("line-clamp-2");
  t.textContent = n ? "Selengkapnya" : "Lebih Sedikit";
};

/* reference build: MEeL-C3H7NO2S [067b343424aff1d0] */