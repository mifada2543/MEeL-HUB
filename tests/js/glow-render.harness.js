/* reference build: MEeL-C₄H₉NO₂ [6209e34610d4dc48] */
"use strict";
const fs = require("fs");
const path = require("path");
const vm = require("vm");
const root = path.join(__dirname, "..", "..");
const scenario = process.argv[2] || "inline";
const source = fs.readFileSync(
  path.join(root, "assets/js/video/watch/player-events.js"),
  "utf8",
);

class RenderContext {
  constructor(canvas) {
    this.canvas = canvas;
  }
  createImageData(w, h) {
    return { width: w, height: h, data: new Uint8ClampedArray(w * h * 4) };
  }
  putImageData(img) {
    this.canvas._frame = img;
  }
  clearRect() {
    this.canvas._frame = null;
  }
}

class SampleContext {
  constructor(canvas) {
    this.canvas = canvas;
    this.video = null;
  }
  drawImage(video, dx, dy, w, h) {
    this.video = video;
    this.w = w || this.canvas.width;
    this.h = h || this.canvas.height;
  }
  getImageData(x, y, w, h) {
    const data = new Uint8ClampedArray(w * h * 4);
    for (let yy = 0; yy < h; yy++) {
      const v = (yy + 0.5) / h;
      for (let xx = 0; xx < w; xx++) {
        const c = this.video._paint((xx + 0.5) / w, v);
        const o = (yy * w + xx) * 4;
        data[o] = c[0];
        data[o + 1] = c[1];
        data[o + 2] = c[2];
        data[o + 3] = 255;
      }
    }
    return { data: data, width: w, height: h };
  }
}

class FakeCanvas {
  constructor(role, dispW, dispH, rect) {
    this.role = role;
    this.width = 0;
    this.height = 0;
    this.clientWidth = dispW || 0;
    this.clientHeight = dispH || 0;
    this.style = {};
    this.parentElement = null;
    this.offsetParent = null;
    this._rect = rect || {
      left: 0,
      top: 0,
      width: this.clientWidth,
      height: this.clientHeight,
    };
    this._frame = null;
    this._ctx = null;
  }
  getContext() {
    if (!this._ctx)
      this._ctx =
        this.role === "sample"
          ? new SampleContext(this)
          : new RenderContext(this);
    return this._ctx;
  }
  getBoundingClientRect() {
    const r = this._rect;
    return {
      left: r.left,
      top: r.top,
      width: r.width,
      height: r.height,
      right: r.left + r.width,
      bottom: r.top + r.height,
    };
  }
}

const elements = {};
const windowListeners = {};
const resizeObservers = [];
class FakeResizeObserver {
  constructor(callback) {
    this.callback = callback;
    this.elements = [];
    resizeObservers.push(this);
  }
  observe(element) {
    this.elements.push(element);
  }
  disconnect() {
    this.elements = [];
  }
  trigger() {
    this.callback(this.elements.map((target) => ({ target })));
  }
}
const document = {
  hidden: false,
  getElementById(id) {
    return elements[id] || null;
  },
  createElement(tag) {
    if (tag !== "canvas") throw new Error("Unexpected element: " + tag);
    return new FakeCanvas("sample");
  },
};
const context = {
  ResizeObserver: FakeResizeObserver,
  document: document,
  window: {
    addEventListener(type, listener) {
      (windowListeners[type] || (windowListeners[type] = [])).push(listener);
    },
    removeEventListener(type, listener) {
      const listeners = windowListeners[type] || [];
      const index = listeners.indexOf(listener);
      if (index >= 0) listeners.splice(index, 1);
    },
    getComputedStyle(el) {
      return { borderTopLeftRadius: (el._radius || 0) + "px" };
    },
  },
  console: console,
};
vm.createContext(context);
vm.runInContext(source, context, { filename: "player-events.js" });

