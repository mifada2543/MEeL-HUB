(function () {
  "use strict";

  var hlsScript = document.currentScript && document.currentScript.dataset.hlsSrc;
  var miniState = window.meelVideoMiniState;
  var shell = null;
  var video = null;
  var titleEl = null;
  var muteBtn = null;
  var hls = null;
  var hlsReady = null;
  var lastSaved = 0;
  var transitionId = 0;

  var ICON_EXPAND =
    '<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M3 3h7v2H5v5H3V3zm11 0h7v7h-2V5h-5V3zM3 14h2v5h5v2H3v-7zm16 5h-5v2h7v-7h-2v5z"/></svg>';
  var ICON_CLOSE =
    '<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>';
  var ICON_VOLUME =
    '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/></svg>';
  var ICON_MUTED =
    '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><line x1="23" y1="9" x2="17" y2="15"/><line x2="17" y1="9" x2="23" y2="15"/></svg>';

  function loadHls() {
    if (window.Hls) return Promise.resolve(window.Hls);
    if (!hlsReady) {
      hlsReady = new Promise(function (resolve, reject) {
        if (!hlsScript) return reject(new Error("HLS tidak tersedia"));
        var script = document.createElement("script");
        script.src = hlsScript;
        script.onload = function () {
          window.Hls ? resolve(window.Hls) : reject(new Error("HLS tidak tersedia"));
        };
        script.onerror = function () {
          script.remove();
          reject(new Error("HLS gagal dimuat"));
        };
        document.head.appendChild(script);
      }).catch(function (error) {
        hlsReady = null;
        throw error;
      });
    }
    return hlsReady;
  }

  function updateMuteIcon() {
    if (!muteBtn || !video) return;
    var muted = video.muted || video.volume === 0;
    muteBtn.innerHTML = muted ? ICON_MUTED : ICON_VOLUME;
    muteBtn.title = muted ? "Suarakan" : "Bisukan";
    muteBtn.setAttribute("aria-label", muteBtn.title);
  }

  function openFull(id) {
    if (!id) return;
    if (video && Number.isFinite(video.currentTime)) {
      var active = miniState.read();
      if (active && Number(active.id) === Number(id)) {
        miniState.savePosition(video.currentTime);
      }
    }
    var saved = miniState.read();
    var position =
      saved && Number(saved.id) === Number(id)
        ? Number(saved.position) || 0
        : 0;
    var url = "watch?v=" + encodeURIComponent(id);
    if (position > 1) url += "&t=" + Math.floor(position);
    window.location.href = url;
  }

  function buildShell() {
    if (shell) return shell;
    shell = document.createElement("div");
    shell.id = "mini-player-shell";

    video = document.createElement("video");
    video.id = "meel-mini-video";
    video.playsInline = true;
    video.preload = "metadata";
    video.setAttribute("aria-label", "Video sedang diputar");
    video.controls = true;

    var expand = document.createElement("button");
    expand.type = "button";
    expand.id = "mini-expand-btn";
    expand.title = "Buka player penuh";
    expand.setAttribute("aria-label", expand.title);
    expand.innerHTML = ICON_EXPAND;
    expand.addEventListener("click", function (e) {
      e.stopPropagation();
      var current = miniState.read();
      openFull(current && current.id);
    });

    var close = document.createElement("button");
    close.type = "button";
    close.id = "mini-close-btn";
    close.title = "Tutup mini player";
    close.setAttribute("aria-label", close.title);
    close.innerHTML = ICON_CLOSE;
    close.addEventListener("click", function (e) {
      e.stopPropagation();
      teardown();
    });

    var info = document.createElement("div");
    info.id = "mini-player-info";
    info.title = "Kembali ke video penuh";
    var meta = document.createElement("div");
    meta.style.cssText = "flex:1;min-width:0;";
    titleEl = document.createElement("div");
    titleEl.id = "mini-info-title";
    var label = document.createElement("div");
    label.id = "mini-info-uploader";
    label.textContent = "Sedang diputar";
    meta.appendChild(titleEl);
    meta.appendChild(label);

    muteBtn = document.createElement("button");
    muteBtn.type = "button";
    muteBtn.id = "mini-mute-btn";
    muteBtn.innerHTML = ICON_VOLUME;
    muteBtn.addEventListener("click", function (e) {
      e.stopPropagation();
      if (!video) return;
      video.muted = !video.muted;
      if (!video.muted && video.volume === 0) video.volume = 1;
      updateMuteIcon();
    });
    muteBtn.addEventListener("volumechange", updateMuteIcon);
    info.appendChild(meta);
    info.appendChild(muteBtn);
    info.addEventListener("click", function () {
      var current = miniState.read();
      openFull(current && current.id);
    });

    shell.appendChild(video);
    shell.appendChild(expand);
    shell.appendChild(close);
    shell.appendChild(info);
    document.body.appendChild(shell);

    video.addEventListener("volumechange", updateMuteIcon);
    video.addEventListener("timeupdate", function () {
      if (!Number.isFinite(video.currentTime)) return;
      var now = Date.now();
      if (now - lastSaved < 5000) return;
      lastSaved = now;
      miniState.savePosition(video.currentTime);
    });
    updateMuteIcon();
    return shell;
  }

  function playVideo() {
    if (!video) return;
    var attempt = video.play();
    if (!attempt || !attempt.catch) return;
    attempt.catch(function (error) {
      if (error && error.name === "NotAllowedError" && video) {
        video.muted = true;
        updateMuteIcon();
        video.play().catch(function () {});
      }
    });
  }

  async function attachSource(info, position, requestId) {
    if (!video || !info || !info.src) throw new Error("Sumber video tidak tersedia");
    var isCurrent = function () {
      return requestId === transitionId && !!video;
    };

    if (hls) {
      hls.destroy();
      hls = null;
    }
    video.pause();
    video.removeAttribute("src");
    video.load();

    var applyPosition = function () {
      if (requestId !== transitionId || !video) return;
      if (position > 0 && Number.isFinite(video.duration)) {
        video.currentTime = Math.min(position, video.duration);
      }
    };

    if (info.isHls && video.canPlayType("application/vnd.apple.mpegurl") === "") {
      var Hls = await loadHls();
      if (requestId !== transitionId) return;
      if (!Hls.isSupported()) throw new Error("HLS tidak didukung");
      if (!isCurrent()) return;
      var instance = new Hls({ maxBufferLength: 10, startPosition: position || 0 });
      hls = instance;
      instance.on(Hls.Events.MEDIA_ATTACHED, function () {
        if (requestId !== transitionId) return;
        instance.loadSource(info.src);
      });
      instance.on(Hls.Events.MANIFEST_PARSED, function () {
        if (requestId !== transitionId) return;
        applyPosition();
        playVideo();
      });
      instance.on(Hls.Events.ERROR, function (_event, data) {
        if (requestId !== transitionId || !(data && data.fatal)) return;
        // Tidak memaksa restart saat request sudah diganti/dihentikan.
      });
      instance.attachMedia(video);
    } else {
      video.src = info.src;
      if (position > 0) {
        video.addEventListener("loadedmetadata", applyPosition, { once: true });
      }
      playVideo();
    }
  }

  async function fetchInfo(id) {
    var response = await fetch("watch?v=" + encodeURIComponent(id), {
      credentials: "same-origin",
    });
    if (!response.ok) throw new Error("Watch tidak tersedia");
    var doc = new DOMParser().parseFromString(await response.text(), "text/html");
    var config = {};
    doc.querySelectorAll("script:not([src])").forEach(function (script) {
      var match = script.textContent.match(
        /window\.playerConfig\s*=\s*(\{[\s\S]*?\});/,
      );
      if (match) {
        try {
          config = JSON.parse(match[1]);
        } catch (e) {}
      }
    });
    var element = doc.getElementById("main-video");
    return {
      src: config.videoSrc || (element && element.dataset.src) || "",
      isHls:
        config.isHls === true ||
        config.isHls === "true" ||
        (element && element.dataset.ishls === "true"),
      title: config.title || doc.title || "",
    };
  }

  async function switchTo(id, title) {
    var requestId = ++transitionId;
    var currentBefore = miniState.read() || {};
    var savedPosition =
      Number(currentBefore.id) === Number(id) ? currentBefore.position || 0 : 0;

    try {
      var info = await fetchInfo(id);
      if (requestId !== transitionId) return;

      var shownTitle = (title || info.title || "").trim();

      if (!shell) buildShell();
      if (titleEl) titleEl.textContent = shownTitle;

      miniState.write({ id: id, title: shownTitle, position: savedPosition });
      miniState.setActive(true);
      miniState.syncCards(document);

      if (requestId !== transitionId) return;
      await attachSource(info, savedPosition, requestId);
    } catch (error) {
      // Permintaan yang sudah diganti / ditutup / dilepas tidak relevan lagi.
      if (requestId === transitionId) throw error;
    }
  }

  function teardown() {
    transitionId++;
    if (hls) {
      hls.destroy();
      hls = null;
    }
    if (video) {
      video.pause();
      video.removeAttribute("src");
      video.load();
    }
    if (shell) {
      shell.remove();
      shell = null;
      video = null;
      titleEl = null;
      muteBtn = null;
    }
    miniState.clear();
  }

  function handleCardClick(event) {
    if (!miniState || !miniState.isActive()) return;
    var link = event.target.closest('a[href*="watch"], a[href*="/video/watch"]');
    if (!link) return;
    var card = link.closest("[data-video-id]");
    if (!card) return;
    event.preventDefault();
    event.stopPropagation();
    var id = card.dataset.videoId;
    if (!id) return;
    var playing = miniState.read() || {};
    if (String(playing.id) === String(id)) {
      openFull(id);
      return;
    }
    switchTo(id, card.dataset.videoTitle || "").catch(function () {
      if (miniState.isActive()) window.location.href = link.href;
    });
  }

  function boot() {
    if (!miniState) return;
    document.addEventListener("click", handleCardClick, true);
    document.addEventListener("htmx:afterSwap", function () {
      miniState.syncCards(document);
    });
    window.addEventListener("pagehide", function () {
      if (video && Number.isFinite(video.currentTime)) {
        miniState.savePosition(video.currentTime);
      }
    });

    var current = miniState.read();
    if (!current) return;
    switchTo(current.id, current.title).catch(function () {
      miniState.clear();
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
/* reference build: MEeL-C7H9N2 [video-index-mini] */
