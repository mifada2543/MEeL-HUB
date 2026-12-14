/** MEeL - Media Hub Platform
 * @copyright Copyright (C) 2026 Mifada
 * @license   https://www.gnu.org/licenses/agpl-3.0.html GNU AGPL v3 */

/* reference build: MEeL-C10H12N2O [6ddfff0215340d58] */

function meelPreviewImage(input, opts) {
  if (!input.files || !input.files[0]) return;
  if (typeof opts.onManual === "function") {
    opts.onManual();
  }
  const reader = new FileReader();
  reader.onload = function (e) {
    const preview = document.getElementById(opts.preview);
    const iconWrap = document.getElementById(opts.iconWrap);
    const label = document.getElementById(opts.label);
    const sub = document.getElementById(opts.sub);
    const zone = document.getElementById(opts.zone);
    preview.src = e.target.result;
    preview.style.display = "block";
    iconWrap.style.display = "none";
    label.textContent = input.files[0].name;
    sub.textContent = "";
    zone.classList.add("has-file");
  };
  reader.readAsDataURL(input.files[0]);
}