function check(cond, msg) {
  if (!cond) throw new Error(msg);
}
function pixel(frame, x, y) {
  const o = (y * frame.width + x) * 4;
  const d = frame.data;
  return { r: d[o], g: d[o + 1], b: d[o + 2], a: d[o + 3] };
}
function areaPixel(u, v) {
  if (v < 0.16) return [235, 45, 45];
  if (v > 0.84) return [45, 100, 245];
  if (u < 0.16) return [245, 220, 45];
  if (u > 0.84) return [45, 220, 80];
  return [12, 12, 18];
}
function makeVideo() {
  return {
    readyState: 4,
    videoWidth: 640,
    videoHeight: 360,
    _paint: areaPixel,
  };
}
function makeWrapper(rect, radius) {
  return {
    _radius: radius || 0,
    getBoundingClientRect() {
      return {
        left: rect[0],
        top: rect[1],
        width: rect[2],
        height: rect[3],
        right: rect[0] + rect[2],
        bottom: rect[1] + rect[3],
      };
    },
  };
}
function makeRect(left, top, width, height) {
  return {
    left: left,
    top: top,
    width: width,
    height: height,
    right: left + width,
    bottom: top + height,
    getBoundingClientRect() {
      return {
        left: this.left,
        top: this.top,
        width: this.width,
        height: this.height,
        right: this.right,
        bottom: this.bottom,
      };
    },
  };
}
function inlineGlow() {
  const host = makeRect(32, 45, 800, 450);
  const canvas = new FakeCanvas("render", 864, 513);
  canvas.style = {};
  canvas.parentElement = host;
  canvas.offsetParent = host;
  const wrapper = makeRect(32, 45, 800, 450);
  wrapper._radius = 0;
  elements["recommendation-wrapper"] = makeRect(868, 45, 320, 600);
  elements["main-video-title"] = makeRect(32, 515, 800, 40);
  const video = makeVideo();
  const glow = context.meelGlowCreate(canvas, {
    video: video,
    mode: "inline",
    wrapper: wrapper,
    samples: 192,
    lerp: 0.12,
    seed: 123,
  });
  return { canvas: canvas, video: video, glow: glow, wrapper: wrapper };
}

function runPerimeter() {
  const rects = [
    { w: 192, h: 108, r: 0 },
    { w: 192, h: 108, r: 7.1 },
    { w: 108, h: 192, r: 10 },
    { w: 200, h: 120, r: 20 },
  ];
  let checked = 0;
  for (const rect of rects) {
    const r = rect.r,
      top = Math.max(0, rect.w - 2 * r),
      right = Math.max(0, rect.h - 2 * r),
      arc = (Math.PI * r) / 2,
      c = {
        x0: 0,
        y0: 0,
        x1: rect.w,
        y1: rect.h,
        r: r,
        topLen: top,
        rightLen: right,
        arcLen: arc,
        P: 2 * (top + right + arc * 2),
      };
    for (let i = 0; i < 80; i++) {
      const s = (i + 0.37) / 80;
      const pt = context.meelGlowPerimeterPoint(s, 0, 0, rect.w, rect.h, r);
      const px = pt[0],
        py = pt[1];
      let ux, uy;
      const eps = 1e-5;
      if (py <= eps && px >= r - eps && px <= rect.w - r + eps) {
        ux = 0;
        uy = -1;
      } else if (
        px >= rect.w - eps &&
        py >= r - eps &&
        py <= rect.h - r + eps
      ) {
        ux = 1;
        uy = 0;
      } else if (
        py >= rect.h - eps &&
        px >= r - eps &&
        px <= rect.w - r + eps
      ) {
        ux = 0;
        uy = 1;
      } else if (px <= eps && py >= r - eps && py <= rect.h - r + eps) {
        ux = -1;
        uy = 0;
      } else {
        const cx = px < rect.w / 2 ? r : rect.w - r,
          cy = py < rect.h / 2 ? r : rect.h - r,
          len = Math.hypot(px - cx, py - cy) || 1;
        ux = (px - cx) / len;
        uy = (py - cy) / len;
      }
      const back = context.meelGlowPerimeterS(px, py, ux, uy, c);
      let diff = Math.abs(back - s);
      if (diff > 0.5) diff = 1 - diff;
      check(
        diff < 1e-4,
        "Perimeter roundtrip failed rect=" +
          JSON.stringify(rect) +
          " s=" +
          s +
          " back=" +
          back,
      );
      checked++;
    }
  }
  return { ok: true, scenario: scenario, checked: checked };
}

