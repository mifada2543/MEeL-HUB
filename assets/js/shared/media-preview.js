/* reference build: MEeL-C₂H₅NO₂ [6311a0f162de9cbf] */
(() => {
  const hlsScript = document.currentScript.dataset.hlsSrc;
  const hover = matchMedia("(hover:hover) and (pointer:fine) and (prefers-reduced-motion:no-preference)");
  const controlsIdleMs = 1800;
  const audioStorageKey = window.MEEL_KEYS && window.MEEL_KEYS.VIDEO_PREVIEW_AUDIO;
  let current;
  let hlsReady;
  function readAudioPrefs() {
    const fallback = { muted: true, volume: 1 };
    if (!audioStorageKey) return fallback;
    try {
      const raw = sessionStorage.getItem(audioStorageKey);
      if (!raw) return fallback;
      const saved = JSON.parse(raw);
      if (!saved || typeof saved !== "object") return fallback;
      const volume = Number(saved.volume);
      const safeVolume = Number.isFinite(volume) ? Math.min(1, Math.max(0, volume)) : 1;
      return { muted: saved.muted !== false || safeVolume === 0, volume: safeVolume };
    } catch (e) {
      return fallback;
    }
  }
  function writeAudioPrefs(video) {
    if (!audioStorageKey || !video) return;
    const volume = Number.isFinite(video.volume) ? Math.min(1, Math.max(0, video.volume)) : 1;
    try {
      sessionStorage.setItem(audioStorageKey, JSON.stringify({
        muted: !!video.muted || volume === 0,
        volume: volume,
      }));
    } catch (e) {}
  }
  function syncAudioControls(job) {
    if (!job?.video || !job.sound) return;
    job.sound.setAttribute("aria-pressed", String(!job.video.muted && job.video.volume > 0));
    if (job.volume) job.volume.value = String(job.video.volume);
  }
  function miniPlayerActive() {
    const shell = document.getElementById("mini-player-shell");
    const shellVisible = !!shell && shell.style.display !== "none";
    return !!(
      (window.__meelVideoMiniActive ||
        (document.body && document.body.dataset.videoMiniActive === "true")) &&
      shellVisible
    );
  }
  function loadHls() {
    if (window.Hls) return Promise.resolve(window.Hls);
    if (!hlsReady) {
      hlsReady = new Promise((resolve, reject) => {
        const script = document.createElement("script");
        let settled = false;
        const fail = () => {
          if (settled) return;
          settled = true;
          script.remove();
          reject(new Error("HLS gagal dimuat"));
        };
        script.src = hlsScript;
        script.async = true;
        script.onload = () => {
          if (settled) return;
          clearTimeout(timeout);
          if (window.Hls) {
            settled = true;
            resolve(window.Hls);
          } else {
            fail();
          }
        };
        script.onerror = fail;
        const timeout = setTimeout(fail, 10000);
        document.head.append(script);
      }).catch((error) => {
        hlsReady = null;
        throw error;
      });
    }
    return hlsReady;
  }
  function stop() {
    if (!current) return;
    const job = current;
    current = null;
    clearTimeout(job.timer);
    clearTimeout(job.retryTimer);
    hideControls(job);
    job.request.abort();
    job.visibility?.disconnect();
    job.hls?.destroy();
    if (job.video) {
      job.video.pause();
      job.video.removeAttribute("src");
      job.video.load();
      job.video.remove();
      job.progress.remove();
      job.time.remove();
      const savedAudio = readAudioPrefs();
      job.sound.setAttribute("aria-pressed", String(!savedAudio.muted && savedAudio.volume > 0));
      job.volume.value = String(savedAudio.volume);
      job.toggle.setAttribute("aria-label", MEEL_I18N.js('js.media_preview.play', 'Putar pratinjau'));
    }
    delete job.card.dataset.previewActive;
    job.card.removeAttribute("data-preview-paused");
  }
  function hideControls(job) {
    clearTimeout(job.controlsTimer);
    job.frame?.removeAttribute("data-preview-controls");
  }
  function showControls(job) {
    if (current !== job || !job.card.dataset.previewActive) return;
    clearTimeout(job.controlsTimer);
    job.frame.setAttribute("data-preview-controls", "");
    if (job.dragPointer == null) {
      job.controlsTimer = setTimeout(() => hideControls(job), controlsIdleMs);
    }
  }
  function begin(card) {
    stop();
    current = { card, request: new AbortController() };
    return current;
  }
  function formatTime(seconds) {
    const total = Math.floor(seconds);
    const hours = Math.floor(total / 3600);
    const minutes = Math.floor(total / 60) % 60;
    const rest = String(total % 60).padStart(2, "0");
    return hours ? `${hours}:${String(minutes).padStart(2, "0")}:${rest}` : `${minutes}:${rest}`;
  }
  async function play(job) {
    if (current !== job || job.started || !job.card.isConnected) return;
    if (miniPlayerActive()) {
      stop();
      return;
    }
    job.started = true;
    clearTimeout(job.timer);
    job.timer = setTimeout(stop, 15000);
    const audioPrefs = readAudioPrefs();
    const video = document.createElement("video");
    video.volume = audioPrefs.volume;
    video.muted = audioPrefs.muted || audioPrefs.volume === 0;
    video.defaultMuted = video.muted;
    video.playsInline = true;
    const nativeHls = video.canPlayType("application/vnd.apple.mpegurl") !== "";
    try {
      const Hls = nativeHls ? null : await loadHls();
      if (current !== job) return;
      if (!nativeHls && !Hls.isSupported()) {
        stop();
        return;
      }
      const response = await fetch(job.card.dataset.videoPreview, {
        signal: job.request.signal,
        redirect: "error",
      });
      if (!response.ok) throw new Error("Preview tidak tersedia");
      const { url } = await response.json();
      if (current !== job || !job.card.isConnected) return;
      const frame = job.card.querySelector("[data-video-preview-frame]");
      job.frame = frame;
      const progress = document.createElement("input");
      progress.type = "range";
      progress.className = "meel-video-preview-progress";
      progress.min = "0";
      progress.max = "1";
      progress.step = "any";
      progress.value = "0";
      progress.hidden = true;
      progress.setAttribute("aria-label", MEEL_I18N.js('js.media_preview.position', 'Posisi pratinjau video'));
      const time = document.createElement("span");
      time.className = "meel-video-preview-time";
      time.hidden = true;
      time.setAttribute("aria-hidden", "true");
      video.className = "meel-video-preview";
      video.setAttribute("aria-hidden", "true");
      job.video = video;
      job.progress = progress;
      job.time = time;
      job.sound = frame.querySelector(".meel-video-preview-sound");
      job.volume = frame.querySelector(".meel-video-preview-volume");
      job.toggle = frame.querySelector(".meel-video-preview-toggle");
      frame.insertBefore(video, frame.querySelector("a"));
      frame.append(progress, time);
      syncAudioControls(job);
      const close = () => { if (current === job) stop(); };
      function startPlayback() {
        if (current !== job) return;
        let attempt;
        try {
          attempt = video.play();
        } catch (error) {
          attempt = Promise.reject(error);
        }
        if (!attempt || typeof attempt.then !== "function") return;
        attempt.catch(() => {
          if (current !== job) return;
          if (video.muted) {
            stop();
            return;
          }
          video.muted = true;
          syncAudioControls(job);
          let retry;
          try {
            retry = video.play();
          } catch (error) {
            stop();
            return;
          }
          if (retry && typeof retry.then === "function") {
            retry.catch(() => { if (current === job) stop(); });
          }
        });
      }
      let scrubbing = false;
      function renderTime(position) {
        const elapsed = formatTime(position);
        const total = formatTime(video.duration);
        progress.style.setProperty("--preview-progress", `${position / video.duration * 100}%`);
        progress.setAttribute("aria-valuetext", MEEL_I18N.js('js.media_preview.elapsed_of', '{elapsed} dari {total}', { elapsed: elapsed, total: total }));
        time.textContent = `${elapsed} / ${total}`;
      }
      function updateTime() {
        if (current !== job || scrubbing) return;
        const known = Number.isFinite(video.duration) && video.duration > 0;
        progress.hidden = !known;
        time.hidden = !known;
        if (!known) return;
        progress.max = String(video.duration);
        progress.value = String(video.currentTime);
        renderTime(progress.valueAsNumber);
      }

      progress.addEventListener("input", () => {
        scrubbing = true;
        renderTime(progress.valueAsNumber);
      });
      progress.addEventListener("change", () => {
        if (current !== job) return;
        const target = progress.valueAsNumber;
        scrubbing = false;
        if (!Number.isFinite(target) || !Number.isFinite(video.duration)) return;
        video.currentTime = Math.max(0, Math.min(video.duration, target));
        updateTime();
      });
      progress.addEventListener("pointercancel", () => {
        scrubbing = false;
        updateTime();
      });
      video.addEventListener("error", close);
      video.addEventListener("ended", close);
      video.addEventListener("playing", () => {
        if (current !== job) return;
        job.card.dataset.previewActive = "true";
        clearTimeout(job.timer);
        if (job.manual) showControls(job);
        updateTime();
      }, { once: true });
      video.addEventListener("durationchange", updateTime);
      video.addEventListener("timeupdate", updateTime);
      const updatePlayState = () => {
        if (current !== job) return;
        job.card.toggleAttribute("data-preview-paused", video.paused);
        job.toggle.setAttribute("aria-label", video.paused ? MEEL_I18N.js('js.media_preview.play', 'Putar pratinjau') : MEEL_I18N.js('js.media_preview.pause', 'Jeda pratinjau'));
      };
      video.addEventListener("play", updatePlayState);
      video.addEventListener("pause", updatePlayState);
      video.addEventListener("volumechange", () => {
        if (current !== job) return;
        syncAudioControls(job);
      });
      job.visibility = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) close();
      });
      job.visibility.observe(job.card);
      if (nativeHls) {
        video.src = url;
        startPlayback();
      } else {
        const attachHls = (startPosition) => {
          const hls = new Hls({
            maxBufferLength: 45,
            maxMaxBufferLength: 90,
            backBufferLength: 30,
            startPosition,
          });
          job.hls = hls;
          hls.on(Hls.Events.ERROR, (_event, data) => {
            if (!data.fatal || current !== job) return;
            if (!job.hlsRetried) {
              job.hlsRetried = true;
              hls.destroy();
              job.hls = null;
              attachHls(0);
              return;
            }
            close();
          });
          hls.on(Hls.Events.MEDIA_ATTACHED, () => { if (current === job) hls.loadSource(url); });
          hls.on(Hls.Events.MANIFEST_PARSED, () => { if (current === job) startPlayback(); });
          hls.attachMedia(video);
        };
        attachHls(0);
      }
    } catch {
      if (current !== job) return;
      if (!job.retried) {
        job.retried = true;
        job.started = false;
        job.retryTimer = setTimeout(() => { if (current === job) play(job); }, 500);
        return;
      }
      stop();
    }
  }
  document.addEventListener("pointerover", (event) => {
    if (miniPlayerActive()) {
      stop();
      return;
    }
    const card = event.target.closest("[data-video-preview]");
    if (!card || !hover.matches || event.pointerType === "touch" || card.contains(event.relatedTarget)) return;
    const job = begin(card);
    job.timer = setTimeout(() => play(job), 400);
  });
  document.addEventListener("pointermove", (event) => {
    const job = current;
    if (event.pointerType !== "touch" && job?.frame?.contains(event.target)) showControls(job);
  });
  document.addEventListener("pointerout", (event) => {
    const job = current;
    if (!job || event.pointerType === "touch" || !job.card.contains(event.target)) return;
    if (job.dragPointer != null) return;
    if (!job.card.contains(event.relatedTarget)) {
      stop();
    } else if (job.frame?.contains(event.target) && !job.frame.contains(event.relatedTarget)) {
      hideControls(job);
    }
  });
  document.addEventListener("pointerdown", (event) => {
    const job = current;
    if (!job?.card.dataset.previewActive ||
        (event.target !== job.progress && event.target !== job.volume)) return;
    job.dragPointer = event.pointerId;
    showControls(job);
  });
  function finishDrag(event) {
    const job = current;
    if (!job || job.dragPointer == null || job.dragPointer !== event.pointerId) return;
    delete job.dragPointer;
    if (event.pointerType !== "touch" && !job.frame.matches(":hover")) {
      if (job.card.matches(":hover")) hideControls(job);
      else stop();
    } else {
      showControls(job);
    }
  }
  document.addEventListener("pointerup", finishDrag);
  document.addEventListener("pointercancel", finishDrag);
  document.addEventListener("input", (event) => {
    const job = current;
    if (!job?.video || event.target !== job.volume) return;
    const level = job.volume.valueAsNumber;
    if (!Number.isFinite(level)) return;
    job.video.volume = level;
    job.video.muted = level === 0;
    writeAudioPrefs(job.video);
    syncAudioControls(job);
  });
  document.addEventListener("click", (event) => {
    if (miniPlayerActive()) return;
    const job = current;
    const toggle = event.target.closest(".meel-video-preview-toggle");
    if (toggle && toggle === job?.toggle) {
      showControls(job);
      if (job.video.paused) job.video.play().catch(() => {});
      else job.video.pause();
      return;
    }
    const sound = event.target.closest(".meel-video-preview-sound");
    if (sound && sound === job?.sound) {
      showControls(job);
      const video = job.video;
      const audible = !video.muted && video.volume > 0;
      if (!audible && video.volume === 0) video.volume = 1;
      video.muted = audible;
      writeAudioPrefs(video);
      syncAudioControls(job);
      return;
    }
    const button = event.target.closest(".meel-video-preview-button");
    if (button) {
      const card = button.closest("[data-video-preview]");
      if (!card) return;
      if (job?.card === card && card.dataset.previewActive) {
        stop();
      } else {
        const preview = job?.card === card ? job : begin(card);
        preview.manual = true;
        play(preview);
      }
    } else if ((event.pointerType === "touch" || event.sourceCapabilities?.firesTouchEvents) &&
               job?.card.dataset.previewActive && job.frame.contains(event.target) &&
               !job.frame.hasAttribute("data-preview-controls")) {
      event.preventDefault();
      showControls(job);
    } else if (job && (!job.card.contains(event.target) || event.target.closest(".video-card a"))) {
      stop();
    }
  }, true);
  window.addEventListener("meel:videomini:change", (event) => {
    if (event.detail && event.detail.active) stop();
  });
  document.addEventListener("keydown", (event) => { if (event.key === "Escape") stop(); });
  document.addEventListener("visibilitychange", () => { if (document.hidden) stop(); });
  window.addEventListener("pagehide", stop);
  hover.addEventListener("change", stop);
  new MutationObserver(() => {
    if (current && !current.card.isConnected) stop();
  }).observe(document.documentElement, { childList: true, subtree: true });
})();