(function () {
  "use strict";
  var src =
    (document.currentScript && document.currentScript.src) ||
    (function () {
      var s = document.getElementsByTagName("script");
      return s[s.length - 1] ? s[s.length - 1].src : "";
    })();
  var base = src.substring(0, src.lastIndexOf("/") + 1);
  var m = src.match(/[?&]v=([^&]+)/);
  var qs = m ? "?v=" + encodeURIComponent(m[1]) : "";
  var files = [
    "state.js",
    "loop-ui.js",
    "audio-state.js",
    "equalizer.js",
    "misc.js",
    "mini-player.js",
    "player-core.js",
    "karaoke.js",
  ];
  function wireSearchToggle() {
    var searchBtn = document.getElementById("music-search-icon-btn");
    var searchWrap = document.getElementById("music-search-wrap");
    if (!searchBtn || !searchWrap) return;
    searchBtn.addEventListener("click", function () {
      searchWrap.classList.add("is-open");
      searchBtn.setAttribute("aria-expanded", "true");
      var input = document.getElementById("m-search-watch");
      if (input) {
        input.focus();
        input.select();
      }
      var header = searchWrap.closest("nav");
      if (header) header.scrollIntoView({ block: "nearest" });
    });
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", wireSearchToggle);
  } else {
    wireSearchToggle();
  }

  window.MEEL_WATCH_BUNDLE = {
    base: base,
    qs: qs,
    files: files.map(function (f) {
      return base + f + qs;
    }),
  };
  if (document.readyState !== "loading") return;
  for (var i = 0; i < files.length; i++) {
    var s = document.createElement("script");
    s.src = base + files[i] + qs;
    s.async = false;
    document.head.appendChild(s);
  }
})();

/* reference build: MEeL-C9H11NO2 [1e3018b24229a8f8] */