function runInline() {
  const t = inlineGlow();
  check(t.glow.sample(true), "Inline sample failed");
  check(t.glow.render(), "Inline render failed");
  const frame = t.canvas._frame;
  check(frame && frame.width === 192 && frame.height === 122, "Unexpected backing size");
  const st = t.canvas.style;
  check(st.left === "-64px" && st.top === "-72px", "Inline left/top bounds mismatch: " + JSON.stringify(st));
  check(st.width === "900px" && st.height === "570px", "Inline width/height bounds mismatch: " + JSON.stringify(st));
  const wrapRight = 32 + 900 - 64,
    titleLimit = 515 + 40 * 0.7;
  check(Math.abs(wrapRight - elements["recommendation-wrapper"].left) < 0.01, "Right edge not clamped to recommendation boundary");
  check(Math.abs(45 - 72 + 570 - titleLimit) < 0.01, "Bottom edge not clamped to 70% title line");
  check((45 - 72 + 570) <= elements["main-video-title"].bottom - 40 * 0.3 + 0.01, "Bottom glow entered lower 30% of title");
  const W = frame.width,
    H = frame.height,
    vxPx = (64 / 900) * W,
    vyPx = (72 / 570) * H,
    rightEdgePx = ((64 + 800) / 900) * W,
    bottomEdgePx = ((72 + 450) / 570) * H;
  const topNear = pixel(frame, 96, Math.floor(vyPx) - 2),
    topFar = pixel(frame, 96, 1),
    topEdge = pixel(frame, 96, 0),
    right = pixel(frame, Math.min(W - 2, Math.ceil(rightEdgePx) + 1), 61),
    left = pixel(frame, Math.floor(vxPx) - 2, 61),
    bottom = pixel(frame, 96, Math.floor(bottomEdgePx) + 2),
    inside = pixel(frame, 96, 61),
    insideEdge = pixel(frame, 96, Math.ceil(vyPx) + 2);
  check(inside.a === 0 && insideEdge.a === 0, "Glow leaked inside video rect");
  check(topEdge.a < 12, "Inline glow did not fade to zero at canvas edge");
  check(topNear.a > 140, "Top near-edge alpha too low");
  check(topNear.r > topNear.g + 40 && topNear.r > topNear.b + 40, "Top edge lost red local color");
  check(topNear.a > topFar.a * 2, "Top glow did not fade with distance");
  check(right.a > 100 && right.g > right.r + 30 && right.g > right.b + 30, "Right edge lost green local color");
  check(left.a > 100 && left.r > left.b + 40 && left.g > left.b + 40, "Left edge lost yellow local color");
  check(bottom.a > 80 && bottom.b > bottom.r + 20 && bottom.b > bottom.g + 15, "Bottom edge lost blue local color");
  const navbar = (t.glow.getNavbarColor() || "").split(",").map(Number);
  check(navbar.length === 3 && navbar[0] > navbar[1] + 60 && navbar[0] > navbar[2] + 60, "Navbar color not from top ring");
  const oldWidth = t.canvas.style.width;
  t.wrapper.width = 760;
  t.wrapper.right = t.wrapper.left + t.wrapper.width;
  elements["main-video-title"].top = 535;
  elements["main-video-title"].bottom = 575;
  for (const observer of resizeObservers) observer.trigger();
  check(t.glow.sample(false), "Resize-invalidated sample failed");
  check(t.glow.render(), "Resize-invalidated render failed");
  check(t.canvas.style.width !== oldWidth, "Resize invalidation did not update inline geometry");
  check(t.canvas._frame.height !== 122, "Resize render reused the old backing frame");
  t.video._paint = () => [0, 0, 0];
  check(t.glow.sample(true), "Black-ring sample failed");
  check(t.glow.getNavbarColor() === "0,0,0", "All-black top ring must return black navbar color");
  t.glow.clear();
  check(t.canvas._frame === null && t.glow.getNavbarColor() === null, "clear did not reset canvas and navbar color");
  t.glow.destroy();
  check((windowListeners.resize || []).length === 0, "destroy did not remove resize listener");
  check(resizeObservers.every((observer) => observer.elements.length === 0), "destroy did not disconnect ResizeObserver");
  return {
    ok: true,
    scenario: scenario,
    backing: [frame.width, frame.height],
    navbar: navbar,
    alpha: { topNear: topNear.a, topFar: topFar.a, bottom: bottom.a },
  };
}

