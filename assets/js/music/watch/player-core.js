(function () {
  "use strict";
  var I18N = window.MEEL_I18N || { js: function (key, fallback, params) {
    if (!params) return fallback;
    return String(fallback).replace(/\{(\w+)\}/g, function (m, n) {
      return Object.prototype.hasOwnProperty.call(params, n) ? params[n] : m;
    });
  } };
  var isWatchDocFreshLoad = true;
  function updateVisualizerUI(on) {
    const btn = document.getElementById("btn-vis"),
      label = document.getElementById("vis-text"),
      cava = document.getElementById("cava-container");
    _setTogglePillUI(btn, on);
    if (label) label.innerText = on ? I18N.js('js.music_watch.vis_on', 'Vis Aktif') : I18N.js('js.music_watch.vis_off', 'Vis Mati');
    if (cava) {
      cava.style.display = on ? "flex" : "none";
      cava.classList.toggle("hidden", !on);
    }
  }
  function buildVisualizerBars(engine) {
    const cava = document.getElementById("cava-container");
    if (!cava) return;
    function barCount() {
      let w = cava.clientWidth;
      if (w <= 0)
        w = window.innerWidth >= 1024 ? 0.32 * window.innerWidth : window.innerWidth - 32;
      return w < 180 ? 12 : w < 280 ? 18 : w < 400 ? 24 : w < 600 ? 32 : 40;
    }
    function rebuild() {
      const n = barCount();
      cava.innerHTML = "";
      const frag = document.createDocumentFragment();
      const bars = [];
      for (let i = 0; i < n; i++) {
        const el = document.createElement("div");
        el.className =
          "flex-1 bg-gradient-to-t from-orange-600 to-orange-400 rounded-t-sm transition-all duration-75";
        el.style.cssText =
          "height:100%;min-width:1px;transform-origin:bottom;will-change:transform;transform:scaleY(0.04)";
        frag.appendChild(el);
        bars.push(el);
      }
      cava.appendChild(frag);
      if (engine.__vis) engine.__vis.setBars(bars);
    }
    rebuild();
    if (!cava.__meelResizeBound) {
      cava.__meelResizeBound = true;
      let debounce = null;
      window.addEventListener("resize", function () {
        clearTimeout(debounce);
        debounce = setTimeout(rebuild, 200);
      });
    }
  }
  function bindEngineOnce(engine) {
    if (engine.player.__meelCoreBound) return;
    engine.player.__meelCoreBound = true;
    const audio = engine.audio,
      player = engine.player;
    let loadingTimeout = null,
      secondaryTimeout = null,
      metadataLoaded = false,
      loadRetried = false,
      errorHandled = false,
      audioEndedNaturally = false;
    const RECOVERY_MAX_RETRIES = 15;
    const RECOVERY_COOLDOWN_MS = 8000;
    let recoveryRetryCount = 0;
    let isRecovering = false;
    let lastRecoveryTime = 0;
    let recoveryGeneration = 0;
    let recoveryRetryTimer = null;
    let pendingReadyHandler = null;
    let hasEverPlayed = false;
    var _musicOverlay = meelCreateReconnectOverlay({
      containerId: "player-container",
      color: "orange",
    });
    var _musicStuckDetector = meelCreateStuckDetector({
      interval: 3000,
      threshold: 6,
      isPaused: function () { return player.paused; },
      getCurrentTime: function () { return player.currentTime; },
      onStuck: function () {
        console.warn('⚠️ Music stream stalled');
        triggerStreamRecovery();
      },
    });
    var _musicWaitingTimeout = meelCreateWaitingTimeout({
      timeout: 10000,
      onTimeout: function () {
        console.warn('⚠️ Music audio waiting >10s, trigger recovery');
        triggerStreamRecovery();
      },
    });
    function triggerStreamRecovery() {
      if (isRecovering || !hasEverPlayed || player.paused) return;
      const generation = recoveryGeneration;
      var now = Date.now();
      if (now - lastRecoveryTime < RECOVERY_COOLDOWN_MS) return;
      if (recoveryRetryCount >= RECOVERY_MAX_RETRIES) {
        console.warn('⚠️ Music recovery: max retries reached');
        _musicOverlay.showFailed();
        return;
      }
      isRecovering = true;
      lastRecoveryTime = now;
      recoveryRetryCount++;
      _musicStuckDetector.stop();
      _musicOverlay.show();
      console.log('🔄 Music stream recovery #' + recoveryRetryCount + '...');
      var savedTime = player.currentTime || 0;
      var streamUrl = (window.MEEL_MUSIC_CONFIG && window.MEEL_MUSIC_CONFIG.streamUrl) || '';
      if (!streamUrl) { isRecovering = false; return; }
      var sep = streamUrl.indexOf('?') >= 0 ? '&' : '?';
      var freshUrl = streamUrl + sep + '_r=' + Date.now();
      audio.pause();
      audio.src = freshUrl;
      audio.load();
      function onReady() {
        if (generation !== recoveryGeneration) return;
        pendingReadyHandler = null;
        if (savedTime > 5) audio.currentTime = savedTime;
        audio.play().then(function () {
          if (generation !== recoveryGeneration) return;
          isRecovering = false;
          recoveryRetryCount = 0;
          _musicOverlay.hide();
          _musicStuckDetector.start();
          console.log('✅ Music stream recovered at ' + Math.floor(savedTime) + 's');
        }).catch(function (err) {
          if (generation !== recoveryGeneration) return;
          console.warn('⚠️ Music recovery play() failed:', err);
          isRecovering = false;
          recoveryRetryTimer = setTimeout(triggerStreamRecovery, RECOVERY_COOLDOWN_MS);
        });
      }
      pendingReadyHandler = onReady;
      if (audio.readyState >= 1) onReady();
      else audio.addEventListener('loadedmetadata', onReady, { once: true });
    }
    function startStuckDetector() {
      _musicStuckDetector.start();
    }
    function stopStuckDetector() {
      _musicStuckDetector.stop();
    }
    function startWaitingTimeout() {
      _musicWaitingTimeout.start();
    }
    function stopWaitingTimeout() {
      _musicWaitingTimeout.stop();
    }
    function resetStreamRecovery() {
      recoveryGeneration++;
      if (recoveryRetryTimer) {
        clearTimeout(recoveryRetryTimer);
        recoveryRetryTimer = null;
      }
      if (pendingReadyHandler) {
        audio.removeEventListener('loadedmetadata', pendingReadyHandler);
        pendingReadyHandler = null;
      }
      clearAllTimeouts();
      hideLoadingOverlay();
      stopStuckDetector();
      stopWaitingTimeout();
      isRecovering = false;
      recoveryRetryCount = 0;
      lastRecoveryTime = 0;
      errorHandled = false;
      _musicOverlay.hide();
    }
    window.__meelMusicResetRecovery = resetStreamRecovery;
    window.addEventListener("pagehide", resetStreamRecovery);
    window.addEventListener("pageshow", function (e) {
      if (!e.persisted) return;
      resetStreamRecovery();
      if (!player.paused && !audio.paused && !audio.ended) startStuckDetector();
    });
    audio.addEventListener('error', function () {
      var code = audio.error ? audio.error.code : 0;
      if (code === 2 && hasEverPlayed && !isRecovering) {
        console.warn('⚠️ Audio network error, attempting recovery...');
        triggerStreamRecovery();
        return;
      }
      if (errorHandled) return;
      errorHandled = true;
      audioEndedNaturally = false;
      clearAllTimeouts();
      hideLoadingOverlay();
      console.error("❌ Audio error [" + code + "]:", audio.error ? audio.error.message : "Gagal memuat audio");
      if (isFlacNow()) {
        showLoadingOverlay(I18N.js('js.music_watch.flac_load_failed', '⚠️ FLAC tidak dapat dimuat. Coba refresh halaman atau gunakan format lain.'));
      }
    });
    audio.addEventListener('stalled', function () {
      if (!player.paused && hasEverPlayed && !isRecovering) {
        console.warn('⚠️ Audio stalled event, starting waiting timeout...');
        startWaitingTimeout();
      }
    });
    audio.addEventListener('playing', function () {
      stopWaitingTimeout();
    });
    audio.addEventListener('canplay', function () {
      stopWaitingTimeout();
      if (isRecovering) {
        isRecovering = false;
        recoveryRetryCount = 0;
        _musicOverlay.hide();
        startStuckDetector();
      }
    });
    function isFlacNow() {
      const fn = (window.MEEL_MUSIC_CONFIG && window.MEEL_MUSIC_CONFIG.filename) || "";
      return fn.toLowerCase().endsWith(".flac");
    }
    function clearAllTimeouts() {
      clearTimeout(loadingTimeout);
      clearTimeout(secondaryTimeout);
      loadingTimeout = secondaryTimeout = null;
    }
    function showLoadingOverlay(msg) {
      _musicOverlay.hide();
      const container = document.getElementById("player-container");
      if (!container) return;
      let overlay = document.getElementById("flac-loading-overlay");
      if (!overlay) {
        overlay = document.createElement("div");
        overlay.id = "flac-loading-overlay";
        overlay.style.cssText =
          "position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;background:rgba(8,10,15,.85);z-index:50;border-radius:inherit;gap:12px;padding:20px;text-align:center;";
        const spinner = document.createElement("div");
        spinner.className =
          "animate-spin h-8 w-8 border-2 border-orange-500 border-t-transparent rounded-full";
        const text = document.createElement("p");
        text.id = "flac-loading-text";
        text.style.cssText =
          "color:#9ca3af;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.15em;";
        overlay.appendChild(spinner);
        overlay.appendChild(text);
        container.style.position = "relative";
        container.appendChild(overlay);
      }
      overlay.style.display = "flex";
      const txt = document.getElementById("flac-loading-text");
      if (txt) txt.textContent = msg || I18N.js('js.music_watch.loading_audio', 'Memuat audio...');
    }
    function hideLoadingOverlay() {
      const overlay = document.getElementById("flac-loading-overlay");
      if (overlay) overlay.style.display = "none";
    }
    engine.__armLoadingTimeout = function () {
      metadataLoaded = false;
      errorHandled = false;
      loadRetried = false;
      audioEndedNaturally = false;
      clearAllTimeouts();
      const isFlac = isFlacNow();
      const LOADING_TIMEOUT_MS = isFlac ? 20000 : 10000;
      loadingTimeout = setTimeout(function () {
        if (!metadataLoaded && !errorHandled) {
          showLoadingOverlay(I18N.js('js.music_watch.loading_large', 'Memuat file besar... ({format})', { format: isFlac ? "FLAC" : "audio" }));
          if (isFlac && !loadRetried) {
            loadRetried = true;
            audio.load();
          }
          secondaryTimeout = setTimeout(function () {
            if (!metadataLoaded && !errorHandled) {
              hideLoadingOverlay();
              showLoadingOverlay(I18N.js('js.music_watch.load_timeout', '⚠️ Waktu muat habis. Silakan refresh halaman atau coba format lain.'));
            }
          }, LOADING_TIMEOUT_MS);
        }
      }, LOADING_TIMEOUT_MS);
    };
    audio.addEventListener("loadedmetadata", function () {
      metadataLoaded = true;
      clearAllTimeouts();
      hideLoadingOverlay();
    });
    window.addEventListener("beforeunload", resetStreamRecovery);
    let rafId = null,
      visLastTs = 0,
      visualizerOn = window.innerWidth >= 1024,
      bitrateTimer = null,
      bars = [];
    function analyserData() {
      const analyser = engine.getAnalyser();
      if (!analyser) return null;
      const data = new Uint8Array(analyser.frequencyBinCount);
      analyser.getByteFrequencyData(data);
      return data;
    }
    function renderVisFrame() {
      const cava = document.getElementById("cava-container");
      if (!visualizerOn || !engine.getAnalyser() || player.paused || !cava) {
        cancelAnimationFrame(rafId);
        return;
      }
      const now = performance.now();
      if (now - visLastTs < 33.4) {
        rafId = requestAnimationFrame(renderVisFrame);
        return;
      }
      visLastTs = now;
      const data = analyserData();
      if (!data || !bars.length) {
        rafId = requestAnimationFrame(renderVisFrame);
        return;
      }
      const n = bars.length;
      for (let i = 0; i < n; i++) {
        const v = data[Math.floor(i * (data.length / n) * 0.7)];
        const h = Math.max(4, (v / 255) * 100);
        bars[i].style.transform = "scaleY(" + (h / 100).toFixed(3) + ")";
        const l = v / 255;
        let color = "#9ca3af";
        if (l > 0.75) color = "#22c55e";
        else if (l > 0.5) color = "#FB923C";
        else if (l > 0.25) color = "#eab308";
        bars[i].style.background = color;
      }
      rafId = requestAnimationFrame(renderVisFrame);
    }
    function refreshBitrate() {
      const label = document.getElementById("realtime-bitrate");
      if (!label || player.paused) return;
      if (!engine.getAnalyser() && !engine.ensureAudioContext()) return;
      const data = analyserData();
      if (!data) return;
      updateBitrateLabel(getRealtimeVbrValue(data), label);
    }
    function startBitrateLoop() {
      if (bitrateTimer) return;
      refreshBitrate();
      bitrateTimer = setInterval(refreshBitrate, 1000);
    }
    function stopBitrateLoop() {
      if (bitrateTimer) {
        clearInterval(bitrateTimer);
        bitrateTimer = null;
      }
    }
    engine.__vis = {
      isOn: function () {
        return visualizerOn;
      },
      setOn: function (v) {
        visualizerOn = v;
        if (v) {
          if (!engine.getAnalyser()) engine.ensureAudioContext();
          startBitrateLoop();
          if (!player.paused) renderVisFrame();
        } else {
          cancelAnimationFrame(rafId);
        }
      },
      setBars: function (newBars) {
        bars = newBars;
      },
    };
    function meelResumeCtx() {
      engine.ensureAudioContext();
    }
    document.addEventListener("click", meelResumeCtx);
    document.addEventListener("keydown", meelResumeCtx);
    window.toggleEqualizer = function () {
      eqEnabled = !eqEnabled;
      applyEqToFilters();
      updateEqUI();
      saveEqState();
    };
    window.toggleVisualizer = function () {
      const next = !engine.__vis.isOn();
      engine.__vis.setOn(next);
      updateVisualizerUI(next);
    };
    function applyPlayingVisualState(isPlaying) {
      const container = document.getElementById("player-container");
      const vinyl = document.querySelector(".vinyl-wrap .vinyl-spin");
      if (isPlaying) {
        isFinished = false;
        if (container) container.classList.add("playing");
        if (vinyl) vinyl.classList.add("playing");
        if (!engine.getAnalyser()) engine.ensureAudioContext();
        startBitrateLoop();
        if (engine.__vis.isOn()) renderVisFrame();
      } else {
        if (container) container.classList.remove("playing");
        if (vinyl) vinyl.classList.remove("playing");
        cancelAnimationFrame(rafId);
        stopBitrateLoop();
      }
      window.updateMiniPlayerUI && window.updateMiniPlayerUI();
    }
    engine.__syncPlayingVisualState = applyPlayingVisualState;
    player.on("play", function () {
      if (window.meelHealthAlertActive) {
        player.pause();
        return;
      }
      hasEverPlayed = true;
      applyPlayingVisualState(true);
      startStuckDetector();
      saveAudioState();
    });
    player.on("pause", function () {
      applyPlayingVisualState(false);
      stopStuckDetector();
      stopWaitingTimeout();
      saveAudioState();
    });
    let lastSecond = -1;
    player.on("timeupdate", function () {
      if (!isFinished && player.currentTime > 0 && player.currentTime < player.duration - 1) {
        const sec = Math.floor(player.currentTime);
        if (sec !== lastSecond) {
          lastSecond = sec;
          localStorage.setItem(storageKeyMusic, player.currentTime);

          if (sec % 5 === 0) saveAudioState();
        }
      }
      window.updateMiniPlayerUI && window.updateMiniPlayerUI();
      if (player.duration > 0 && !player.paused && player.currentTime >= player.duration - 0.5) {
        audioEndedNaturally = true;
      }
    });
    player.on("loadedmetadata", function () {
      window.updateMiniPlayerUI && window.updateMiniPlayerUI();
    });
    player.on("ended", function () {
      if (window.meelHealthAlertActive) return;
      stopStuckDetector();
      stopWaitingTimeout();
      hasEverPlayed = false;
      isRecovering = false;
      _musicOverlay.hide();
      const isGenuineEnd =
        audioEndedNaturally ||
        (player.duration > 0 && Math.abs(player.currentTime - player.duration) < 1.5) ||
        (player.currentTime > 0 && !audio.error && audio.ended === true);
      if (!isGenuineEnd) {
        console.warn("⚠️ ended fired tapi bukan natural end — skip redirect.");
        return;
      }
      if (isNavigating) return;
      isNavigating = true;
      stopBitrateLoop();
      localStorage.removeItem(storageKeyMusic);
      const next = window.MEEL_MUSIC_CONFIG.nextSongUrl;
      const rec = document.querySelector(".rekomendasi-item");
      const target = next || (rec ? rec.href : "");
      if (!target) {
        isNavigating = false;
        return;
      }
      if (window.meelNavigateView) {
        window.meelNavigateView(target, "watch", {
          onAfterSwap: function () {
            window.meelInitWatchPlayer();
            if (typeof checkDescriptionLengthMusic === 'function') {
              checkDescriptionLengthMusic();
            }
            isNavigating = false;
          },
        });
      } else {
        window.location.href = target;
      }
    });
  }
  window.meelInitWatchPlayer = function () {
    window.__meelCurrentView = "watch";
    if (typeof window.meelRebuildCommentPreview === "function") {
      const _ptxt = document.getElementById("comment-preview-text");
      if (_ptxt && !_ptxt.textContent.trim()) {
        window.meelRebuildCommentPreview();
      }
    }
    isMiniPlayerActive = false;
    const engine = window.meelGetAudioEngine();
    const slot = document.getElementById("player-audio-slot");
    if (!slot) return void console.error("❌ #player-audio-slot not found");
    if (!window.MEEL_MUSIC_CONFIG || !window.MEEL_MUSIC_CONFIG.id)
      return void console.error("❌ MEEL_MUSIC_CONFIG missing");
    if (typeof Plyr === "undefined") return void console.error("❌ Plyr not loaded");
    watchUrl = window.location.href;
    storageKeyMusic = "music_pos_" + window.MEEL_MUSIC_CONFIG.id;
    engine.mount(slot, { compact: false });
    audio = engine.audio;
    player = engine.player;
    window.player = player;
    if (!player) return void console.error("❌ Plyr init failed");
    bindEngineOnce(engine);
    if (engine.__syncPlayingVisualState) {
      engine.__syncPlayingVisualState(!engine.audio.paused);
    }
    const globalLoop = "true" === localStorage.getItem(MEEL_KEYS.GLOBAL_LOOP);
    loadEqState();
    updateEqUI();
    applyEqToFilters();
    let savedActive = false,
      savedTime = 0,
      savedPlaying = false,
      savedLoop = globalLoop;
    const raw = sessionStorage.getItem(MEEL_KEYS.AUDIO_STATE);
    if (raw) {
      try {
        const k = JSON.parse(raw);
        if ((k.musicId ?? k.id) == window.MEEL_MUSIC_CONFIG.id) {
          savedActive = true;
          savedTime = k.currentTime;
          savedPlaying = k.isPlaying;
          if (k.isLooping !== undefined) {
            savedLoop = k.isLooping;
            localStorage.setItem(MEEL_KEYS.GLOBAL_LOOP, String(k.isLooping));
          }
        }
      } catch (e) {
        console.warn("⚠️ Bad audio state:", e);
      }
    }
    const skipFromIndex = sessionStorage.getItem(MEEL_KEYS.SKIP_RESUME_ONCE) === "true";
    if (skipFromIndex) sessionStorage.removeItem(MEEL_KEYS.SKIP_RESUME_ONCE);
    if (skipFromIndex) window.__meelResumeSessionActive = true;
    if (isWatchDocFreshLoad) {
      isWatchDocFreshLoad = false;
      savedActive = false;
      savedTime = 0;
      savedPlaying = false;
    }
    const isFreshTrack = engine.loadTrack(
      {
        id: window.MEEL_MUSIC_CONFIG.id,
        streamUrl: window.MEEL_MUSIC_CONFIG.streamUrl,
        isLooping: savedLoop,
      },
      {
        autoplay: savedActive ? savedPlaying : false,
        startTime: savedActive ? savedTime : 0,
      },
    );
    buildVisualizerBars(engine);
    updateVisualizerUI(engine.__vis ? engine.__vis.isOn() : window.innerWidth >= 1024);
    if (!isFreshTrack) {
      const wantStream = window.MEEL_MUSIC_CONFIG.streamUrl || "";
      const haveSrc = engine.audio.currentSrc || engine.audio.src || "";
      const wantId = String(window.MEEL_MUSIC_CONFIG.id);
      let haveId = null;
      try {
        haveId = new URL(haveSrc, window.location.href).searchParams.get("id");
      } catch (e) {}
      if (wantStream && haveSrc && haveId !== null && haveId !== wantId) {
        engine.audio.src = wantStream;
        engine.audio.load();
        if (savedActive && savedPlaying) {
          const onReloadReady = function () {
            if (savedTime > 5) engine.audio.currentTime = savedTime;
            engine.audio.play().catch(function () {});
          };
          if (engine.audio.readyState >= HTMLMediaElement.HAVE_METADATA)
            onReloadReady();
          else
            engine.audio.addEventListener("loadedmetadata", onReloadReady, {
              once: true,
            });
        }
      } else if (savedActive && savedPlaying && engine.audio.paused) {
        if (savedTime > 5 && engine.audio.currentTime < 1) {
          engine.audio.currentTime = savedTime;
        }
        engine.audio.play().catch(function () {});
      }
      player.loop = engine.audio.loop;
      _applyLoopUI(player.loop);
      return;
    }
    engine.setLoop(savedLoop);
    updateLoopUI();
    saveAudioState();
    if (window.meelUpdateMediaSession) {
      meelUpdateMediaSession({
        title: window.MEEL_MUSIC_CONFIG.title || "",
        artist: window.MEEL_MUSIC_CONFIG.artist || "",
        artwork: window.MEEL_MUSIC_CONFIG.thumbnailUrl || "",
      });
    }
    if (engine.__armLoadingTimeout) engine.__armLoadingTimeout();
    const modalEl = document.getElementById("resume-modal"),
      btnResume = document.getElementById("btn-resume"),
      btnRestart = document.getElementById("btn-restart"),
      timeEl = document.getElementById("resume-time");
    if (modalEl && btnResume && btnRestart && timeEl) {
      if (skipFromIndex && !savedActive) skipResumeModalOnce = true;
      function showResumeModal() {
        var __startAt = (window.MEEL_MUSIC_CONFIG && window.MEEL_MUSIC_CONFIG.startAt) || 0;
        if (__startAt > 0) {
          try {
            player.currentTime = __startAt;
            var __p = player.play();
            if (__p && typeof __p.catch === "function") {
              __p.catch(function () {});
            }
          } catch (e) {}
          return true;
        }
        return window.meelResumeModal({
          storageKey: storageKeyMusic,
          durationMargin: 5,
          countdownPrefix: I18N.js('js.music_watch.restart_from_start_in', 'Otomatis putar dari awal dalam'),
          countdownDoneText: I18N.js('js.music_watch.restart_from_start_done', 'Otomatis putar dari awal...'),
          skipOnce: function () {
            if (skipResumeModalOnce || window.__meelResumeSessionActive) {
              skipResumeModalOnce = false;
              return true;
            }
            return false;
          },
          onShow: function () {
            audio.autoplay = player.autoplay = false;
            audio.currentTime = parseFloat(localStorage.getItem(storageKeyMusic));
          },
          onResume: function (pos) {
            player.currentTime = pos;
            player.play().catch(function () {});
          },
          onRestart: function () {
            localStorage.removeItem(storageKeyMusic);
            audio.currentTime = 0;
            player.play().catch(function () {});
          },
        });
      }
      function onFreshTrackReady() {
        const el = document.querySelector(".plyr");
        if (el) {
          el.tabIndex = 0;
          el.focus();
        }
        if (!savedActive) {
          const savedPos = localStorage.getItem(storageKeyMusic);
          const needsResume =
            savedPos &&
            parseFloat(savedPos) > 10 &&
            (!audio.duration || parseFloat(savedPos) < audio.duration - 5);
          if (needsResume) {
            const shown = showResumeModal();
            if (!shown) {
              localStorage.removeItem(storageKeyMusic);
              audio.currentTime = 0;
              player.play().catch(function () {});
            }
          } else {
            skipResumeModalOnce = false;
            player.play().catch(function () {});
          }
        }
      }
      if (audio.readyState >= HTMLMediaElement.HAVE_METADATA) onFreshTrackReady();
      else audio.addEventListener("loadedmetadata", onFreshTrackReady, { once: true });
    }
  };
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", window.meelInitWatchPlayer);
  } else {
    window.meelInitWatchPlayer();
  }
})();
/* reference build: MEeL-C5H5N5O [a1832848b09f9ef9] */