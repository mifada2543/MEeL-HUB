(function () {
  "use strict";
  function __upT(key, fallback, params) {
    if (window.MEEL_I18N && typeof window.MEEL_I18N.js === "function") return window.MEEL_I18N.js(key, fallback, params);
    if (!params) return fallback;
    return String(fallback).replace(/\{(\w+)\}/g, function (m, n) {
      return Object.prototype.hasOwnProperty.call(params, n) ? params[n] : m;
    });
  }

  var hasGPU = !!navigator.gpu;
  var hasRVFC = !!HTMLVideoElement.prototype.requestVideoFrameCallback;
  var supported = hasGPU;
  var supportChecked = false;
  var supportChecking = false;
  var supportPromise = null;
  var lastSupportCheck = 0;

  var K = window.MEEL_KEYS;
  function lsGet(key, def) {
    try {
      var v = localStorage.getItem(key);
      return v === null ? def : v;
    } catch (e) {
      return def;
    }
  }
  function lsSet(key, val) {
    try {
      localStorage.setItem(key, val);
    } catch (e) {}
  }
  function ssGet(key, def) {
    try {
      var v = sessionStorage.getItem(key);
      return v === null ? def : v;
    } catch (e) {
      return def;
    }
  }
  function ssSet(key, val) {
    try {
      sessionStorage.setItem(key, val);
    } catch (e) {}
  }
  var KEY_ENABLED = K.UPSCALE_ENABLED;
  var KEY_MODEL = K.UPSCALE_MODEL;
  var KEY_MODE = K.UPSCALE_MODE;
  var KEY_SCALE = K.UPSCALE_SCALE;

  try {
    localStorage.removeItem(KEY_ENABLED);
  } catch (e) {}

  var SCALES = [
    { id: "auto", label: __upT("js.upscale.scale_auto", "Auto (ikuti layar)"), short: "Auto" },
    { id: "1.5", label: __upT("js.upscale.scale_1_5", "1.5× resolusi video"), short: "1.5×" },
    { id: "2", label: __upT("js.upscale.scale_2", "2× resolusi video"), short: "2×" },
  ];
  var MODEL_GPU_LOAD = {
    anime4k: 3,
    meelscale: 2,
    meelsharp: 1,
  };
  var MODEL_WARN = {
    anime4k:
      __upT("js.upscale.warn_anime4k", "Anime4K adalah model paling berat — tiap frame menjalankan banyak pass komputasi GPU. Beban GPU paling tinggi dari semua model dan frame bisa tersendat. Ingin lanjutkan?"),
    meelscale:
      __upT("js.upscale.warn_meelscale", "MEeLScale memakai GPU untuk resampling resolusi — beban kerja sedang, lebih ringan dari Anime4K tapi lebih berat dari MEeLSharp. Ingin lanjutkan?"),
    meelsharp:
      __upT("js.upscale.warn_meelsharp", "MEeLSharp adalah model paling ringan di sini (Lanczos-3 + CAS), tapi GPU tetap bekerja penuh. Ingin lanjutkan?"),
  };
  var SCALE_WARN = {
    "1.5":
      __upT("js.upscale.warn_scale_1_5", "Skala 1,5× membuat tekstur hasil upscale lebih besar dari video asli (1920×1080 → 2880×1620). Beban GPU naik cukup besar. Ingin lanjutkan?"),
    "2":
      __upT("js.upscale.warn_scale_2", "Skala 2× membuat tekstur hasil upscale dua kali resolusi video (1920×1080 → 3840×2160). Beban GPU naik paling besar. Ingin lanjutkan?"),
  };

  function currentVideoId() {
    var id = window.playerConfig && window.playerConfig.id;
    if (id !== undefined && id !== null && id !== "") return String(id);
    var m = window.location.search.match(/[?&](v|id)=([^&]+)/);
    return m ? decodeURIComponent(m[2]) : "";
  }

  function readEnabled() {
    var raw = ssGet(KEY_ENABLED, "false");
    if (raw.indexOf("true") !== 0) return false;
    var vid = currentVideoId();
    var saved = raw.slice(5);
    if (!vid) return true;
    if (!saved) {
      persistEnabled(true);
      return true;
    }
    return saved === vid;
  }
  function persistEnabled(on) {
    ssSet(KEY_ENABLED, on ? "true|" + currentVideoId() : "false");
  }

  var state = {
    enabled: readEnabled(),
    modelId: lsGet(KEY_MODEL, "anime4k"),
    modeId: lsGet(KEY_MODE, "a"),
    scaleId: lsGet(KEY_SCALE, "auto"),
    loading: false,
  };

  if (state.modelId === "fsrcnn" || state.modelId === "meelvision") {
    state.modelId = "meelsharp";
    lsSet(KEY_MODEL, "meelsharp");
  }

  var models = {};
  function registerModel(model) {
    if (!model || !model.id || !model.modes || !model.modes.length) return;
    models[model.id] = model;
    if (attachedPlayer && plyrReady()) buildPanels();
  }
  function getModel(id) {
    return models[id] || null;
  }
  function validateState() {
    if (state.enabled && !readEnabled()) turnOff();
    else persistEnabled(state.enabled);
    if (!models[state.modelId]) state.modelId = "anime4k";
    var m =
      models[state.modelId] ||
      Object.keys(models).map(function (k) {
        return models[k];
      })[0];
    if (!m) return;
    var ok = m.modes.some(function (x) {
      return x.id === state.modeId;
    });
    if (!ok) state.modeId = m.modes[0].id;
    if (
      !SCALES.some(function (x) {
        return x.id === state.scaleId;
      })
    )
      state.scaleId = "auto";
  }

  function loadScript(url) {
    return new Promise(function (resolve, reject) {
      var s = document.createElement("script");
      s.src = url;
      s.async = true;
      s.onload = function () {
        resolve();
      };
      s.onerror = function () {
        s.remove();
        reject(new Error("Gagal memuat " + url));
      };
      document.head.appendChild(s);
    });
  }

  var MODELS_BASE = (function () {
    var src = (document.currentScript && document.currentScript.src) || "";
    var base = src.replace(/video\/watch\/[^\/]*$/, "");
    if (!base) base = "../assets/js/";
    return base.replace(/assets\/js\/$/, "assets/models/");
  })();
  var MODEL_QS = (function () {
    var src = (document.currentScript && document.currentScript.src) || "";
    var m = src.match(/[?&]v=([^&]+)/);
    return m ? "?v=" + encodeURIComponent(m[1]) : "";
  })();

  var ANIME4K_LIB_URL = MODELS_BASE + "anime4k/model.js?v=1.0.0";

  function modelFileLoader(id, relPath) {
    return function () {
      return loadScript(MODELS_BASE + relPath + MODEL_QS).then(function () {
        var m = models[id];
        if (!m || !m.buildChain) {
          throw new Error(
            "File model " + id + " tidak mendaftarkan buildChain",
          );
        }
        return loadModel(m);
      });
    };
  }
  registerModel({
    id: "anime4k",
    label: "Anime4K",
    short: "Anime4K",
    modes: [
      { id: "a", label: "Mode A — Restore → Upscale", short: "A" },
      { id: "b", label: "Mode B — Restore Soft → Upscale", short: "B" },
      { id: "c", label: "Mode C — Denoise Upscale", short: "C" },
      { id: "aa", label: "Mode AA — Restore → Upscale → Restore", short: "AA" },
      {
        id: "bb",
        label: "Mode BB — Restore Soft → Upscale → Restore Soft",
        short: "BB",
      },
      { id: "ca", label: "Mode CA — Upscale Denoise → Restore", short: "CA" },
    ],
    load: function () {
      return loadScript(ANIME4K_LIB_URL).then(function () {
        var lib = window["anime4k-webgpu"];
        if (!lib || !lib.ModeA) throw new Error("Bundle Anime4K tidak valid");
        return lib;
      });
    },
    buildChain: function (o) {
      var lib = window["anime4k-webgpu"];
      var map = {
        a: lib.ModeA,
        b: lib.ModeB,
        c: lib.ModeC,
        aa: lib.ModeAA,
        bb: lib.ModeBB,
        ca: lib.ModeCA,
      };
      var Ctor = map[o.modeId] || lib.ModeA;
      return [
        new Ctor({
          device: o.device,
          inputTexture: o.inputTexture,
          nativeDimensions: o.native,
          targetDimensions: o.target,
        }),
      ];
    },
  });
  registerModel({
    id: "meelscale",
    label: "MEeLScale",
    short: "MEeLScale",
    modes: [
      { id: "bilinear", label: "Bilinear", short: "Bilinear" },
      { id: "mitchell", label: "Mitchell (Bicubic)", short: "Mitchell" },
      { id: "catrom", label: "Catmull-Rom (Bicubic)", short: "Catmull-Rom" },
      { id: "lanczos2", label: "Lanczos 2", short: "Lanczos 2" },
      { id: "lanczos3", label: "Lanczos 3", short: "Lanczos 3" },
    ],
    load: modelFileLoader("meelscale", "meelscale/model.js"),
  });
  registerModel({
    id: "meelsharp",
    label: "MEeLSharp",
    short: "MEeLSharp",
    modes: [
      { id: "seimbang", label: __upT("js.upscale.mode_seimbang", "Seimbang"), short: __upT("js.upscale.mode_seimbang", "Seimbang") },
      { id: "lembut", label: __upT("js.upscale.mode_lembut", "Lembut"), short: __upT("js.upscale.mode_lembut", "Lembut") },
      { id: "tajam", label: __upT("js.upscale.mode_tajam", "Tajam"), short: __upT("js.upscale.mode_tajam", "Tajam") },
    ],
    load: modelFileLoader("meelsharp", "meelsharp/model.js"),
  });
  function loadModel(model) {
    if (!model.load) {
      model._loaded = true;
      return Promise.resolve();
    }
    if (model._loaded) return Promise.resolve();
    if (model._loading) return model._loading;
    state.loading = true;
    updateUI();
    model._loading = Promise.resolve()
      .then(function () {
        return model.load();
      })
      .then(
        function () {
          model._loaded = true;
          model._loading = null;
          state.loading = false;
          updateUI();
        },
        function (err) {
          model._loading = null;
          state.loading = false;
          updateUI();
          throw err;
        },
      );
    return model._loading;
  }
  var plyr = null;
  var attachedPlayer = null;
  function getVideo() {
    return document.getElementById("main-video");
  }
  function isMiniPlayerActive() {
    var s = document.getElementById("mini-player-shell");
    if (!s) return false;
    try {
      return window.getComputedStyle(s).display !== "none";
    } catch (e) {
      return s.style.display !== "none";
    }
  }
  function getContainer() {
    if (
      plyr &&
      plyr.elements &&
      plyr.elements.container &&
      plyr.elements.container.isConnected
    )
      return plyr.elements.container;
    var v = getVideo();
    return v ? v.parentElement : null;
  }
  function plyrReady() {
    return !!(
      plyr &&
      plyr.elements &&
      plyr.elements.settings &&
      plyr.elements.settings.panels &&
      plyr.elements.settings.panels.home &&
      plyr.elements.settings.panels.upscale &&
      plyr.elements.settings.buttons &&
      plyr.elements.settings.buttons.upscale
    );
  }
  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return {
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;",
      }[c];
    });
  }
  function once(el, evt) {
    return new Promise(function (resolve) {
      el.addEventListener(evt, resolve, { once: true });
    });
  }
  function errText(err) {
    if (!err) return __upT("js.upscale.unknown_error", "error tidak diketahui");
    var msg = err.message || "";
    if (!msg || /^\[object \w+\]$/.test(msg)) msg = err.name || "";
    if (!msg) msg = String(err);
    return msg;
  }
  function toast(text, ms) {
    var c = getContainer();
    if (!c) return;
    var old = c.querySelector(".meel-toggle-toast");
    if (old) old.remove();
    var d = document.createElement("div");
    d.className = "meel-toggle-toast";
    d.innerHTML = "<span>" + esc(text) + "</span>";
    c.appendChild(d);
    setTimeout(function () {
      d.remove();
    }, ms || 1900);
  }
  var CHECK_ON =
    'On <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" style="display:inline-block;vertical-align:middle;margin-left:4px"><polyline points="20 6 9 17 4 12"/></svg>';
  var CHECK_OFF =
    'Off <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" style="display:none;vertical-align:middle;margin-left:4px"><polyline points="20 6 9 17 4 12"/></svg>';
  var SPIN_LOAD = '<span class="meel-upscale-spin" aria-label="' + __upT("js.upscale.loading_aria", "Memuat") + '"></span>';
  var SPIN_CHECK =
    '<span class="meel-upscale-spin" aria-label="' + __upT("js.upscale.checking_aria", "Memeriksa") + '"></span>';

  var MAX_W = 3840;
  var MAX_H = 2160;
  var engine = {
    canvas: null,
    ctx: null,
    device: null,
    inputTex: null,
    chain: null,
    native: null,
    target: null,
    blit: null,
    built: false,
  };
  var loop = { pending: false, rvfc: 0, raf: 0, video: null, dirty: true };
  var rebuildTimer = null;
  var buildSeq = 0;
  var resolutionTimer = null;
  var ro = null;
  var lastBox = { w: 0, h: 0 };
  var frameErrors = 0;
  var stats = {
    renders: 0,
    copies: 0,
    completed: 0,
    gpuErrors: 0,
    lastError: null,
    skipped: 0,
    rebuilds: 0,
    rebuildReason: null,
  };
  var gpuWatchdog = null;

  var loopBp = {
    busy: false,
    pendingRender: false,
    timer: null,
    token: 0,
    timeouts: 0,
    at: 0,
  };
  var perf = { gpu: [], ticks: [], renders: [], lastTick: 0 };
  var PERF_CAP = 120;

  function perfPush(arr, v) {
    arr.push(v);
    if (arr.length > PERF_CAP) arr.shift();
  }
  function perfAvg(a) {
    if (!a.length) return 0;
    var s = 0;
    for (var i = 0; i < a.length; i++) s += a[i];
    return s / a.length;
  }
  function perfP95(a) {
    if (!a.length) return 0;
    var b = a.slice().sort(function (x, y) {
      return x - y;
    });
    return b[Math.min(b.length - 1, Math.ceil(b.length * 0.95) - 1)];
  }
  function computePerf() {
    var videoFps = perf.ticks.length > 1 ? 1000 / perfAvg(perf.ticks) : 0;
    var renderFps = 0;
    if (perf.renders.length > 1) {
      var d = [];
      for (var i = 1; i < perf.renders.length; i++)
        d.push(perf.renders[i] - perf.renders[i - 1]);
      renderFps = 1000 / perfAvg(d);
    }
    var msAvg = perfAvg(perf.gpu);
    var budgetMs = videoFps > 0 ? 1000 / videoFps : 0;
    return {
      msAvg: Math.round(msAvg * 10) / 10,
      msP95: Math.round(perfP95(perf.gpu) * 10) / 10,
      videoFps: Math.round(videoFps * 10) / 10,
      renderFps: Math.round(renderFps * 10) / 10,
      budgetMs: Math.round(budgetMs * 10) / 10,
      fitsBudget: budgetMs > 0 && msAvg > 0 ? msAvg <= budgetMs : null,
      samples: perf.gpu.length,
      skipped: stats.skipped,
      timeouts: loopBp.timeouts,
    };
  }

  var BLIT_WGSL = [
    "struct VSOut {",
    "  @builtin(position) pos : vec4<f32>,",
    "  @location(0) uv : vec2<f32>,",
    "};",
    "@vertex",
    "fn vs_main(@builtin(vertex_index) vi : u32) -> VSOut {",
    "  var pts = array<vec2<f32>, 6>(",
    "    vec2<f32>(-1.0, -1.0), vec2<f32>( 1.0, -1.0), vec2<f32>(-1.0,  1.0),",
    "    vec2<f32>(-1.0,  1.0), vec2<f32>( 1.0, -1.0), vec2<f32>( 1.0,  1.0)",
    "  );",
    "  var out : VSOut;",
    "  let p = pts[vi];",
    "  out.pos = vec4<f32>(p.x, p.y, 0.0, 1.0);",
    "  out.uv = vec2<f32>((p.x + 1.0) * 0.5, (1.0 - p.y) * 0.5);",
    "  return out;",
    "}",
    "@group(0) @binding(0) var samp : sampler;",
    "@group(0) @binding(1) var tex : texture_2d<f32>;",
    "@fragment",
    "fn fs_main(input : VSOut) -> @location(0) vec4<f32> {",
    "  return textureSample(tex, samp, input.uv);",
    "}",
  ].join("\n");

  function displayBox() {
    var c = getContainer() || getVideo();
    return {
      w: (c && c.clientWidth) || 640,
      h: (c && c.clientHeight) || 360,
    };
  }

  function computeTarget(native) {
    var w, h;
    if (state.scaleId === "auto") {
      var box = displayBox();
      var dpr = Math.min(window.devicePixelRatio || 1, 2);
      var bw = Math.max(box.w * dpr, 1);
      var bh = Math.max(box.h * dpr, 1);
      var s = Math.max(Math.min(bw / native.width, bh / native.height), 1);
      w = Math.round(native.width * s);
      h = Math.round(native.height * s);
    } else {
      var f = state.scaleId === "1.5" ? 1.5 : 2;
      w = Math.round(native.width * f);
      h = Math.round(native.height * f);
    }
    w = Math.max(w, 16);
    h = Math.max(h, 16);
    if (w > MAX_W || h > MAX_H) {
      var k = Math.min(MAX_W / w, MAX_H / h);
      w = Math.round(w * k);
      h = Math.round(h * k);
    }
    return { width: w, height: h };
  }

  function getDevice() {
    if (engine.device) return Promise.resolve(engine.device);
    return navigator.gpu.requestAdapter().then(function (adapter) {
      if (!adapter) throw new Error("WebGPU tidak tersedia di perangkat ini");
      return adapter.requestDevice().then(function (device) {
        device.lost.then(function (info) {
          if (engine.device !== device || info.reason === "destroyed") return;
          fail(new Error("GPU device hilang"));
        });
        return device;
      });
    });
  }

  function destroyChainTextures() {
    var stages = [];
    var push = function (node) {
      if (!node) return;
      if (typeof node.destroy === "function") {
        try {
          node.destroy();
        } catch (e) {}
        return;
      }
      stages.push(node);
      if (node.pipelines && node.pipelines.length) {
        for (var j = 0; j < node.pipelines.length; j++)
          stages.push(node.pipelines[j]);
      }
    };
    if (engine.chain)
      for (var i = 0; i < engine.chain.length; i++) push(engine.chain[i]);
    for (var k = 0; k < stages.length; k++) {
      try {
        var t = stages[k].getOutputTexture && stages[k].getOutputTexture();
        if (t) t.destroy();
      } catch (e) {}
    }
    if (engine.inputTex) {
      try {
        engine.inputTex.destroy();
      } catch (e) {}
    }
  }

  function releaseChain() {
    stopLoop();
    clearTimeout(gpuWatchdog);
    if (resolutionTimer) {
      clearTimeout(resolutionTimer);
      resolutionTimer = null;
    }
    if (loopBp.timer) {
      clearTimeout(loopBp.timer);
      loopBp.timer = null;
    }
    loopBp.busy = false;
    loopBp.pendingRender = false;
    loopBp.timeouts = 0;
    loopBp.token++;
    destroyChainTextures();
    engine.inputTex = null;
    engine.chain = null;
    engine.blit = null;
    engine.native = null;
    engine.target = null;
    engine.built = false;
  }

  function teardownDevice() {
    releaseChain();
    if (engine.device) {
      try {
        engine.device.destroy();
      } catch (e) {}
    }
    engine.device = null;
  }

  function ensureCanvas() {
    var v = getVideo();
    var cont = getContainer();
    if (!v || !cont) throw new Error("Kontainer video tidak ditemukan");
    bindVideo(v);
    var c = document.getElementById("meel-upscale-canvas");
    if (!c) {
      c = document.createElement("canvas");
      c.id = "meel-upscale-canvas";
      c.setAttribute("aria-hidden", "true");
    }
    var vp = v.parentNode;
    if (c.parentNode !== vp || c.previousSibling !== v)
      vp.insertBefore(c, v.nextSibling);
    var ctx = c.getContext("webgpu");
    if (!ctx) throw new Error("Konteks WebGPU tidak didukungi canvas ini");
    engine.canvas = c;
    engine.ctx = ctx;
    return c;
  }

  function bindVideo(v) {
    if (!v || v._meelUpscaleBound) return;
    v._meelUpscaleBound = true;
    v.addEventListener("seeked", function () {
      if (state.enabled && engine.built) renderFrame(true, v);
    });
    v.addEventListener("loadstart", function () {
      if (loop.rvfc && v.cancelVideoFrameCallback) {
        try {
          v.cancelVideoFrameCallback(loop.rvfc);
        } catch (e) {}
      }
      loop.rvfc = 0;
      loop.pending = false;
    });
    v.addEventListener("loadeddata", function () {
      if (state.enabled && engine.built) {
        loop.dirty = true;
        renderFrame(true, v);
        if (!loop.pending && !document.hidden) scheduleFrame();
      }
    });
    v.addEventListener("play", function () {
      if (state.enabled && engine.built && !loop.pending) scheduleFrame();
    });
  }

  function buildBlit(device, format) {
    var bgl = device.createBindGroupLayout({
      label: "meel-upscale-blit-bgl",
      entries: [
        { binding: 0, visibility: GPUShaderStage.FRAGMENT, sampler: {} },
        { binding: 1, visibility: GPUShaderStage.FRAGMENT, texture: {} },
      ],
    });
    var module = device.createShaderModule({
      label: "meel-upscale-blit",
      code: BLIT_WGSL,
    });
    var pipeline = device.createRenderPipeline({
      label: "meel-upscale-blit-pipeline",
      layout: device.createPipelineLayout({ bindGroupLayouts: [bgl] }),
      vertex: { module: module, entryPoint: "vs_main" },
      fragment: {
        module: module,
        entryPoint: "fs_main",
        targets: [{ format: format }],
      },
      primitive: { topology: "triangle-list" },
    });
    var bind = device.createBindGroup({
      label: "meel-upscale-blit-bind",
      layout: bgl,
      entries: [
        {
          binding: 0,
          resource: device.createSampler({
            magFilter: "linear",
            minFilter: "linear",
          }),
        },
        {
          binding: 1,
          resource: engine.chain[engine.chain.length - 1]
            .getOutputTexture()
            .createView(),
        },
      ],
    });
    return { pipeline: pipeline, bind: bind };
  }

  function rebuild(delay, opts) {
    clearTimeout(rebuildTimer);
    var seq = ++buildSeq;
    rebuildTimer = setTimeout(function () {
      doRebuild(seq, opts);
    }, delay || 0);
  }
  function scheduleResolutionRebuild(v) {
    if (resolutionTimer) return;
    var cont = getContainer();
    if (cont) cont.classList.remove("meel-upscale-active");
    resolutionTimer = setTimeout(function () {
      resolutionTimer = null;
      if (!state.enabled || !engine.built || !engine.native) return;
      var vv = getVideo();
      if (!vv) return;
      if (!vv.videoWidth) {
        scheduleResolutionRebuild(vv);
        return;
      }
      if (
        vv.videoWidth === engine.native.width &&
        vv.videoHeight === engine.native.height
      ) {
        loop.dirty = true;
        scheduleFrame();
        return;
      }
      rebuild(0, { reason: "resolution" });
    }, 600);
  }

  function doRebuild(seq, opts) {
    if (!state.enabled) return Promise.resolve();
    var v = getVideo();
    if (!v) return Promise.resolve();
    stats.rebuilds++;
    stats.rebuildReason = (opts && opts.reason) || "manual";
    var contStart = getContainer();
    if (contStart) contStart.classList.remove("meel-upscale-active");
    var waitMeta = v.videoWidth ? Promise.resolve() : once(v, "loadedmetadata");
    return waitMeta
      .then(function () {
        if (seq !== buildSeq || !state.enabled) return;
        var model = getModel(state.modelId);
        if (!model)
          throw new Error("Model upscale tidak dikenal: " + state.modelId);
        return loadModel(model).then(function () {
          if (seq !== buildSeq || !state.enabled) return;
          model = getModel(state.modelId) || model;
          ensureCanvas();
          var native = { width: v.videoWidth, height: v.videoHeight };
          if (!native.width || !native.height)
            throw new Error("Resolusi video belum siap");
          var target = computeTarget(native);
          releaseChain();
          return getDevice().then(function (device) {
            if (seq !== buildSeq || !state.enabled) {
              if (engine.device !== device) {
                try {
                  device.destroy();
                } catch (e) {}
              }
              return;
            }
            engine.device = device;
            engine.native = native;
            engine.target = target;
            stats.gpuErrors = 0;
            device.onuncapturederror = function (ev) {
              stats.gpuErrors++;
              var msg =
                ev && ev.error && ev.error.message
                  ? ev.error.message
                  : "GPU error tak dikenal";
              stats.lastError = msg;
              if (stats.gpuErrors <= 3)
                console.warn("[MEeL][upscaler] GPU async:", msg);
              if (stats.gpuErrors >= 6 && seq === buildSeq && state.enabled) {
                fail(new Error("GPU error: " + msg));
              }
            };
            engine.inputTex = device.createTexture({
              label: "meel-upscale-input",
              size: [native.width, native.height, 1],
              format: "rgba16float",
              usage:
                GPUTextureUsage.TEXTURE_BINDING |
                GPUTextureUsage.COPY_DST |
                GPUTextureUsage.RENDER_ATTACHMENT,
            });
            engine.chain = model.buildChain({
              device: device,
              modeId: state.modeId,
              inputTexture: engine.inputTex,
              native: native,
              target: target,
            });
            if (!engine.chain || !engine.chain.length)
              throw new Error("Pipeline model kosong");
            engine.canvas.width = target.width;
            engine.canvas.height = target.height;
            engine.ctx = engine.canvas.getContext("webgpu");
            engine.ctx.configure({
              device: device,
              format: navigator.gpu.getPreferredCanvasFormat(),
              alphaMode: "premultiplied",
            });
            engine.blit = buildBlit(
              device,
              navigator.gpu.getPreferredCanvasFormat(),
            );
            engine.built = true;
            loop.dirty = true;
            frameErrors = 0;
            var cont = getContainer();
            if (cont) lastBox = { w: cont.clientWidth, h: cont.clientHeight };
            renderFrame(true);
            armGpuWatchdog(seq);
            scheduleFrame();
            updateUI();
            if (opts && opts.announce) toast("AI Upscale On");
          });
        });
      })
      .catch(function (err) {
        if (seq === buildSeq) fail(err);
      });
  }

  function armGpuWatchdog(seq) {
    clearTimeout(gpuWatchdog);
    var dev = engine.device;
    if (
      !dev ||
      !dev.queue ||
      typeof dev.queue.onSubmittedWorkDone !== "function"
    )
      return;
    var done = false;
    var p = dev.queue.onSubmittedWorkDone();
    if (p && p.then) {
      p.then(
        function () {
          if (done) return;
          done = true;
          clearTimeout(gpuWatchdog);
          stats.completed++;
        },
        function (err) {
          if (done) return;
          done = true;
          clearTimeout(gpuWatchdog);
          stats.lastError = errText(err);
        },
      );
    }
    gpuWatchdog = setTimeout(function () {
      if (done) return;
      done = true;
      if (seq !== buildSeq || !state.enabled) return;
      fail(new Error("GPU tidak merespons render (queue macet)"));
    }, 6000);
  }

  function setGpuSettled(tok, note) {
    if (tok !== loopBp.token || !loopBp.busy) return;
    loopBp.busy = false;
    loopBp.pendingRender = loopBp.pendingRender && !note;
    if (loopBp.timer) {
      clearTimeout(loopBp.timer);
      loopBp.timer = null;
    }
    if (note) {
      loopBp.timeouts++;
      stats.lastError = note;
      console.warn("[MEeL][upscaler] " + note);
      if (loopBp.timeouts >= 3 && state.enabled && engine.built) {
        fail(new Error(note));
        return;
      }
    } else {
      loopBp.timeouts = 0;
    }
    if (
      loopBp.pendingRender &&
      state.enabled &&
      engine.built &&
      !document.hidden
    ) {
      loopBp.pendingRender = false;
      renderFrame(false);
    }
    if (!loop.pending && state.enabled && engine.built) scheduleFrame();
  }

  function markGpuBusy() {
    loopBp.at = performance.now();
    perfPush(perf.renders, loopBp.at);
    var q = engine.device.queue;
    if (typeof q.onSubmittedWorkDone !== "function") return;
    var p = q.onSubmittedWorkDone();
    if (!p || !p.then) return;
    loopBp.busy = true;
    loopBp.pendingRender = false;
    loopBp.token++;
    var tok = loopBp.token;
    p.then(
      function () {
        if (tok !== loopBp.token) return;
        perfPush(perf.gpu, performance.now() - loopBp.at);
        setGpuSettled(tok, null);
      },
      function (err) {
        if (tok !== loopBp.token) return;
        perfPush(perf.gpu, performance.now() - loopBp.at);
        setGpuSettled(tok, "GPU queue error: " + errText(err));
      },
    );
    if (loopBp.timer) clearTimeout(loopBp.timer);
    loopBp.timer = setTimeout(function () {
      loopBp.timer = null;
      setGpuSettled(tok, "GPU tidak merespons render (timeout 3 dtk)");
    }, 3000);
  }

  function renderFrame(force, videoOverride) {
    if (!engine.built || !engine.device) return;
    var v = videoOverride || getVideo();
    if (!v || v.readyState < 2 || !v.videoWidth) return;
    if (
      v.videoWidth !== engine.native.width ||
      v.videoHeight !== engine.native.height
    ) {
      stats.skipped++;
      return;
    }
    if (loopBp.busy) {
      loopBp.pendingRender = true;
      stats.skipped++;
      return;
    }
    var needCopy = force || hasRVFC || !v.paused || loop.dirty;
    try {
      if (needCopy) {
        engine.device.queue.copyExternalImageToTexture(
          { source: v },
          { texture: engine.inputTex },
          [engine.native.width, engine.native.height],
        );
        stats.copies++;
      }
      var enc = engine.device.createCommandEncoder();
      for (var i = 0; i < engine.chain.length; i++) engine.chain[i].pass(enc);
      var rp = enc.beginRenderPass({
        colorAttachments: [
          {
            view: engine.ctx.getCurrentTexture().createView(),
            clearValue: { r: 0, g: 0, b: 0, a: 1 },
            loadOp: "clear",
            storeOp: "store",
          },
        ],
      });
      rp.setPipeline(engine.blit.pipeline);
      rp.setBindGroup(0, engine.blit.bind);
      rp.draw(6);
      rp.end();
      engine.device.queue.submit([enc.finish()]);
      frameErrors = 0;
      stats.renders++;
      markGpuBusy();
      if (state.enabled && !document.hidden) {
        var actCont = getContainer();
        if (actCont && !actCont.classList.contains("meel-upscale-active"))
          actCont.classList.add("meel-upscale-active");
      }
    } catch (err) {
      frameErrors++;
      stats.lastError = errText(err);
      if (frameErrors <= 3) console.warn("[MEeL][upscaler] frame error:", err);
      if (frameErrors >= 60) fail(new Error("frame error: " + stats.lastError));
    }
  }

  function scheduleFrame() {
    if (!state.enabled || !engine.built || loop.pending || document.hidden || isMiniPlayerActive())
      return;
    var v = getVideo();
    if (!v) return;
    loop.pending = true;
    loop.video = v;
    if (hasRVFC) {
      loop.rvfc = v.requestVideoFrameCallback(function () {
        loop.pending = false;
        loop.rvfc = 0;
        onFrameTick();
      });
    } else {
      loop.raf = requestAnimationFrame(function () {
        loop.pending = false;
        loop.raf = 0;
        onFrameTick();
      });
    }
  }

  function onFrameTick() {
    if (!state.enabled) return;
    var tnow = performance.now();
    if (perf.lastTick > 0) {
      var dt = tnow - perf.lastTick;
      if (dt > 0 && dt <= 250) perfPush(perf.ticks, dt);
    }
    perf.lastTick = tnow;
    var v = loop.video;
    if (!v || !v.isConnected) {
      stopLoop();
      return;
    }
    if (
      engine.built &&
      v.videoWidth &&
      (v.videoWidth !== engine.native.width ||
        v.videoHeight !== engine.native.height)
    ) {
      scheduleResolutionRebuild(v);
      return;
    }
    renderFrame(false, v);
    if (hasRVFC || !v.paused) {
      scheduleFrame();
    } else {
      loop.pending = false;
      loop.video = null;
    }
  }

  function stopLoop() {
    if (loop.rvfc && loop.video && loop.video.cancelVideoFrameCallback) {
      try {
        loop.video.cancelVideoFrameCallback(loop.rvfc);
      } catch (e) {}
    }
    if (loop.raf) cancelAnimationFrame(loop.raf);
    loop.rvfc = 0;
    loop.raf = 0;
    loop.pending = false;
    loop.video = null;
    loopBp.pendingRender = false;
    perf.lastTick = 0;
  }

  function fail(err) {
    console.warn("[MEeL][upscaler]", err);
    stats.lastError = errText(err);
    turnOff();
    toast("Upscale gagal: " + stats.lastError, 5000);
  }

