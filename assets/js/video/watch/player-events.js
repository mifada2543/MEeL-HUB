function setupMeelPlayerEvents() {
  window.player = player;
  restoreVideoLoop();
  function retryPlayWhenVisible(playPromise, onRejected) {
    if (!playPromise || typeof playPromise.catch !== "function") return;
    playPromise.catch(function (err) {
      if (document.hidden) {
        pendingPlayRetry = !0;
        console.log(
          "play() ditolak saat tab di-background, dicoba ulang saat tab aktif.",
        );
        return;
      }
      if (onRejected) onRejected(err);
    });
  }
  if (!window._meelPlayRetryBound) {
    window._meelPlayRetryBound = !0;
    document.addEventListener("visibilitychange", function () {
      if (document.hidden || !pendingPlayRetry) return;
      pendingPlayRetry = !1;
      if (player && player.paused) {
        var p = player.play();
        if (p && p.catch) p.catch(function () {});
      }
    });
  }
  function applyMeelVideoAspect(wrapper, videoW, videoH) {
    if (!wrapper || !videoW || !videoH) return;
    const ratio = videoW / videoH;
    wrapper.style.setProperty("--meel-video-ar", `${videoW} / ${videoH}`);
    wrapper.style.removeProperty("aspect-ratio");
    wrapper.setAttribute("data-video-aspect", ratio.toFixed(4));
    wrapper.style.removeProperty("max-height");
    wrapper.style.removeProperty("max-width");
    wrapper.style.removeProperty("width");
    wrapper.style.removeProperty("margin-left");
    wrapper.style.removeProperty("margin-right");
    const stage =
      wrapper.closest("#video-glow-container") || wrapper.parentElement;
    if (stage) {
      (stage.style.removeProperty("max-height"),
        stage.style.removeProperty("max-width"),
        stage.style.removeProperty("width"),
        stage.style.removeProperty("margin-left"),
        stage.style.removeProperty("margin-right"));
      if (ratio < 1) {
        stage.style.width = `min(100%, calc(80vh * ${ratio.toFixed(4)}))`;
        stage.style.marginLeft = "auto";
        stage.style.marginRight = "auto";
      } else if (ratio < 16 / 9) {
        stage.style.maxWidth = `calc(100% * 9 * ${videoW} / (16 * ${videoH}))`;
        stage.style.marginLeft = "auto";
        stage.style.marginRight = "auto";
      }
    }
  }
  window.applyMeelVideoAspect = applyMeelVideoAspect;
  function a() {
    const e = document.getElementById("main-video-wrapper"),
      t = videoElement;
    if (!(e && t && t.videoWidth && t.videoHeight)) return;
    const n = t.videoWidth,
      o = t.videoHeight,
      l = (e, t) => (0 === t ? e : l(t, e % t)),
      a = l(n, o);
    console.log(`[MEeL] Aspect ratio video: ${n / a}:${o / a} (${n}x${o})`);
    if (!isMiniPlayerActive) {
      applyMeelVideoAspect(e, n, o);
    } else {
      e.style.setProperty("--meel-video-ar", `${n} / ${o}`);
      e.style.removeProperty("aspect-ratio");
      e.setAttribute("data-video-aspect", (n / o).toFixed(4));
    }
  }

  const AUTONEXT_COUNTDOWN = 5;
  function showAutoNextOverlay(e) {
    return new Promise((t) => {
      try {
        const n = document.getElementById("autonext-overlay");
        n && n.remove();
        const o =
          e
            .querySelector(".rec-title-text, .line-clamp-2, h5")
            ?.textContent?.trim() ||
          e.querySelector('[class*="line-clamp"]')?.textContent?.trim() ||
          e.querySelector("a[title]")?.getAttribute("title")?.trim() ||
          "";
        const l =
          e.querySelector(".rec-thumb-img")?.src ||
          e.querySelector('img[src*="thumbnail"]')?.src ||
          e.querySelector("img")?.src ||
          "";
        const a =
          e
            .querySelector('[class*="text-red-500"], [class*="text-red-600"]')
            ?.textContent?.trim() || "";
        const plyr = document.querySelector(".plyr");
        const r = plyr || document.getElementById("main-video-wrapper");
        if (!r) return void t(!1);
        const i = document.createElement("div");
        i.id = "autonext-overlay";
        const thumbHtml = l
          ? '<img src="' +
            l.replace(/"/g, "&quot;") +
            '" alt="" loading="lazy" onerror="this.style.display=\'none\'">'
          : '<div style="width:100%;height:100%;background:rgba(255,255,255,0.04);display:flex;align-items:center;justify-content:center"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" opacity="0.3"><rect x="2" y="2" width="20" height="20" rx="2.18" ry="2.18"/><line x1="7" y1="2" x2="7" y2="22"/><line x1="17" y1="2" x2="17" y2="22"/><line x1="2" y1="12" x2="22" y2="12"/></svg></div>';
        i.innerHTML =
          '<div class="autonext-card"><div class="autonext-header"><span class="autonext-label"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>Up Next</span><span class="autonext-timer"><span class="countdown-num">' +
          AUTONEXT_COUNTDOWN +
          '</span>s</span></div><div class="autonext-body"><div class="autonext-thumb">' +
          thumbHtml +
          '</div><div class="autonext-info"><div class="autonext-title">' +
          o.replace(/"/g, "&quot;") +
          '</div><div class="autonext-uploader">' +
          a.replace(/"/g, "&quot;") +
          '</div></div></div><div class="autonext-actions"><button class="autonext-cancel">' + (window.MEEL_I18N ? window.MEEL_I18N.js('js.video_player.cancel', 'Batal') : 'Batal') + '</button></div></div>';
        r.appendChild(i);
        document.body.classList.add("meel-autonext-active");
        requestAnimationFrame(() => {
          i.classList.add("active");
        });
        let s = AUTONEXT_COUNTDOWN;
        const c = i.querySelector(".countdown-num"),
          d = i.querySelector(".autonext-cancel"),
          cleanup = () => {
            document.body.classList.remove("meel-autonext-active");
            i.classList.remove("active");
            setTimeout(() => {
              try {
                i.remove();
              } catch (e) {}
            }, 350);
          },
          p = setInterval(() => {
            try {
              if ((s--, c && (c.textContent = Math.max(0, s)), s <= 0)) {
                clearInterval(p);
                cleanup();
                t(!0);
              }
            } catch (e) {
              clearInterval(p);
              t(!1);
            }
          }, 1e3);
        d.addEventListener("click", () => {
          clearInterval(p);
          cleanup();
          t(!1);
        });
      } catch (err) {
        console.error("[MEeL] showAutoNextOverlay error:", err);
        document.body.classList.remove("meel-autonext-active");
        t(!1);
      }
    });
  }
  function ensureCustomControls() {
    if (!player?.elements?.controls) return;
    const e = player.elements.controls;
    if (e.querySelector('[data-plyr="meel-miniplayer"]')) return;
    const t = e.querySelector('[data-plyr="pip"]');
    if (!t) return;
    const n = document.createElement("button");
    ((n.className = "plyr__control"),
      n.setAttribute("data-plyr", "meel-miniplayer"),
      n.setAttribute("type", "button"),
      n.setAttribute("aria-label", "Mini Player"),
      (n.title = "Mini Player"),
      (n.innerHTML =
        '<i data-lucide="shrink" style="width:18px;height:18px;"></i>'),
      n.addEventListener("click", (e) => {
        (e.stopPropagation(), window.toggleMiniPlayer());
      }),
      t.parentNode.insertBefore(n, t.nextSibling));
    const o = document.createElement("button");
    ((o.className = "plyr__control"),
      o.setAttribute("data-plyr", "meel-next"),
      o.setAttribute("type", "button"),
      o.setAttribute("aria-label", "Video Berikutnya"),
      (o.title = "Video Berikutnya (N)"),
      (o.innerHTML =
        '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="5 4 15 12 5 20"/><line x1="19" y1="5" x2="19" y2="19"/></svg>'),
      o.addEventListener("click", (e) => {
        (e.stopPropagation(),
          !isTransitioningNext &&
            !isRecovering &&
            window.skipToNextVideo &&
            window.skipToNextVideo());
      }),
      n.parentNode.insertBefore(o, n.nextSibling));
    window.lucide && window.lucide.createIcons();
  }

  window.skipToNextVideo = async function (e, isManual = !0) {
    if (window.meelHealthAlertActive) return !1;
    const t = e || document.querySelector(".rekomendasi-item");
    if (!t) return !1;
    clearVideoLoop();
    stopSelfHeal();
    isManual &&
      ((autoNextEnabled = !1),
      localStorage.setItem(MEEL_KEYS.AUTONEXT_ENABLED, "false"),
      window.updateAutoNextMenuUI && window.updateAutoNextMenuUI());
    ((isTransitioningNext = !0), (isRecovering = !0));
    const n = ++nextVideoTransitionId;
    localStorage.removeItem(storageKeyVideo);
    window.MEEL_UPSCALER && window.MEEL_UPSCALER.resetForNewVideo();
    const o = player
      ? player.fullscreen.active || !!document.fullscreenElement
      : !1;
    if (o) {
      var _fsw = document.getElementById("main-video-wrapper");
      if (_fsw) {
        delete _fsw._meelSavedRatio;
        delete _fsw._meelSavedMaxHeight;
        delete _fsw._meelSavedWidth;
        delete _fsw._meelSavedMarginL;
        delete _fsw._meelSavedMarginR;
      }
    }
    sessionStorage.setItem(MEEL_KEYS.AUTONAV, "1");
    try {
      const l = await fetch(t.href),
        a = await l.text();
      if (n !== nextVideoTransitionId) return !1;
      const r = new DOMParser().parseFromString(a, "text/html");
      ((watchUrl = t.href),
        window.history.pushState({}, "", t.href),
        (document.title = r.title),
        window.meelUpdateHeadMeta && meelUpdateHeadMeta(r));
      const i = r.getElementById("main-video");
      if (!i) throw new Error("Video elemen tidak ditemukan");
      const s = i.getAttribute("data-src"),
        c = "true" === i.getAttribute("data-ishls"),
        d = i.getAttribute("data-poster"),
        p = i.getAttribute("data-vtt");

      const subTracks = Array.from(
        i.querySelectorAll('track[kind="captions"]'),
      ).map((t) => ({
        src: t.getAttribute("src") || "",
        lang: t.getAttribute("srclang") || "und",
        label: t.getAttribute("label") || "",
      }));
      let u = {};
      (r.querySelectorAll("script:not([src])").forEach((e) => {
        const t = e.textContent.match(
          /window\.playerConfig\s*=\s*(\{[\s\S]*?\});/,
        );
        if (t)
          try {
            u = JSON.parse(t[1]);
          } catch (e) {}
      }),
        (videoId =
          u.id ||
          new URL(t.href, window.location.href).searchParams.get("id") ||
          (new URL(t.href, window.location.href).href.match(/[?&]id=(\d+)/) ||
            [])[1] ||
          videoId),
        (storageKeyVideo = `video_pos_${videoId}`),
        (videoTitle = u.title || ""),
        (videoUploader = u.uploader || ""),
        (window.playerConfig = {
          videoSrc: s,
          isHls: c,
          vttSrc: p,
          id: videoId,
          title: videoTitle,
          uploader: videoUploader,
          thumbnail: u.thumbnail || "",
        }),
        (videoSrc = s),
        (isHls = c),
        (vttSrc = p),
        meelUpdateMediaSession({
          title: videoTitle,
          artist: videoUploader,
          artwork: u.thumbnail || "",
        }),
        updateMiniPlayerInfo(videoTitle, videoUploader),
        (function () {
          if (!isMiniPlayerActive || !window.meelVideoMiniState) return;
          const prev = window.meelVideoMiniState.read() || {};
          const nextId = Number(videoId);
          window.meelVideoMiniState.write({
            id: videoId,
            title: videoTitle || "",
            position:
              Number(prev.id) === nextId ? prev.position || 0 : 0,
          });
          window.meelVideoMiniState.syncCards(document);
        })(),
        (function () {
          var fsT = document.querySelector(".meel-fs-title-text");
          if (fsT) {
            fsT.textContent = videoTitle || "";
            fsT.title = videoTitle || "";
          }
        })(),
        updateSearchExcludeId(videoId),
        ["watch-details-wrapper", "recommendation-column"].forEach((e) => {
          const t = document.getElementById(e),
            n = r.getElementById(e);
          t && n && (t.innerHTML = n.innerHTML);
        }),
        (() => {
          const el = document.getElementById("rec-title-text");
          if (el) {
            el.textContent = "Video Lainnya";
            el.title = "Video Lainnya";
          }
        })(),
        window.lucide && window.lucide.createIcons(),
        window.htmx && htmx.process(document.body),
        isMiniPlayerActive ||
          requestAnimationFrame(() => {
            const e = document.getElementById("desc-text"),
              t = document.getElementById("btn-read-more");
            e &&
              t &&
              e.scrollHeight > e.clientHeight &&
              t.classList.remove("hidden");
          }),
        d
          ? player.media.setAttribute("poster", d)
          : player.media.removeAttribute("poster"),
        (player.poster = d),
        c
          ? (window.Hls && Hls.isSupported()
              ? (hls && (hls.destroy(), (hls = null)),
                (hls = new Hls(HLS_CONFIG)),
                registerHlsErrorListener(hls),
                hls.attachMedia(player.media))
              : hls &&
                hls.media !== player.media &&
                (hls.detachMedia(), hls.attachMedia(player.media)),
            hls.loadSource(s),
            (window._meelSkipManifestHandler &&
              hls.off(
                Hls.Events.MANIFEST_PARSED,
                window._meelSkipManifestHandler,
              ),
            (window._meelSkipManifestHandler = function () {
              var bitrates = hls.levels.map(function (e) {
                return e.bitrate;
              });
              var needsRebuild = !1;
              if (bitrates.length > 1) {
                plyrOptions.quality = {
                  default: bitrates[0],
                  options: bitrates,
                  forced: !0,
                  onChange: function (e) {
                    var t = hls.levels.findIndex(function (t) {
                      return t.bitrate === e;
                    });
                    hls.currentLevel = t;
                  },
                };
                plyrOptions.i18n = Object.assign({}, plyrOptions.i18n, {
                  qualityLabel: {},
                });
                hls.levels.forEach(function (e) {
                  var t = e.name
                    ? e.name
                    : e.height + "p (" + Math.round(e.bitrate / 1e3) + "kbps)";
                  plyrOptions.i18n.qualityLabel[e.bitrate] = t;
                });
                needsRebuild = !0;
              } else if (plyrOptions.quality) {
                delete plyrOptions.quality;
                needsRebuild = !0;
              }
              if (needsRebuild) {
                if (player) {
                  hls.detachMedia();
                  player.destroy();
                  player = null;
                }
                videoElement = document.getElementById("main-video");
                if (videoElement && hls) {
                  hls.attachMedia(videoElement);
                }
                window.refreshPlyrMediaMetadata && refreshPlyrMediaMetadata();
                player = new Plyr(videoElement, plyrOptions);
                setupMeelPlayerEvents();
                window.appendCustomSettings &&
                  setTimeout(window.appendCustomSettings, 0);
                window.MEEL_UPSCALER && window.MEEL_UPSCALER.attach(player);
                var playPromise = player.play();
                if (void 0 !== playPromise) {
                  playPromise.catch(function (e) {
                    console.error("[MEeL] autoplay dicegah:", e);
                  });
                }
              }
            }),
            hls.on(
              Hls.Events.MANIFEST_PARSED,
              window._meelSkipManifestHandler,
            )),
            videoElement.addEventListener(
              "loadedmetadata",
              function () {
                var e = document.getElementById("main-video-wrapper");
                e &&
                  videoElement &&
                  videoElement.videoWidth &&
                  videoElement.videoHeight &&
                  (applyMeelVideoAspect(
                    e,
                    videoElement.videoWidth,
                    videoElement.videoHeight,
                  ),
                  (player.fullscreen.active || document.fullscreenElement) &&
                    ((e._meelSavedRatio =
                      videoElement.videoWidth +
                      " / " +
                      videoElement.videoHeight),
                    e.style.setProperty("--meel-video-ar", e._meelSavedRatio),
                    (e._meelSavedMaxHeight = ""),
                    (e._meelSavedWidth = ""),
                    (e._meelSavedMarginL = ""),
                    (e._meelSavedMarginR = "")));
              },
              { once: !0 },
            ))
          : (hls && (hls.destroy(), (hls = null)),
            (player.media.src = s),
            player.media.load(),
            videoElement.addEventListener(
              "loadedmetadata",
              function () {
                var e = document.getElementById("main-video-wrapper");
                e &&
                  videoElement &&
                  videoElement.videoWidth &&
                  videoElement.videoHeight &&
                  (applyMeelVideoAspect(
                    e,
                    videoElement.videoWidth,
                    videoElement.videoHeight,
                  ),
                  (player.fullscreen.active || document.fullscreenElement) &&
                    ((e._meelSavedRatio =
                      videoElement.videoWidth +
                      " / " +
                      videoElement.videoHeight),
                    e.style.setProperty("--meel-video-ar", e._meelSavedRatio),
                    (e._meelSavedMaxHeight = ""),
                    (e._meelSavedWidth = ""),
                    (e._meelSavedMarginL = ""),
                    (e._meelSavedMarginR = "")));
              },
              { once: !0 },
            )));

      if (videoElement) {
        videoElement
          .querySelectorAll('track[kind="captions"]')
          .forEach((t) => t.remove());
        subTracks.forEach((st) => {
          const track = document.createElement("track");
          track.kind = "captions";
          track.src = st.src;
          track.srclang = st.lang;
          track.label = st.label;
          videoElement.appendChild(track);
        });
      }
      if (
        player &&
        player.captions &&
        typeof player.captions.update === "function"
      ) {
        try {
          player.captions.update();
        } catch (e) {
          console.error("[MEeL] captions update error:", e);
        }
      }
      const m = player.play();
      if (
        (void 0 !== m &&
          m.catch((e) => {
            console.error("Autoplay dicegah oleh browser:", e);
          }),
        p)
      )
        setTimeout(() => refreshVttSprites(p), 300);
      else {
        player.config.previewThumbnails.enabled = !1;
        const e = document.querySelector(".plyr__preview-thumb");
        e && (e.style.display = "none");
      }
      o &&
        !player.fullscreen.active &&
        (player.fullscreen.toggle(),
        p &&
          (setTimeout(() => refreshVttSprites(p), 500),
          setTimeout(() => refreshVttSprites(p), 1500)));
      return !0;
    } catch (e) {
      return (
        console.error("Gagal transisi seamless, fallback ke reload:", e),
        (window.location.href = t.href),
        !1
      );
    } finally {
      n === nextVideoTransitionId &&
        ((isTransitioningNext = !1), (isRecovering = !1), startStuckDetector());
      ensureCustomControls();
    }
  };
  (videoElement.readyState >= 1 && videoElement.videoWidth
    ? a()
    : videoElement.addEventListener("loadedmetadata", a, { once: !0 }),
    player.on("ready", (r) => {
      if (
        ("function" == typeof window.appendCustomSettings &&
          setTimeout(window.appendCustomSettings, 0),
        window.MEEL_UPSCALER && window.MEEL_UPSCALER.attach(player),
        videoElement && !isHls && (videoElement.preload = "metadata"),
        a(),
        vttSrc)
      )
        setTimeout(() => refreshVttSprites(vttSrc), 300);
      else {
        player.config.previewThumbnails.enabled = !1;
        const e = document.querySelector(".plyr__preview-thumb");
        e && (e.style.display = "none");
      }
      setTimeout(ensureCustomControls, 200);
      const i = localStorage.getItem(storageKeyVideo);
      if (isAutoRecovering && i) {
        const savedPos = parseFloat(i);
        isAutoRecovering = !1;

        function doRestore() {
          player.currentTime = savedPos;
          retryPlayWhenVisible(player.play());
          startStuckDetector();
          startPlaybackStartTimeout();
        }
        if (isHls && hls) {
          let restored = !1;
          const restoreTimeout = setTimeout(() => {
            restored || ((restored = !0), doRestore());
          }, 1e4);
          hls.on(Hls.Events.FRAG_BUFFERED, function onBuf() {
            if (restored) {
              hls.off(Hls.Events.FRAG_BUFFERED, onBuf);
              return;
            }
            try {
              const buf = videoElement.buffered;
              if (
                buf.length > 0 &&
                buf.end(0) - (videoElement.currentTime || 0) >= 5
              ) {
                clearTimeout(restoreTimeout);
                restored = !0;
                hls.off(Hls.Events.FRAG_BUFFERED, onBuf);
                doRestore();
              }
            } catch (_) {}
          });
          return;
        }
        doRestore();
        return;
      }
      function s() {
        7;
        try {
          var __startAt =
            (window.playerConfig && window.playerConfig.startAt) || 0;
          if (__startAt > 0) {
            player.currentTime = __startAt;
            var __p = player.play();
            if (__p && typeof __p.catch === "function") {
              __p.catch(function () {});
            }
            startStuckDetector();
            startPlaybackStartTimeout();
            return;
          }
        } catch (e) {}
        if (
          window.meelResumeModal({
            storageKey: storageKeyVideo,
            durationMargin: 10,
            countdownPrefix: window.MEEL_I18N ? window.MEEL_I18N.js('js.video_player.restart_from_start_in', 'Otomatis ulang dari awal dalam') : 'Otomatis ulang dari awal dalam',
            onShow: () => {
              player.pause();
            },
            onResume: (pos) => {
              player.currentTime = pos;
              player.play().catch(() => {});
            },
            onRestart: () => {
              localStorage.removeItem(storageKeyVideo);
              player.currentTime = 0;
              player.play().catch(() => {});
            },
          })
        )
          return;
        retryPlayWhenVisible(player.play(), function () {
          console.log("Menunggu interaksi user...");
        });
        startStuckDetector();
        startPlaybackStartTimeout();
      }
      if (isHls && hls) {
        let e = !1;
        const t = setTimeout(() => {
          e || ((e = !0), s());
        }, 8e3);
        hls.on(Hls.Events.FRAG_BUFFERED, function n() {
          if (e) hls.off(Hls.Events.FRAG_BUFFERED, n);
          else
            try {
              const o = videoElement.buffered;
              o.length > 0 &&
                o.end(0) - (videoElement.currentTime || 0) >= 15 &&
                (clearTimeout(t),
                (e = !0),
                hls.off(Hls.Events.FRAG_BUFFERED, n),
                s());
            } catch (e) {}
        });
      } else s();
    }),
    player.on("controlsshown", () => {}),
    player.on("play", () => {
      (stopPlaybackStartTimeout(),
        (playbackStartTimestamp = Date.now()),
        (lastTimeUpdateTimestamp = Date.now()),
        player && (lastPlayTime = player.currentTime),
        startStuckDetector());
    }),
    player.on("playing", () => {
       window.__meelClearAuthReloadMarker && window.__meelClearAuthReloadMarker();
      ((hasEverPlayed = !0),
        stopPlaybackStartTimeout(),
        (lastTimeUpdateTimestamp = Date.now()),
        player && (lastPlayTime = player.currentTime),
        startStuckDetector(),
        window.isRecovering && (window.isRecovering = !1, window.recoveryRetryCount = 0, window._videoReconnectOverlay?.hide()));
    }),
    player.on("pause", () => {
      (stopStuckDetector(),
        stopWaitingTimeout(),
        stopPlaybackStartTimeout(),
        player.currentTime > 0 &&
          (localStorage.setItem(storageKeyVideo, player.currentTime),
          (lastLocalStorageSave = Date.now())));
    }),
    player.on("seeking", () => {
      const e = Date.now();
      ((lastTimeUpdateTimestamp = e),
        (lastLocalStorageSave = e),
        player &&
          (localStorage.setItem(storageKeyVideo, player.currentTime),
          (lastPlayTime = player.currentTime)));
    }),
    player.on("seeked", () => {
      ((lastTimeUpdateTimestamp = Date.now()),
        player && (lastPlayTime = player.currentTime));
    }),
    player.on("timeupdate", () => {
      if (player.currentTime > 0) {
        const e = Date.now();
        ((lastPlayTime = player.currentTime),
          (lastTimeUpdateTimestamp = e),
          e - lastLocalStorageSave >= LOCAL_STORAGE_THROTTLE_MS &&
            (localStorage.setItem(storageKeyVideo, player.currentTime),
            (lastLocalStorageSave = e)),
          playbackStartTimestamp > 0 &&
            e - playbackStartTimestamp > 5e3 &&
            ((recoveryDelay = 5e3), (playbackStartTimestamp = 0)));
      }
      stopWaitingTimeout();
    }),
    player.on("waiting", () => {
      startWaitingTimeout();
    }),
    player.on("playing", () => {
      stopWaitingTimeout();
    }),
    player.on("canplay", () => {
      stopWaitingTimeout();
    }),
    player.on("ended", async () => {
      if (window.meelHealthAlertActive) return;
      if (player.loop) {
        stopStuckDetector();
        const e = player.loopStart || 0;
        try {
          isHls && hls && hls.startLoad(e);
        } catch (_) {
          console.warn("[MEeL] hls.startLoad gagal saat loop wrap:", _);
        }
        startStuckDetector();
        return;
      }
      if (isTransitioningNext) return;
      const durationOk =
        player.duration > 0 &&
        Math.abs(player.currentTime - player.duration) < 1.5;
      const progressOk =
        player.currentTime > 0 && !videoElement.error && videoElement.ended;
      if (!durationOk && !progressOk) {
        console.warn("[MEeL] ended fired tapi bukan natural end — skip.");
        return;
      }
      if (!autoNextEnabled) {
        stopPlaybackStartTimeout();
        return;
      }
      ((isTransitioningNext = !0), (isRecovering = !0));
      const e = ++nextVideoTransitionId;
      localStorage.removeItem(storageKeyVideo);
      const t = document.querySelector(".rekomendasi-item");
      if (!t) return ((isTransitioningNext = !1), void (isRecovering = !1));

      const g = await showAutoNextOverlay(t);
      if (!g) {
        autoNextEnabled = !1;
        localStorage.setItem(MEEL_KEYS.AUTONEXT_ENABLED, "false");
        ((isTransitioningNext = !1), (isRecovering = !1));
        stopPlaybackStartTimeout();
        return;
      }

      await window.skipToNextVideo(t, !1);
    }),
    player.on("enterfullscreen", () => {
      (screen.orientation?.lock &&
        screen.orientation.lock("landscape").catch(() => {}),
        vttSrc && setTimeout(() => refreshVttSprites(vttSrc), 300));
      document.body.classList.add("meel-fs-active");
      glowStopFn && glowStopFn(!0);
      const e_fsWrap = document.getElementById("main-video-wrapper"),
        e_fsGlow = document.getElementById("video-glow-container");
      if (e_fsWrap) {
        e_fsWrap._meelSavedRatio =
          e_fsWrap.style.getPropertyValue("--meel-video-ar") || "";
        e_fsWrap._meelSavedMaxHeight = e_fsWrap.style.maxHeight || "";
        e_fsWrap._meelSavedWidth = e_fsWrap.style.width || "";
        e_fsWrap._meelSavedMarginL = e_fsWrap.style.marginLeft || "";
        e_fsWrap._meelSavedMarginR = e_fsWrap.style.marginRight || "";
        e_fsWrap.style.setProperty("aspect-ratio", "unset", "important");
        e_fsWrap.style.setProperty("max-height", "none", "important");
        e_fsWrap.style.setProperty("height", "100vh", "important");
        e_fsWrap.style.setProperty("width", "100vw", "important");
        e_fsWrap.style.setProperty("border-radius", "0", "important");
      }
      if (e_fsGlow) {
        e_fsGlow._meelSavedHeight = e_fsGlow.style.height || "";
        e_fsGlow._meelSavedWidth = e_fsGlow.style.width || "";
        e_fsGlow.style.setProperty("height", "100vh", "important");
        e_fsGlow.style.setProperty("width", "100vw", "important");
      }
      const e = player.elements.container,
        t = e ? e.querySelector(".plyr__video-wrapper") : null;
      if (e && t && videoElement) {
        const n = t.querySelector("#video-glow-canvas-fs");
        (n && n.remove(),
          (videoElement.style.position = "relative"),
          (videoElement.style.zIndex = "2"));
        const o = document.createElement("canvas");
        ((o.id = "video-glow-canvas-fs"),
          (o.width = GLOW_W),
          (o.height = GLOW_H),
          (o.style.cssText = [
            "position:absolute",
            "top:50%",
            "left:50%",
            "transform:translate3d(-50%,-50%,0) scale(1.0)",
            "width:100%",
            "height:100%",
            "pointer-events:none",
            "z-index:1",
            "filter:blur(60px) brightness(1.8) saturate(1.15)",
            "opacity:0",
            "will-change:transform,opacity",
            "transition:opacity 0.6s ease",
          ].join(";")),
          t.insertBefore(o, t.firstChild));
        const l = o.getContext("2d"),
          a = document.createElement("canvas");
        ((a.width = GLOW_W), (a.height = GLOW_H));
        const r = a.getContext("2d", { willReadFrequently: !0 }),
          i = new Float32Array(GLOW_W * GLOW_H * 4),
          s = new Float32Array(GLOW_W * GLOW_H * 4);
        let c = null,
          d = 0,
          uImg = null;
        const p = () => {
            if (!(videoElement.readyState < 2 || document.hidden))
              try {
                r.drawImage(videoElement, 0, 0, GLOW_W, GLOW_H);
                const e = r.getImageData(0, 0, GLOW_W, GLOW_H).data;
                i.set(e);
              } catch (e) {}
          },
          u = (timestamp) => {
            if (!c) return;
            if (timestamp - d >= GLOW_SAMPLE_INTERVAL) {
              d = timestamp;
              p();
              for (let e = 0; e < s.length; e++)
                s[e] += GLOW_LERP_FACTOR * (i[e] - s[e]);
              const e = uImg || (uImg = l.createImageData(GLOW_W, GLOW_H));
              for (let t = 0; t < s.length; t++) e.data[t] = Math.round(s[t]);
              l.putImageData(e, 0, 0);
            }
            c = requestAnimationFrame(u);
          },
          m = () => {
            if (!glowEnabled || c) return;
            if (document.documentElement.getAttribute("data-theme") === "light")
              return;
            o.style.opacity = "0.6";
            p();
            d = 0;
            c = requestAnimationFrame(u);
          },
          y = () => {
            if (c) {
              cancelAnimationFrame(c);
              c = null;
            }
            o.style.opacity = "0";
            i.fill(0);
            s.fill(0);
            l.clearRect(0, 0, GLOW_W, GLOW_H);
          },
          v = () => {
            if (c) {
              cancelAnimationFrame(c);
              c = null;
            }
          };
        ((e._fsGlowStart = m),
          (e._fsGlowStop = y),
          (e._fsGlowPause = v),
          player.on("play", m),
          player.on("playing", m),
          player.on("pause", v),
          player.on("ended", y),
          videoElement.paused || videoElement.ended || m());
      }
      var fsTitle = document.querySelector(".meel-fs-title");
      if (!fsTitle) {
        fsTitle = document.createElement("div");
        fsTitle.className = "meel-fs-title";
        fsTitle.innerHTML = '<div class="meel-fs-title-text"></div>';
        var fsTitleText = fsTitle.querySelector(".meel-fs-title-text");
        var cfg = window.playerConfig || {};
        fsTitleText.textContent =
          cfg.title || document.title.split("|")[0].trim() || "";
        fsTitleText.title = fsTitleText.textContent;
        var plyrContainer =
          player && player.elements && player.elements.container;
        if (plyrContainer) plyrContainer.appendChild(fsTitle);
      }
      player.on("controlsshown", function () {
        fsTitle && fsTitle.classList.add("visible");
      });
      player.on("controlshidden", function () {
        fsTitle && fsTitle.classList.remove("visible");
      });
    }),
    player.on("exitfullscreen", () => {
      screen.orientation?.unlock && screen.orientation.unlock();
      document.body.classList.remove("meel-fs-active");
      const e_xsWrap = document.getElementById("main-video-wrapper"),
        e_xsGlow = document.getElementById("video-glow-container");
      if (e_xsWrap) {
        e_xsWrap.style.removeProperty("aspect-ratio");
        e_xsWrap.style.removeProperty("max-height");
        e_xsWrap.style.removeProperty("height");
        e_xsWrap.style.removeProperty("width");
        e_xsWrap.style.removeProperty("border-radius");
        if (e_xsWrap._meelSavedRatio)
          e_xsWrap.style.setProperty(
            "--meel-video-ar",
            e_xsWrap._meelSavedRatio,
          );
        if (e_xsWrap._meelSavedMaxHeight)
          e_xsWrap.style.maxHeight = e_xsWrap._meelSavedMaxHeight;
        if (e_xsWrap._meelSavedWidth)
          e_xsWrap.style.width = e_xsWrap._meelSavedWidth;
        if (e_xsWrap._meelSavedMarginL)
          e_xsWrap.style.marginLeft = e_xsWrap._meelSavedMarginL;
        if (e_xsWrap._meelSavedMarginR)
          e_xsWrap.style.marginRight = e_xsWrap._meelSavedMarginR;
        delete e_xsWrap._meelSavedRatio;
        delete e_xsWrap._meelSavedMaxHeight;
        delete e_xsWrap._meelSavedWidth;
        delete e_xsWrap._meelSavedMarginL;
        delete e_xsWrap._meelSavedMarginR;
      }
      if (e_xsGlow) {
        e_xsGlow.style.removeProperty("height");
        e_xsGlow.style.removeProperty("width");
        delete e_xsGlow._meelSavedHeight;
        delete e_xsGlow._meelSavedWidth;
      }
      e_xsWrap &&
        videoElement &&
        videoElement.videoWidth &&
        videoElement.videoHeight &&
        applyMeelVideoAspect(
          e_xsWrap,
          videoElement.videoWidth,
          videoElement.videoHeight,
        );
      const e = player.elements.container;
      if (e) {
        (e._fsGlowStop && e._fsGlowStop(),
          e._fsGlowStart && player.off("play", e._fsGlowStart),
          e._fsGlowStart && player.off("playing", e._fsGlowStart),
          e._fsGlowPause && player.off("pause", e._fsGlowPause),
          e._fsGlowStop && player.off("ended", e._fsGlowStop),
          delete e._fsGlowStart,
          delete e._fsGlowStop,
          delete e._fsGlowPause);
        const t = e.querySelector(".plyr__video-wrapper"),
          n = t ? t.querySelector("#video-glow-canvas-fs") : null;
        (n && n.remove(),
          videoElement &&
            ((videoElement.style.position = ""),
            (videoElement.style.zIndex = "")));
      }
      var fsTitleRemove = document.querySelector(".meel-fs-title");
      if (fsTitleRemove) fsTitleRemove.remove();
      glowEnabled &&
        videoElement &&
        !videoElement.paused &&
        !videoElement.ended &&
        !glowRAF &&
        glowStartFn &&
        glowStartFn();
    }));
  const r = document.getElementById("video-glow-canvas");
  if (r && videoElement) {
    const e = document.createElement("canvas");
    ((e.width = GLOW_W), (e.height = GLOW_H));
    const t = e.getContext("2d", { willReadFrequently: !0 });
    ((r.width = GLOW_W), (r.height = GLOW_H));
    const n = r.getContext("2d");
    glowNavbar = document.querySelector("nav");
    let glowLastNavbarUpdate = 0;
    let glowImgData = null;
    const o = () => {
        if (!(videoElement.readyState < 2 || document.hidden))
          try {
            t.drawImage(videoElement, 0, 0, GLOW_W, GLOW_H);
            const e = t.getImageData(0, 0, GLOW_W, GLOW_H).data;
            glowTargetData.set(e);
          } catch (e) {}
      },
      a = (timestamp) => {
        if (!glowRAF) return;
        if (document.documentElement.getAttribute("data-theme") === "light") {
          s();
          return;
        }
        if (r.offsetParent === null) {
          glowRAF = null;
          return;
        }
        if (timestamp - glowLastSampleTime >= GLOW_SAMPLE_INTERVAL) {
          glowLastSampleTime = timestamp;
          o();
          for (let e = 0; e < glowCurData.length; e++)
            glowCurData[e] +=
              (glowTargetData[e] - glowCurData[e]) * GLOW_LERP_FACTOR;
          const e = glowImgData || (glowImgData = n.createImageData(GLOW_W, GLOW_H));
          for (let t = 0; t < glowCurData.length; t++)
            e.data[t] = Math.round(glowCurData[t]);
          n.putImageData(e, 0, 0);
          if (glowNavbar) {
            let e = 0,
              t = 0,
              n = 0;
            for (let o = 0; o < GLOW_W; o++) {
              const l = 4 * o;
              ((e += glowCurData[l]),
                (t += glowCurData[l + 1]),
                (n += glowCurData[l + 2]));
            }
            const o = Math.round(e / GLOW_W),
              l = Math.round(t / GLOW_W),
              a = Math.round(n / GLOW_W);
            glowNavbar.style.setProperty("--navbar-glow-color", `${o},${l},${a}`);
          }
        }
        glowRAF = requestAnimationFrame(a);
      },
      i = () => {
        if (!glowEnabled || glowRAF) return;
        if (player && player.fullscreen && player.fullscreen.active) return;
        if (document.documentElement.getAttribute("data-theme") === "light")
          return;
        r.classList.add("glow-active");
        o();
        glowLastSampleTime = 0;
        glowRAF = requestAnimationFrame(a);
      },
      s = (e = !1) => {
        if (glowRAF) {
          cancelAnimationFrame(glowRAF);
          glowRAF = null;
        }
        r.classList.remove("glow-active");
        glowNavbar &&
          glowNavbar.style.setProperty("--navbar-glow-color", "0,0,0");
        e &&
          (glowTargetData.fill(0),
          glowCurData.fill(0),
          n.clearRect(0, 0, GLOW_W, GLOW_H));
      },
      c = () => {
        if (glowRAF) {
          cancelAnimationFrame(glowRAF);
          glowRAF = null;
        }
      };
    ((glowStartFn = i), (glowStopFn = s));
    const d = (e) =>
        `${e ? "On" : "Off"} <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" style="display:${e ? "inline-block" : "none"};vertical-align:middle;margin-left:4px"><polyline points="20 6 9 17 4 12"/></svg>`,
      p = () => {
        const e = document.getElementById("plyr-setting-glow");
        if (!e) return;
        e.setAttribute("aria-checked", glowEnabled ? "true" : "false");
        const t = e.querySelector(".plyr__menu__value");
        t && (t.innerHTML = d(glowEnabled));
      },
      u = () => {
        const e = document.getElementById("plyr-setting-loop");
        if (!e) return;
        const t = !!player && player.loop;
        e.setAttribute("aria-checked", t ? "true" : "false");
        const n = e.querySelector(".plyr__menu__value");
        n && (n.innerHTML = d(t));
      };
    ((window.updateLoopMenuUI = u), (window.updateGlowMenuUI = p));
    const S = (e) =>
      `${e ? "On" : "Off"} <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" style="display:${e ? "inline-block" : "none"};vertical-align:middle;margin-left:4px"><polyline points="20 6 9 17 4 12"/></svg>`;
    window.updateAutoNextMenuUI = () => {
      const e = document.getElementById("plyr-setting-autonext");
      if (!e) return;
      e.setAttribute("aria-checked", autoNextEnabled ? "true" : "false");
      const t = e.querySelector(".plyr__menu__value");
      t && (t.innerHTML = S(autoNextEnabled));
    };
    window.toggleAutoNext = () => {
      ((autoNextEnabled = !autoNextEnabled),
        localStorage.setItem(
          MEEL_KEYS.AUTONEXT_ENABLED,
          autoNextEnabled ? "true" : "false",
        ),
        window.updateAutoNextMenuUI(),
        autoNextEnabled && clearVideoLoop(),
        h(
          autoNextEnabled
            ? '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>'
            : '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="2" y1="2" x2="22" y2="22"/><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>',
          autoNextEnabled ? "Auto Next On" : "Auto Next Off",
        ));
    };
    const m = () => {
      if (!player?.elements?.container) return null;
      const e = player.elements?.settings?.panels?.home;
      if (e) return e.querySelector('[role="menu"]') || e;
      const t = player.elements.container;
      return (
        t.querySelector('.plyr__menu__container [id$="-home"] [role="menu"]') ||
        t.querySelector('.plyr__menu__container [id$="-home"]') ||
        t.querySelector('.plyr__menu__container [role="menu"]') ||
        t.querySelector('.plyr__menu [role="menu"]')
      );
    };
    let y = !1;
    const v = () => {
      const e = m();
      if (!e) return;
      (e.querySelector("#plyr-setting-glow")?.remove(),
        e.querySelector("#plyr-setting-loop")?.remove(),
        e.querySelector("#plyr-setting-autonext")?.remove(),
        e.querySelector("#plyr-setting-upsale")?.remove());
      const up =
        window.MEEL_UPSCALER && window.MEEL_UPSCALER.buildHomeRow
          ? window.MEEL_UPSCALER.buildHomeRow()
          : null;
      const t = document.createElement("button");
      ((t.type = "button"),
        (t.className = "plyr__control"),
        t.setAttribute("role", "menuitemcheckbox"),
        (t.id = "plyr-setting-glow"),
        (t.innerHTML =
          '<span>Ambient Glow</span><span class="plyr__menu__value"></span>'),
        t.addEventListener("click", (e) => {
          (e.stopPropagation(), window.toggleGlow());
        }));
      const n = document.createElement("button");
      ((n.type = "button"),
        (n.className = "plyr__control"),
        n.setAttribute("role", "menuitemcheckbox"),
        (n.id = "plyr-setting-loop"),
        (n.innerHTML =
          '<span>Loop Playback</span><span class="plyr__menu__value"></span>'),
        n.addEventListener("click", (e) => {
          (e.stopPropagation(), window.toggleLoop());
        }));
      const o = document.createElement("button");
      ((o.type = "button"),
        (o.className = "plyr__control"),
        o.setAttribute("role", "menuitemcheckbox"),
        (o.id = "plyr-setting-autonext"),
        (o.innerHTML =
          '<span>Auto Next</span><span class="plyr__menu__value"></span>'),
        o.addEventListener("click", (e) => {
          (e.stopPropagation(), window.toggleAutoNext());
        }),
        up && e.appendChild(up),
        e.appendChild(t),
        e.appendChild(n),
        e.appendChild(o),
        p(),
        u(),
        window.updateAutoNextMenuUI(),
        window.MEEL_UPSCALER && window.MEEL_UPSCALER.refreshHomeRow
          ? window.MEEL_UPSCALER.refreshHomeRow()
          : void 0);
    };
    window.appendCustomSettings = () => {
      if (y) return;
      if (!player?.elements?.container) return;
      y = !0;
      const e = player.elements.container.querySelector(
          '[data-plyr="settings"]',
        ),
        t = () => setTimeout(v, 0);
      e &&
        (e.addEventListener("click", t),
        e.addEventListener("touchend", t, { passive: !0 }));
    };
    let g = null;
    const h = (e, t) => {
      const n = player?.elements?.container;
      if (!n) return;
      const o = n.querySelector(".meel-toggle-toast");
      (o && o.remove(), g && (clearTimeout(g), (g = null)));
      const l = document.createElement("div");
      ((l.className = "meel-toggle-toast"),
        (l.innerHTML = `${e}<span>${t}</span>`),
        n.appendChild(l),
        (g = setTimeout(() => l.remove(), 1900)));
    };
    ((window.toggleGlow = () => {
      if (
        ((glowEnabled = !glowEnabled),
        localStorage.setItem(
          MEEL_KEYS.GLOW_ENABLED,
          glowEnabled ? "true" : "false",
        ),
        p(),
        h(
          glowEnabled
            ? '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>'
            : '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="2" y1="2" x2="22" y2="22"/><path d="M9.58 4.18A8 8 0 0 1 20 12c0 1.49-.41 2.88-1.12 4.08M6.51 6.51A8 8 0 0 0 4 12c0 4.42 3.58 8 8 8a8 8 0 0 0 5.49-2.18"/></svg>',
          glowEnabled ? "Ambient Glow On" : "Ambient Glow Off",
        ),
        glowEnabled)
      ) {
        videoElement &&
          !videoElement.paused &&
          !videoElement.ended &&
          glowStartFn &&
          glowStartFn();
        const e = player?.elements?.container;
        e &&
          e._fsGlowStart &&
          !videoElement.paused &&
          !videoElement.ended &&
          e._fsGlowStart();
      } else {
        glowStopFn && glowStopFn(!0);
        const e = player?.elements?.container;
        e && e._fsGlowStop && e._fsGlowStop();
      }
    }),
      (window.toggleLoop = () => {
        if (player) {
          ((player.loop = !player.loop),
            player.loop &&
              ((autoNextEnabled = false),
              localStorage.setItem(MEEL_KEYS.AUTONEXT_ENABLED, "false"),
              window.updateAutoNextMenuUI && window.updateAutoNextMenuUI()),
            persistVideoLoop(player.loop),
            u());
          const e = player.loop;
          h(
            e
              ? '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>'
              : '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="2" y1="2" x2="22" y2="22"/><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h11"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>',
            e ? "Loop On" : "Loop Off",
          );
        }
      }),
      player.on("play", i),
      player.on("playing", i),
      player.on("pause", c),
      player.on("ended", () => s(!0)),
      videoElement.paused || videoElement.ended || i());
  }
  if (!window._meelClickRekomGuard) {
    window._meelClickRekomGuard = !0;
    document.addEventListener("click", function (e) {
      const link = e.target.closest(".rekomendasi-item");
      if (!link || !link.href) return;
      if (link.href === window.location.href) return;
      clearVideoLoop();
      autoNextEnabled = false;
      localStorage.setItem(MEEL_KEYS.AUTONEXT_ENABLED, "false");
    });
  }
  setupMobileGestures();
}
/* reference build: MEeL-C8H11NO2 [21dc524c577111c4] */