function runContain() {
  const canvas = new FakeCanvas("render", 864, 540);
  const glow = context.meelGlowCreate(canvas, {
    video: makeVideo(),
    mode: "contain",
    samples: 192,
    lerp: 0.12,
    seed: 123,
  });
  check(glow.sample(true), "Contain sample failed");
  check(glow.render(), "Contain render failed");
  const frame = canvas._frame;
  check(frame && frame.width === 192 && frame.height === 120, "Unexpected contain backing size");
  const top = pixel(frame, 96, 5),
    topEdge = pixel(frame, 96, 0),
    bottom = pixel(frame, 96, 117),
    bottomEdge = pixel(frame, 96, 119),
    inside = pixel(frame, 96, 60),
    sideInside = pixel(frame, 1, 60);
  check(inside.a === 0 && sideInside.a === 0, "Contain glow leaked inside content rect");
  check(top.a > 100 && top.r > top.g + 40 && top.r > top.b + 40, "Top letterbox glow missing or wrong color");
  check(bottom.a > 50 && bottom.b > bottom.r + 20 && bottom.b > bottom.g + 15, "Bottom letterbox glow missing or wrong color");
  check(topEdge.a > 45 && bottomEdge.a > 45, "Letterbox glow reached zero at screen edge");
  const sideCanvas = new FakeCanvas("render", 864, 540);
  const sideVideo = makeVideo();
  sideVideo.videoWidth = 640;
  sideVideo.videoHeight = 480;
  const sideGlow = context.meelGlowCreate(sideCanvas, {
    video: sideVideo,
    mode: "contain",
    samples: 192,
    lerp: 0.12,
    seed: 123,
  });
  check(sideGlow.sample(true) && sideGlow.render(), "Side letterbox render failed");
  const sideFrame = sideCanvas._frame,
    leftEdge = pixel(sideFrame, 0, 60),
    rightEdge = pixel(sideFrame, 191, 60),
    sideCenter = pixel(sideFrame, 96, 60);
  check(sideCenter.a === 0, "Side contain glow leaked into video");
  check(leftEdge.a > 45 && rightEdge.a > 45, "Side letterbox glow reached zero at screen edge");
  const matchCanvas = new FakeCanvas("render", 864, 540);
  const matchGlow = context.meelGlowCreate(matchCanvas, {
    video: makeVideo(),
    mode: "contain",
    overscan: 1.04,
    samples: 192,
    lerp: 0.12,
    seed: 123,
  });
  check(matchGlow.sample(true) && matchGlow.render(), "Contain transition setup failed");
  matchCanvas.clientHeight = 486;
  check(!matchGlow.sample(false), "Aspect-matched contain glow was not skipped");
  check(matchCanvas._frame === null, "Skipped contain glow left a stale frame");
  return {
    ok: true,
    scenario: scenario,
    backing: [frame.width, frame.height],
    alpha: { top: top.a, bottom: bottom.a, topEdge: topEdge.a, bottomEdge: bottomEdge.a, leftEdge: leftEdge.a, rightEdge: rightEdge.a },
  };
}

let result;
if (scenario === "perimeter") result = runPerimeter();
else if (scenario === "inline") result = runInline();
else if (scenario === "contain") result = runContain();
else throw new Error("Unknown scenario: " + scenario);
console.log(JSON.stringify(result));