function turnOff() {
    state.enabled = false;
    persistEnabled(false);
    teardownDevice();
    var cont = getContainer();
    if (cont) cont.classList.remove("meel-upscale-active");
    updateUI();
  }

  function resetForNewVideo() {
    persistEnabled(false);
    if (state.enabled) turnOff();
  }

  var confirming = false;
  var confirmGuardBound = false;
  function needsEnableConfirm(next) {
    return next === true;
  }
  function needsModelConfirm(prev, next) {
    return !!next && prev !== next;
  }
  function needsScaleConfirm(prev, next) {
    return !!next && next !== "auto" && prev !== next;
  }
  function canUseTopLayer() {
    return (
      typeof HTMLElement !== "undefined" && "popover" in HTMLElement.prototype
    );
  }
  function swalConfirm(opts) {
    if (typeof Swal === "undefined" || !Swal || typeof Swal.fire !== "function") {
      if (typeof window.confirm !== "function") return Promise.resolve(false);
      return Promise.resolve(window.confirm(opts.text || opts.title || __upT("js.upscale.confirm_continue", "Lanjutkan?")));
    }
    var cfg = {
      title: opts.title,
      text: opts.text,
      icon: "warning",
      iconColor: "#ef4444",
      background: "#141820",
      color: "#ffffff",
      showCancelButton: true,
      confirmButtonText: opts.confirmText || __upT("js.upscale.confirm_yes_continue", "YA, LANJUTKAN"),
      cancelButtonText: __upT("js.upscale.confirm_cancel", "BATAL"),
      reverseButtons: true,
      buttonsStyling: false,
      allowOutsideClick: false,
      customClass: {
        popup:
          "border border-red-600/25 border-t-2 border-t-red-600 rounded-2xl shadow-2xl",
        title: "text-sm font-black uppercase tracking-wider pt-4 text-red-500",
        htmlContainer:
          "text-[11px] text-gray-300 normal-case tracking-normal leading-relaxed",
        actions: "flex gap-2 w-full mt-4 px-3",
        confirmButton:
          "flex-1 bg-red-600 hover:bg-red-500 text-white text-xs font-black uppercase tracking-wider py-2.5 rounded-xl transition-all border-none cursor-pointer",
        cancelButton:
          "flex-1 bg-white/5 hover:bg-white/10 text-gray-400 text-xs font-black uppercase tracking-wider py-2.5 rounded-xl border border-white/10 cursor-pointer transition-all",
      },
    };
    if (canUseTopLayer()) cfg.topLayer = true;
    return Swal.fire(cfg).then(function (res) {
      return !!(res && res.isConfirmed);
    });
  }
  function fullscreenElement() {
    return (
      document.fullscreenElement ||
      document.webkitFullscreenElement ||
      document.mozFullScreenElement ||
      document.msFullscreenElement ||
      null
    );
  }
  function fullscreenTarget() {
    if (!plyr || !plyr.elements) return null;
    return plyr.elements.fullscreen || plyr.elements.container || null;
  }
  function isPlayerFullscreen() {
    if (!plyr) return false;
    try {
      if (plyr.fullscreen && plyr.fullscreen.active) return true;
    } catch (e) {}
    var el = fullscreenElement();
    var target = fullscreenTarget();
    if (!el || !target) return false;
    return el === target || !!(target.contains && target.contains(el));
  }
  function waitFullscreenChange() {
    return new Promise(function (resolve) {
      var done = false;
      var finish = function () {
        if (done) return;
        done = true;
        document.removeEventListener("fullscreenchange", finish);
        document.removeEventListener("webkitfullscreenchange", finish);
        resolve();
      };
      document.addEventListener("fullscreenchange", finish);
      document.addEventListener("webkitfullscreenchange", finish);
      setTimeout(finish, 400);
    });
  }
  function leaveFullscreen() {
    var el = fullscreenElement();
    if (el) {
      var fn =
        document.exitFullscreen ||
        document.webkitExitFullscreen ||
        document.mozCancelFullScreen ||
        document.msExitFullscreen;
      if (fn) {
        try {
          var p = fn.call(document);
          if (p && typeof p.catch === "function") p.catch(function () {});
        } catch (e) {}
      }
      return waitFullscreenChange();
    }
    if (plyr && plyr.fullscreen && typeof plyr.fullscreen.exit === "function") {
      try {
        plyr.fullscreen.exit();
      } catch (e) {}
    }
    return new Promise(function (resolve) {
      setTimeout(resolve, 80);
    });
  }
  function enterFullscreen() {
    var target = fullscreenTarget();
    if (!target) return Promise.resolve(false);
    if (fullscreenElement()) return Promise.resolve(true);
    var attempt = function (withOptions) {
      try {
        var p = withOptions
          ? target.requestFullscreen({ navigationUI: "hide" })
          : target.requestFullscreen();
        if (p && typeof p.then === "function") {
          return p.then(
            function () {
              return true;
            },
            function () {
              return false;
            },
          );
        }
        return Promise.resolve(true);
      } catch (e) {
        return Promise.resolve(false);
      }
    };
    var verify = function () {
      return new Promise(function (resolve) {
        setTimeout(function () {
          resolve(!!fullscreenElement());
        }, 250);
      });
    };
    var plyrEnter = function () {
      if (
        plyr &&
        plyr.fullscreen &&
        typeof plyr.fullscreen.enter === "function"
      ) {
        try {
          plyr.fullscreen.enter();
          return true;
        } catch (e) {}
      }
      return false;
    };
    return attempt(true)
      .then(function (ok) {
        return ok ? true : attempt(false);
      })
      .then(function () {
        return verify();
      })
      .then(function (verified) {
        if (verified) return true;
        if (!plyrEnter()) return attempt(true);
        return verify().then(function (afterPlyr) {
          return afterPlyr ? true : attempt(true);
        });
      })
      .then(function (ok) {
        return !!ok;
      });
  }
  function bindConfirmGuard() {
    if (confirmGuardBound) return;
    confirmGuardBound = true;
    window.addEventListener(
      "keydown",
      function (e) {
        if (!confirming) return;
        var t = e.target;
        if (t && t.closest && t.closest(".swal2-container")) return;
        if (e.ctrlKey || e.metaKey || e.altKey) return;
        if (e.key === "Tab" || e.key === "Enter" || e.key === "Escape") return;
        e.preventDefault();
        e.stopImmediatePropagation();
      },
      true,
    );
  }
  function confirmUpscale(opts) {
    if (confirming) return Promise.resolve(false);
    confirming = true;
    bindConfirmGuard();
    var wasFullscreen = isPlayerFullscreen();
    var videoId = currentVideoId();
    var prepare = wasFullscreen ? leaveFullscreen() : Promise.resolve();
    return prepare
      .then(function () {
        return swalConfirm(opts);
      })
      .then(function (result) {
        if (!wasFullscreen || isPlayerFullscreen()) return result;
        if (currentVideoId() !== videoId) return result;
        return enterFullscreen().then(function (restored) {
          if (!restored) toast(__upT("js.upscale.restore_fullscreen_failed", "Layar penuh gagal dipulihkan otomatis"), 4000);
          return result;
        });
      })
      .then(
        function (result) {
          confirming = false;
          return result;
        },
        function () {
          confirming = false;
          return false;
        },
      );
  }
  function requestEnable() {
    if (state.enabled) return Promise.resolve(false);
    if (!supported) {
      if (supportChecking || supportPromise) {
        toast(__upT("js.upscale.checking_webgpu", "Memeriksa WebGPU…"));
        checkSupport(true).then(function (ok) {
          if (ok && !state.enabled) requestEnable();
        });
        return Promise.resolve(false);
      }
      checkSupport(true).then(function (ok) {
        if (!ok) {
          toast(
            supportLabel() === __upT("js.upscale.needs_https", "Butuh HTTPS")
              ? __upT("js.upscale.webgpu_needs_https", "WebGPU butuh halaman HTTPS")
              : __upT("js.upscale.webgpu_unsupported_browser", "WebGPU tidak didukung di browser ini"),
            4000,
          );
          return;
        }
        if (!state.enabled) requestEnable();
      });
      return Promise.resolve(false);
    }
    return confirmUpscale({
      title: __upT("js.upscale.enable_title", "Aktifkan AI Upscale"),
      text: __upT("js.upscale.enable_text", "Mengaktifkan upscaler akan membuat GPU bekerja lebih keras, ingin lanjutkan?"),
      confirmText: __upT("js.upscale.enable_confirm", "YA, AKTIFKAN"),
    }).then(function (ok) {
      if (!ok) {
        updateUI();
        return false;
      }
      setEnabled(true, { announce: true });
      return true;
    });
  }
  function requestSelectModel(id) {
    if (state.loading || !needsModelConfirm(state.modelId, id)) {
      if (!state.loading) showPanel("upscale");
      return Promise.resolve(false);
    }
    var m = getModel(id);
    if (!m) return Promise.resolve(false);
    return confirmUpscale({
      title: __upT("js.upscale.change_model_title", "Ganti Model AI Upscale"),
      text:
        MODEL_WARN[id] ||
        __upT("js.upscale.change_model_text", "Mengganti model AI Upscale mengubah beban kerja GPU. Ingin lanjutkan?"),
      confirmText: __upT("js.upscale.change_model_confirm", "YA, GANTI MODEL"),
    }).then(function (ok) {
      if (!ok) {
        updateUI();
        return false;
      }
      selectModel(id);
      return true;
    });
  }
  function requestSelectScale(id) {
    if (!id || state.scaleId === id) {
      showPanel("upscale");
      return Promise.resolve(false);
    }
    if (!needsScaleConfirm(state.scaleId, id)) {
      selectScale(id);
      return Promise.resolve(true);
    }
    return confirmUpscale({
      title: __upT("js.upscale.change_scale_title", "Ubah Skala AI Upscale"),
      text:
        SCALE_WARN[id] ||
        __upT("js.upscale.change_scale_text", "Mengganti skala AI Upscale menambah beban kerja GPU. Ingin lanjutkan?"),
      confirmText: __upT("js.upscale.change_scale_confirm", "YA, UBAH SKALA"),
    }).then(function (ok) {
      if (!ok) {
        updateUI();
        return false;
      }
      selectScale(id);
      return true;
    });
  }
  function setEnabled(on, opts) {
    if (on === state.enabled) return;
    if (on) {
      if (!supported) {
        if (supportChecking || supportPromise) {
          toast(__upT("js.upscale.checking_webgpu", "Memeriksa WebGPU…"));
          checkSupport(true).then(function (ok) {
            if (ok && !state.enabled) setEnabled(true, opts);
          });
          return;
        }
        checkSupport(true).then(function (ok) {
          if (ok) {
            if (!state.enabled) setEnabled(true, opts);
          } else {
            toast(
              supportLabel() === __upT("js.upscale.needs_https", "Butuh HTTPS")
                ? __upT("js.upscale.webgpu_needs_https", "WebGPU butuh halaman HTTPS")
                : __upT("js.upscale.webgpu_unsupported_browser", "WebGPU tidak didukung di browser ini"),
              4000,
            );
          }
        });
        return;
      }
      state.enabled = true;
      persistEnabled(true);
      updateUI();
      rebuild(0, { reason: "enable", announce: !!(opts && opts.announce) });
    } else {
      turnOff();
      if (!(opts && opts.silent)) toast("AI Upscale Off");
    }
  }

  function showPanel(name) {
    if (!plyrReady()) return;
    var inner = plyr.elements.settings.panels.home.parentNode;
    var target = inner.querySelector("#plyr-settings-" + plyr.id + "-" + name);
    if (!target) return;
    inner.style.width = "";
    inner.style.height = "";
    Array.prototype.forEach.call(inner.children, function (c) {
      c.hidden = c !== target;
    });
  }

  function radioItem(value, label, checked, onPick, disabled) {
    var b = document.createElement("button");
    b.type = "button";
    b.className = "plyr__control meel-upscale-item";
    b.setAttribute("role", "menuitemradio");
    b.setAttribute("aria-checked", checked ? "true" : "false");
    b.value = value;
    if (disabled) b.setAttribute("aria-disabled", "true");
    var s = document.createElement("span");
    s.textContent = label;
    b.appendChild(s);
    b.addEventListener("click", function (e) {
      e.stopPropagation();
      if (state.loading) return;
      onPick(value);
    });
    return b;
  }

  function syncRadios(panelName, value) {
    if (!plyrReady()) return;
    var pane = plyr.elements.settings.panels[panelName];
    if (!pane) return;
    var items = pane.querySelectorAll('[role="menuitemradio"]');
    Array.prototype.forEach.call(items, function (it) {
      it.setAttribute("aria-checked", it.value === value ? "true" : "false");
    });
  }

  function buildForwardRow(key, label) {
    var b = document.createElement("button");
    b.type = "button";
    b.className = "plyr__control plyr__control--forward meel-upscale-item";
    b.setAttribute("role", "menuitem");
    b.setAttribute("aria-haspopup", "true");
    b.dataset.upscaleRow = key;
    var flex = document.createElement("span");
    flex.appendChild(document.createTextNode(label));
    var val = document.createElement("span");
    val.className = "plyr__menu__value";
    flex.appendChild(val);
    b.appendChild(flex);
    b.addEventListener("click", function (e) {
      e.stopPropagation();
      showPanel("upscale-" + key);
    });
    return b;
  }

  function buildToggleRow() {
    var b = document.createElement("button");
    b.type = "button";
    b.className = "plyr__control meel-upscale-item";
    b.setAttribute("role", "menuitemcheckbox");
    b.id = "plyr-setting-upscale";
    var flex = document.createElement("span");
    flex.appendChild(document.createTextNode("AI Upscale"));
    var val = document.createElement("span");
    val.className = "plyr__menu__value";
    flex.appendChild(val);
    b.appendChild(flex);
    b.addEventListener("click", function (e) {
      e.stopPropagation();
      if (state.loading) return;
      var want = b.getAttribute("aria-checked") !== "true";
      if (!needsEnableConfirm(want)) {
        setEnabled(false, { announce: true });
        updateUI();
        return;
      }
      requestEnable();
    });
    return b;
  }

  function buildSubPanel(name, listBuilder, opts) {
    opts = opts || {};
    var backTo = opts.backTo || "upscale";
    var backLabel = opts.backLabel || "AI Upscale";
    var inner = plyr.elements.settings.panels.home.parentNode;
    var id = "plyr-settings-" + plyr.id + "-" + name;
    var old = document.getElementById(id);
    if (old) old.remove();
    var pane = document.createElement("div");
    pane.id = id;
    pane.hidden = true;

    var back = document.createElement("button");
    back.type = "button";
    back.className = "plyr__control plyr__control--back";
    back.innerHTML =
      '<span aria-hidden="true">' +
      esc(backLabel) +
      '</span><span class="plyr__sr-only">' + __upT("js.upscale.back_sr", "Kembali") + '</span>';
    back.addEventListener("click", function (e) {
      e.stopPropagation();
      showPanel(backTo);
    });
    pane.appendChild(back);

    var menu = document.createElement("div");
    menu.setAttribute("role", opts.role || "menu");
    pane.appendChild(menu);

    pane.addEventListener("keydown", function (e) {
      if (e.key === "ArrowLeft") {
        e.preventDefault();
        e.stopPropagation();
        showPanel(backTo);
      }
    });

    inner.appendChild(pane);
    plyr.elements.settings.panels[name] = pane;
    listBuilder(menu);
  }

  function buildModelList(menu) {
    menu.replaceChildren();
    Object.keys(models).forEach(function (id) {
      var m = models[id];
      menu.appendChild(
        radioItem(id, m.label, state.modelId === id, function () {
          requestSelectModel(id);
        }),
      );
    });
  }

  function buildModeList(menu) {
    menu.replaceChildren();
    var m = getModel(state.modelId);
    if (!m) return;
    m.modes.forEach(function (mode) {
      menu.appendChild(
        radioItem(mode.id, mode.label, state.modeId === mode.id, function () {
          selectMode(mode.id);
        }),
      );
    });
  }

  function buildScaleList(menu) {
    menu.replaceChildren();
    SCALES.forEach(function (sc) {
      menu.appendChild(
        radioItem(sc.id, sc.label, state.scaleId === sc.id, function () {
          requestSelectScale(sc.id);
        }),
      );
    });

    var pane = menu.parentNode;
    if (!pane) return;
    var stale = pane.querySelector(".meel-upscale-scale-info");
    if (stale) stale.remove();

    var info = document.createElement("p");
    info.className = "meel-upscale-scale-info";
    info.setAttribute("aria-live", "polite");

    var size = document.createElement("span");
    size.className = "meel-upscale-scale-size";
    info.appendChild(size);

    var hint = document.createElement("span");
    hint.className = "meel-upscale-scale-hint";
    hint.textContent = __upT("js.upscale.scale_hint", "Skala menentukan ukuran tekstur hasil upscale, bukan ukuran tampilan video.");
    info.appendChild(hint);

    pane.appendChild(info);
    updateScaleInfo();
  }

  function scaleInfoText() {
    var v = getVideo();
    var nw = (v && v.videoWidth) || (engine.native && engine.native.width) || 0;
    var nh = (v && v.videoHeight) || (engine.native && engine.native.height) || 0;
    if (!nw || !nh) return __upT("js.upscale.video_size_unreadable", "Ukuran video belum terbaca — putar video dulu.");
    var t = computeTarget({ width: nw, height: nh });
    var f = Math.round(Math.min(t.width / nw, t.height / nh) * 100) / 100;
    var txt =
      "Video " + nw + "\u00d7" + nh +
      __upT("js.upscale.output_arrow", " \u2192 keluaran ") + t.width + "\u00d7" + t.height +
      " (" + String(f).replace(".", ",") + "\u00d7)";
    if (f === 1) txt += __upT("js.upscale.no_pixel_upscale", " — tanpa perbesaran piksel, poles CAS tetap jalan");
    return txt;
  }

  function updateScaleInfo() {
    if (!plyrReady()) return;
    var pane = plyr.elements.settings.panels["upscale-scale"];
    if (!pane) return;
    var el = pane.querySelector(".meel-upscale-scale-size");
    if (!el) return;
    var txt = scaleInfoText();
    if (el.textContent !== txt) el.textContent = txt;
  }

  function buildWhyPanel(menu) {
    menu.replaceChildren();

    var box = document.createElement("div");
    box.className = "meel-upscale-why";

    var title = document.createElement("p");
    title.className = "meel-upscale-why-title";
    title.textContent = __upT("js.upscale.why_title", "AI Upscale tidak tersedia");

    var body = document.createElement("p");
    body.className = "meel-upscale-why-body";
    body.textContent = whyBodyText();

    var req = document.createElement("ul");
    req.className = "meel-upscale-why-req";
    [
      __upT("js.upscale.why_req_browser", "Browser dengan WebGPU: Chrome/Edge 113+ desktop, Firefox 141+, atau Safari 18+"),
      __upT("js.upscale.why_req_https", "Halaman dibuka lewat HTTPS atau http://localhost"),
      __upT("js.upscale.why_req_gpu", "GPU/driver mengizinkan WebGPU (flag browser tidak mematikannya)"),
    ].forEach(function (t) {
      var li = document.createElement("li");
      li.textContent = t;
      req.appendChild(li);
    });

    var btn = document.createElement("button");
    btn.type = "button";
    btn.className = "plyr__control meel-upscale-item";
    btn.innerHTML = "<span>" + __upT("js.upscale.recheck", "Cek ulang dukungan") + "</span>";
    btn.addEventListener("click", function (e) {
      e.stopPropagation();
      if (supportChecking) return;
      btn.setAttribute("aria-disabled", "true");
      btn.querySelector("span").textContent = __upT("js.upscale.checking", "Memeriksa…");
      checkSupport(true).then(function (ok) {
        btn.removeAttribute("aria-disabled");
        btn.querySelector("span").textContent = __upT("js.upscale.recheck", "Cek ulang dukungan");
        updateUI();
        if (ok) {
          toast(__upT("js.upscale.webgpu_available", "WebGPU tersedia — AI Upscale bisa diaktifkan"), 3000);
          showPanel("upscale");
        }
      });
    });

    box.appendChild(title);
    box.appendChild(body);
    box.appendChild(req);
    box.appendChild(btn);
    menu.appendChild(box);
  }

  function buildPanels() {
    if (!plyrReady()) return;
    var S = plyr.elements.settings;
    S.buttons.upscale.hidden = true;

    var mainMenu = S.panels.upscale.querySelector('[role="menu"]');
    if (!mainMenu) return;
    mainMenu.replaceChildren();
    mainMenu.appendChild(buildToggleRow());
    mainMenu.appendChild(buildForwardRow("model", __upT("js.upscale.model", "Model")));
    mainMenu.appendChild(buildForwardRow("mode", __upT("js.upscale.mode", "Mode")));
    mainMenu.appendChild(buildForwardRow("scale", __upT("js.upscale.scale", "Skala")));

    buildSubPanel("upscale-model", buildModelList);
    buildSubPanel("upscale-mode", buildModeList);
    buildSubPanel("upscale-scale", buildScaleList);
    buildSubPanel("upscale-why", buildWhyPanel, {
      backTo: "home",
      backLabel: "Settings",
      role: "group",
    });
  }

  function currentModel() {
    return getModel(state.modelId) || { label: "-", short: "-" };
  }
  function currentMode() {
    var m = getModel(state.modelId);
    if (!m) return { short: "-" };
    return (
      m.modes.filter(function (x) {
        return x.id === state.modeId;
      })[0] || m.modes[0]
    );
  }
  function currentScale() {
    return (
      SCALES.filter(function (x) {
        return x.id === state.scaleId;
      })[0] || SCALES[0]
    );
  }

  function setRowValue(key, text) {
    if (!plyrReady()) return;
    var row = plyr.elements.settings.panels.upscale.querySelector(
      '[data-upscale-row="' + key + '"] .plyr__menu__value',
    );
    if (row) row.textContent = text;
  }

  function setRowDisabled(key, disabled) {
    if (!plyrReady()) return;
    var row = plyr.elements.settings.panels.upscale.querySelector(
      '[data-upscale-row="' + key + '"]',
    );
    if (!row) return;
    if (disabled) row.setAttribute("aria-disabled", "true");
    else row.removeAttribute("aria-disabled");
  }

  function homeValueHtml() {
    if (supportChecking) return SPIN_CHECK;
    if (!supported) return __upT("js.upscale.not_available", "Tidak tersedia");
    if (state.loading) return SPIN_LOAD;
    if (!state.enabled) return __upT("js.upscale.off", "Mati");
    return (
      esc(currentModel().short) +
      " · " +
      esc(currentMode().short) +
      " · " +
      esc(currentScale().short)
    );
  }

  function setHomeRowValue() {
    var row = document.getElementById("plyr-setting-upsale");
    if (!row) return;
    var v = row.querySelector(".plyr__menu__value");
    if (v) v.innerHTML = homeValueHtml();
    applyHomeRowState(row);
  }

  function buildHomeRow() {
    var b = document.createElement("button");
    b.type = "button";
    b.className = "plyr__control plyr__control--forward";
    b.setAttribute("role", "menuitem");
    b.setAttribute("aria-haspopup", "true");
    b.id = "plyr-setting-upsale";
    var flex = document.createElement("span");
    flex.appendChild(document.createTextNode("AI Upscale"));
    var val = document.createElement("span");
    val.className = "plyr__menu__value";
    val.innerHTML = homeValueHtml();
    flex.appendChild(val);
    b.appendChild(flex);
    applyHomeRowState(b);
    b.addEventListener("click", function (e) {
      e.stopPropagation();
      if (unsupportedReason()) {
        showPanel("upscale-why");
        refreshWhyText();
        checkSupport(false).then(function (ok) {
          if (!ok || !plyrReady()) return;
          var cur = plyr.elements.settings.panels["upscale-why"];
          if (cur && !cur.hidden) showPanel("upscale");
        });
        return;
      }
      showPanel("upscale");
      if (!supported || supportChecking) checkSupport(true);
    });
    return b;
  }

  function updateUI() {
    if (!plyrReady()) return;
    var S = plyr.elements.settings;
    var avail = supported && !supportChecking;

    var tog = S.panels.upscale.querySelector("#plyr-setting-upscale");
    if (tog) {
      var on = state.enabled;
      tog.setAttribute("aria-checked", on ? "true" : "false");
      tog.setAttribute(
        "aria-disabled",
        state.loading || !avail ? "true" : "false",
      );
      var tv = tog.querySelector(".plyr__menu__value");
      if (tv) {
        if (supportChecking) tv.innerHTML = SPIN_CHECK;
        else if (!supported) tv.innerHTML = esc(supportLabel());
        else tv.innerHTML = state.loading ? "" : on ? CHECK_ON : CHECK_OFF;
      }
    }

    setRowValue("model", currentModel().label);
    setRowValue("mode", currentMode().short);
    setRowValue("scale", currentScale().short);
    setRowDisabled("model", !avail);
    setRowDisabled("mode", !avail);
    setRowDisabled("scale", !avail);

    setHomeRowValue();

    syncRadios("upscale-model", state.modelId);
    syncRadios("upscale-mode", state.modeId);
    syncRadios("upscale-scale", state.scaleId);

    updateScaleInfo();

    refreshWhyText();
  }

  function selectModel(id) {
    if (state.loading || state.modelId === id) {
      if (!state.loading) showPanel("upscale");
      return;
    }
    var prev = state.modelId;
    var prevMode = state.modeId;
    state.modelId = id;
    var m = getModel(id);
    if (
      !m.modes.some(function (x) {
        return x.id === state.modeId;
      })
    )
      state.modeId = m.modes[0].id;
    lsSet(KEY_MODEL, state.modelId);
    lsSet(KEY_MODE, state.modeId);
    buildModeList(
      plyr.elements.settings.panels["upscale-mode"].querySelector(
        '[role="menu"]',
      ),
    );
    updateUI();
    if (state.enabled) {
      loadModel(m).then(
        function () {
          rebuild(0, { reason: "model" });
          showPanel("upscale");
        },
        function (err) {
          state.modelId = prev;
          state.modeId = prevMode;
          lsSet(KEY_MODEL, prev);
          lsSet(KEY_MODE, prevMode);
          fail(err);
        },
      );
    } else {
      showPanel("upscale");
    }
  }

  function selectMode(id) {
    state.modeId = id;
    lsSet(KEY_MODE, id);
    updateUI();
    if (state.enabled) rebuild(0, { reason: "mode" });
    showPanel("upscale");
  }

  function selectScale(id) {
    state.scaleId = id;
    lsSet(KEY_SCALE, id);
    updateUI();
    if (state.enabled) rebuild(0, { reason: "scale" });
    showPanel("upscale");
  }

  var WHY = {
    insecure:
      __upT("js.upscale.why_insecure", "Halaman tidak aman (HTTP non-localhost) — WebGPU hanya tersedia di HTTPS atau http://localhost."),
    nogpu:
      __upT("js.upscale.why_nogpu", "Browser ini tidak mendukung WebGPU (navigator.gpu tidak ada) — butuh Chrome/Edge 113+ desktop, Firefox 141+, atau Safari 18+."),
    adapter:
      __upT("js.upscale.why_adapter", "WebGPU terdeteksi tapi GPU tidak tersedia — GPU/driver diblokir, GPU sedang blank, atau flag WebGPU dinonaktifkan."),
  };

  function unsupportedReason() {
    if (supported || supportChecking) return null;
    if (!window.isSecureContext)
      return { code: "insecure", body: WHY.insecure };
    if (!navigator.gpu) return { code: "nogpu", body: WHY.nogpu };
    return { code: "no-adapter", body: WHY.adapter };
  }

  function whyBodyText() {
    if (supportChecking) return __upT("js.upscale.checking_support", "Memeriksa dukungan WebGPU…");
    var r = unsupportedReason();
    return r
      ? r.body
      : __upT("js.upscale.support_detected", "Dukungan WebGPU terdeteksi — opsi AI Upscale bisa diaktifkan.");
  }

  function supportLabel() {
    var r = unsupportedReason();
    if (!r) return __upT("js.upscale.not_supported", "Tidak didukung");
    if (r.code === "insecure") return __upT("js.upscale.needs_https", "Butuh HTTPS");
    if (r.code === "nogpu") return __upT("js.upscale.needs_webgpu_browser", "Butuh browser WebGPU");
    return __upT("js.upscale.not_supported", "Tidak didukung");
  }

  function refreshWhyText() {
    if (!plyrReady()) return;
    var pane = plyr.elements.settings.panels["upscale-why"];
    if (!pane) return;
    var body = pane.querySelector(".meel-upscale-why-body");
    if (body) body.textContent = whyBodyText();
  }

  function applyHomeRowState(row) {
    if (!row) return;
    if (unsupportedReason()) {
      row.setAttribute("aria-disabled", "true");
      row.classList.add("meel-upscale-unavail");
    } else {
      row.removeAttribute("aria-disabled");
      row.classList.remove("meel-upscale-unavail");
    }
  }

  function diagnose() {
    var d = {
      secureContext: !!window.isSecureContext,
      hasNavigatorGPU: !!navigator.gpu,
      userAgent: navigator.userAgent,
      supported: supported,
      supportChecked: supportChecked,
      adapter: "belum-dicek",
      adapterInfo: null,
      reason: "",
      perf: computePerf(),
    };
    if (!d.secureContext) {
      d.adapter = "dilewati";
      d.reason = WHY.insecure;
      return Promise.resolve(d);
    }
    if (!navigator.gpu) {
      d.adapter = "dilewati";
      d.reason = WHY.nogpu;
      return Promise.resolve(d);
    }
    var p;
    try {
      p = navigator.gpu.requestAdapter();
    } catch (e) {
      d.adapter = "error";
      d.reason = "requestAdapter() melempar: " + errText(e);
      return Promise.resolve(d);
    }
    return Promise.resolve(p).then(
      function (a) {
        if (!a) {
          d.adapter = "null";
          d.reason = WHY.adapter;
          return d;
        }
        d.adapter = "ok";
        var info = a.info || (a.requestAdapterInfo ? null : null);
        if (info) {
          d.adapterInfo = {
            vendor: info.vendor || "",
            architecture: info.architecture || "",
            description: info.description || "",
            device: info.device || "",
          };
        }
        d.reason = "Adapter ditemukan.";
        return d;
      },
      function (e) {
        d.adapter = "error";
        d.reason = "requestAdapter() gagal: " + errText(e);
        return d;
      },
    );
  }
  function checkSupport(force) {
    if (!navigator.gpu) {
      supported = false;
      supportChecked = true;
      supportChecking = false;
      return Promise.resolve(false);
    }
    if (supportPromise) return supportPromise;
    if (supportChecked && supported && !force) return Promise.resolve(true);
    if (!force && supportChecked && Date.now() - lastSupportCheck < 30000) {
      return Promise.resolve(supported);
    }
    supportChecking = true;
    lastSupportCheck = Date.now();
    updateUI();
    var p;
    try {
      p = navigator.gpu.requestAdapter();
    } catch (e) {
      p = null;
    }
    supportPromise = Promise.resolve(p)
      .then(
        function (a) {
          return !!a;
        },
        function () {
          return false;
        },
      )
      .then(function (ok) {
        supportPromise = null;
        supportChecking = false;
        supportChecked = true;
        supported = ok;
        updateUI();
        return ok;
      });
    return supportPromise;
  }

  function observeContainer() {
    var cont = getContainer();
    if (!cont || typeof ResizeObserver === "undefined") return;
    if (ro) ro.disconnect();
    ro = new ResizeObserver(function (entries) {
      if (!state.enabled || !engine.built || state.scaleId !== "auto") return;
      var r = entries[0] ? entries[0].contentRect : null;
      if (!r) return;
      if (
        Math.abs(r.width - lastBox.w) < 2 &&
        Math.abs(r.height - lastBox.h) < 2
      )
        return;
      rebuild(300, { reason: "resize" });
    });
    ro.observe(cont);
  }

  document.addEventListener("visibilitychange", function () {
    if (!state.enabled) return;
    if (document.hidden) {
      stopLoop();
    } else if (engine.built && !isMiniPlayerActive()) {
      loop.dirty = true;
      renderFrame(true);
      scheduleFrame();
    }
  });

  setInterval(function () {
    if (!state.enabled || !engine.built || document.hidden || isMiniPlayerActive()) return;
    var v = getVideo();
    if (!v || v.paused || !v.videoWidth) return;
    if (loop.raf) return;
    var last = perf.lastTick || 0;
    if (last && performance.now() - last < 700) return;
    if (loop.rvfc && v.cancelVideoFrameCallback) {
      try {
        v.cancelVideoFrameCallback(loop.rvfc);
      } catch (e) {}
    }
    loop.rvfc = 0;
    loop.pending = false;
    loop.dirty = true;
    scheduleFrame();
  }, 500);

  function attach(plyrInstance) {
    if (
      !plyrInstance ||
      !plyrInstance.elements ||
      !plyrInstance.elements.settings
    )
      return;
    plyr = plyrInstance;
    var buttons = plyrInstance.elements.settings.buttons;
    if (!buttons || !buttons.upscale) return;
    if (attachedPlayer === plyrInstance) {
      validateState();
      reviveLoop();
      return;
    }
    attachedPlayer = plyrInstance;
    validateState();
    buildPanels();
    observeContainer();
    updateUI();
    checkSupport(false).then(function (ok) {
      if (attachedPlayer !== plyrInstance) return;
      if (state.enabled && ok) {
        rebuild(0, { reason: "attach" });
      } else if (state.enabled) {
        turnOff();
        toast("WebGPU tidak tersedia — AI Upscale nonaktif", 4000);
      }
    });
  }

  function reviveLoop() {
    if (!state.enabled || !engine.built) return;
    var rv = getVideo();
    if (
      rv &&
      rv.videoWidth &&
      engine.native &&
      (rv.videoWidth !== engine.native.width ||
        rv.videoHeight !== engine.native.height)
    ) {
      scheduleResolutionRebuild(rv);
      return;
    }
    var cont = getContainer();
    if (cont) cont.classList.add("meel-upscale-active");
    try {
      ensureCanvas();
    } catch (e) {
      return;
    }
    observeContainer();
    updateUI();
    if (!loop.pending) {
      loop.dirty = true;
      scheduleFrame();
    }
  }

  window.MEEL_UPSCALER = {
    supported: function () {
      return supported;
    },
    unsupportedReason: unsupportedReason,
    hasRVFC: function () {
      return hasRVFC;
    },
    stats: function () {
      return {
        renders: stats.renders,
        copies: stats.copies,
        completed: stats.completed,
        gpuErrors: stats.gpuErrors,
        lastError: stats.lastError,
        skipped: stats.skipped,
        gpuBusy: loopBp.busy,
        pendingRender: loopBp.pendingRender,
        loopPending: loop.pending,
        loopRvfc: loop.rvfc,
        loopRaf: loop.raf,
        built: engine.built,
        rebuilds: stats.rebuilds,
        rebuildReason: stats.rebuildReason,
        target: engine.target
          ? { width: engine.target.width, height: engine.target.height }
          : null,
        native: engine.native
          ? { width: engine.native.width, height: engine.native.height }
          : null,
        perf: computePerf(),
      };
    },
    registerModel: registerModel,
    getModel: getModel,
    attach: attach,
    resetForNewVideo: resetForNewVideo,
    checkSupport: function () {
      return checkSupport(true);
    },
    diagnose: diagnose,
    buildHomeRow: buildHomeRow,
    refreshHomeRow: setHomeRowValue,
    enable: function () {
      requestEnable();
    },
    disable: function () {
      setEnabled(false);
    },
    rules: {
      needsEnableConfirm: needsEnableConfirm,
      needsModelConfirm: needsModelConfirm,
      needsScaleConfirm: needsScaleConfirm,
      gpuLoad: MODEL_GPU_LOAD,
    },
    state: state,
  };

  window.toggleUpscale = function () {
    var U = window.MEEL_UPSCALER;
    if (U && U.state && U.state.enabled) {
      U.disable();
      updateUI();
      return;
    }
    var row = document.getElementById("plyr-setting-upscale");
    if (row) return row.click();
    if (U) U.enable();
  };
})();

/* reference build: MEeL-video-upscaler */