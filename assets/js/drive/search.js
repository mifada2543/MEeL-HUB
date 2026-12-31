/* reference build: MEeL-C8H11NO2 [c06863d7935e416b] */
(function () {
  "use strict";

  var timer = null;

  function visibleInput() {
    var mobile = document.getElementById("search-input-mobile");
    var desktop = document.getElementById("search-input-desktop");
    if (mobile && mobile.offsetParent !== null) return mobile;
    if (desktop && desktop.offsetParent !== null) return desktop;
    return mobile || desktop;
  }

  function syncInputs(value, source) {
    ["search-input-desktop", "search-input-mobile"].forEach(function (id) {
      var input = document.getElementById(id);
      if (input && input !== source && input.value !== value) input.value = value;
    });
  }

  function applyFilter(value) {
    var keyword = String(value || "").toLowerCase().trim();
    var section = document.querySelector(".drive-section:not(.hidden)");
    if (!section) return;
    var visible = 0;
    section.querySelectorAll(".file-card, .glass").forEach(function (card) {
      if (card.classList.contains("drive-empty-search")) return;
      var nameEl = card.querySelector("h3");
      var fileName = nameEl ? nameEl.innerText.toLowerCase() : "";
      var show = keyword === "" || fileName.indexOf(keyword) !== -1;
      card.style.display = show ? "" : "none";
      if (show) visible++;
    });
    var empty = section.querySelector(".drive-empty-search");
    if (visible === 0 && keyword !== "") {
      if (!empty) {
        empty = document.createElement("div");
        empty.className = "drive-empty-search drive-empty col-span-full";
        empty.setAttribute("role", "status");
        var text = document.createElement("p");
        text.className = "drive-empty-text";
        text.textContent = window.MEEL_I18N && typeof window.MEEL_I18N.js === "function"
          ? window.MEEL_I18N.js("js.drive.no_search_results", "Tidak ada file yang cocok.")
          : "Tidak ada file yang cocok.";
        empty.appendChild(text);
        var grid = section.querySelector(".grid");
        if (grid) grid.appendChild(empty);
      }
      empty.style.display = "";
    } else if (empty) {
      empty.style.display = "none";
    }
  }

  window.filterDriveFiles = function (source) {
    var input = source && source.value !== undefined ? source : visibleInput();
    if (!input) return;
    syncInputs(input.value, input);
    applyFilter(input.value);
  };

  document.addEventListener("input", function (event) {
    var target = event.target;
    if (!target || (target.id !== "search-input-desktop" && target.id !== "search-input-mobile")) return;
    syncInputs(target.value, target);
    clearTimeout(timer);
    timer = setTimeout(function () { applyFilter(target.value); }, 180);
  });

  document.addEventListener("keydown", function (event) {
    if (event.key !== "Enter") return;
    var target = event.target;
    if (!target || (target.id !== "search-input-desktop" && target.id !== "search-input-mobile")) return;
    event.preventDefault();
    clearTimeout(timer);
    window.filterDriveFiles(target);
  });
})();
