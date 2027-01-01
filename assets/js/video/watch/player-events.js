function meelGlowPerimeterPoint(s, x0, y0, w, h, r) {
  const topLen = Math.max(0, w - 2 * r),
    rightLen = Math.max(0, h - 2 * r),
    arcLen = (Math.PI * r) / 2,
    total = 2 * (topLen + rightLen + arcLen * 2);
  let d = (((s % 1) + 1) % 1) * total;
  if (d <= topLen) return [x0 + r + d, y0];
  d -= topLen;
  if (d <= arcLen) {
    const a = ((arcLen ? d / arcLen : 0) * Math.PI) / 2 - Math.PI / 2;
    return [x0 + w - r + Math.cos(a) * r, y0 + r + Math.sin(a) * r];
  }
  d -= arcLen;
  if (d <= rightLen) return [x0 + w, y0 + r + d];
  d -= rightLen;
  if (d <= arcLen) {
    const a = ((arcLen ? d / arcLen : 0) * Math.PI) / 2;
    return [x0 + w - r + Math.cos(a) * r, y0 + h - r + Math.sin(a) * r];
  }
  d -= arcLen;
  if (d <= topLen) return [x0 + w - r - d, y0 + h];
  d -= topLen;
  if (d <= arcLen) {
    const a = Math.PI / 2 + ((arcLen ? d / arcLen : 0) * Math.PI) / 2;
    return [x0 + r + Math.cos(a) * r, y0 + h - r + Math.sin(a) * r];
  }
  d -= arcLen;
  if (d <= rightLen) return [x0, y0 + h - r - d];
  d -= rightLen;
  const a = Math.PI + ((arcLen ? Math.min(1, d / arcLen) : 0) * Math.PI) / 2;
  return [x0 + r + Math.cos(a) * r, y0 + r + Math.sin(a) * r];
}

function meelGlowPerimeterS(nx, ny, ux, uy, c) {
  const eps = 1e-6,
    arc = c.arcLen,
    top = c.topLen,
    right = c.rightLen,
    r = c.r;
  let d;
  if (Math.abs(ux) < eps) {
    if (uy < 0)
      d = Math.max(0, Math.min(top, nx - (c.x0 + r)));
    else
      d =
        top +
        arc +
        right +
        arc +
        Math.max(0, Math.min(top, c.x1 - r - nx));
  } else if (Math.abs(uy) < eps) {
    if (ux > 0)
      d =
        top +
        arc +
        Math.max(0, Math.min(right, ny - (c.y0 + r)));
    else
      d =
        top +
        arc +
        right +
        arc +
        top +
        arc +
        Math.max(0, Math.min(right, c.y1 - r - ny));
  } else if (ux > 0 && uy < 0) {
    const a = Math.atan2(ny - (c.y0 + r), nx - (c.x1 - r));
    const q = Math.max(0, Math.min(1, (a + Math.PI / 2) / (Math.PI / 2)));
    d = top + arc * q;
  } else if (ux > 0) {
    const a = Math.atan2(ny - (c.y1 - r), nx - (c.x1 - r));
    const q = Math.max(0, Math.min(1, a / (Math.PI / 2)));
    d = top + arc + right + arc * q;
  } else if (uy > 0) {
    const a = Math.atan2(ny - (c.y1 - r), nx - (c.x0 + r));
    const q = Math.max(
      0,
      Math.min(1, (a - Math.PI / 2) / (Math.PI / 2)),
    );
    d = top + arc + right + arc + top + arc * q;
  } else {
    let a = Math.atan2(ny - (c.y0 + r), nx - (c.x0 + r));
    if (a < 0) a += Math.PI * 2;
    const q = Math.max(0, Math.min(1, (a - Math.PI) / (Math.PI / 2)));
    d = top + arc + right + arc + top + arc + right + arc * q;
  }
  let s = d / c.P;
  s -= Math.floor(s);
  return s;
}

function meelGlowHash(px, py, seed) {
  let n =
    Math.imul(px, 374761393) +
    Math.imul(py, 668265263) +
    Math.imul(seed, 1442695041);
  n = Math.imul(n ^ (n >>> 13), 1274126177);
  return ((n ^ (n >>> 16)) >>> 0) / 4294967295;
}

function meelGlowNoise(x, y, seed) {
  const ix = Math.floor(x),
    iy = Math.floor(y),
    fx = x - ix,
    fy = y - iy,
    ux = fx * fx * (3 - 2 * fx),
    uy = fy * fy * (3 - 2 * fy),
    a = meelGlowHash(ix, iy, seed),
    b = meelGlowHash(ix + 1, iy, seed),
    c = meelGlowHash(ix, iy + 1, seed),
    d = meelGlowHash(ix + 1, iy + 1, seed);
  return a + (b - a) * ux + (c - a) * uy + (a - b - c + d) * ux * uy;
}

function meelGlowRingWeights(s, count, out) {
  const pos = (s - Math.floor(s)) * count;
  let i0 = Math.floor(pos);
  if (i0 >= count) i0 = count - 1;
  const i1 = i0 + 1 >= count ? 0 : i0 + 1;
  out[0] = i0 * 4;
  out[1] = i1 * 4;
  out[2] = pos - i0;
}

function meelGlowSmoothRing(dst, src, count) {
  for (let i = 0; i < count; i++) {
    const a = ((i - 2 + count) % count) * 4,
      b = ((i - 1 + count) % count) * 4,
      c = i * 4,
      d = ((i + 1) % count) * 4,
      e = ((i + 2) % count) * 4;
    dst[c] = (src[a] + 4 * src[b] + 6 * src[c] + 4 * src[d] + src[e]) / 16;
    dst[c + 1] =
      (src[a + 1] + 4 * src[b + 1] + 6 * src[c + 1] + 4 * src[d + 1] + src[e + 1]) /
      16;
    dst[c + 2] =
      (src[a + 2] + 4 * src[b + 2] + 6 * src[c + 2] + 4 * src[d + 2] + src[e + 2]) /
      16;
    dst[c + 3] = 255;
  }
}

function meelGlowInlineBox(canvas, wrapper) {
  const wrap = wrapper.getBoundingClientRect();
  if (!wrap || !(wrap.width > 0 && wrap.height > 0)) return null;
  const host = canvas.offsetParent || canvas.parentElement;
  if (!host) return null;
  const hostRect = host.getBoundingClientRect();
  const top = wrap.height * 0.16,
    left = wrap.width * 0.08,
    right = left,
    bottom = top;
  const leftPx = wrap.left - left - hostRect.left,
    topPx = wrap.top - top - hostRect.top,
    width = wrap.width + left + right,
    height = wrap.height + top + bottom;
  const key = `${leftPx.toFixed(1)},${topPx.toFixed(1)},${width.toFixed(1)},${height.toFixed(1)}`;
  if (canvas._meelGlowBoxKey !== key && canvas.style) {
    canvas._meelGlowBoxKey = key;
    canvas.style.left = `${leftPx}px`;
    canvas.style.top = `${topPx}px`;
    canvas.style.width = `${width}px`;
    canvas.style.height = `${height}px`;
  }
  return {
    width: width,
    height: height,
    vx: left,
    vy: top,
    vw: wrap.width,
    vh: wrap.height,
  };
}

function meelGlowCreate(canvas, options) {
  const video = options.video,
    mode = options.mode || "inline",
    wrapper = options.wrapper || null,
    count =
      options.samples ||
      (options.target ? options.target.length >> 2 : 64),
    lerpFactor =
      typeof options.lerp === "number" ? options.lerp : 0.12,
    seed = options.seed || 1,
    target = options.target || new Float32Array(count * 4),
    cur = options.cur || new Float32Array(count * 4),
    smooth = new Float32Array(count * 4),
    topMask = new Uint8Array(count),
    ctx = canvas.getContext("2d"),
    sampleCanvas = document.createElement("canvas"),
    sampleCtx = sampleCanvas.getContext("2d", {
      willReadFrequently: !0,
    });
  let geometry = null,
    sampleW = 0,
    sampleH = 0,
    samplePlan = null,
    renderPlan = null,
    glowImgData = null,
    initialized = false,
    layoutDirty = true,
    resizeObserver = null,
    resizeListener = null;
  const markLayoutDirty = () => {
    layoutDirty = true;
  };
  if (mode === "inline") {
    if (typeof ResizeObserver === "function") {
      resizeObserver = new ResizeObserver(markLayoutDirty);
      [wrapper].filter(Boolean).forEach((el) => resizeObserver.observe(el));
    }
    if (window.addEventListener) {
      resizeListener = markLayoutDirty;
      window.addEventListener("resize", resizeListener, { passive: true });
    }
  }
  const measure = (force) => {
    if (!video) return false;
    if (mode === "inline" && geometry && !force && !layoutDirty) return true;
    let dispW, dispH, vx, vy, vw, vh, radius = 0,
      visibleExcess = true,
      over = 1;
    if (mode === "contain") {
      dispW = canvas.clientWidth;
      dispH = canvas.clientHeight;
      if (!dispW || !dispH) return false;
      const srcW = video.videoWidth,
        srcH = video.videoHeight;
      if (!srcW || !srcH) return false;
      over = options.overscan || 1;
      const scale = Math.min(dispW / over / srcW, dispH / over / srcH);
      vw = srcW * scale;
      vh = srcH * scale;
      vx = (dispW - vw) / 2;
      vy = (dispH - vh) / 2;
      visibleExcess = !(
        vw >= dispW / over - 0.5 && vh >= dispH / over - 0.5
      );
    } else {
      if (!wrapper) return false;
      const box = meelGlowInlineBox(canvas, wrapper);
      if (!box) return false;
      dispW = box.width;
      dispH = box.height;
      vx = box.vx;
      vy = box.vy;
      vw = box.vw;
      vh = box.vh;
      radius = parseFloat(
        window.getComputedStyle(wrapper).borderTopLeftRadius,
      ) || 0;
      radius = Math.min(radius, vw / 2, vh / 2);
    }
    const key = [
      mode,
      dispW.toFixed(3),
      dispH.toFixed(3),
      vx.toFixed(3),
      vy.toFixed(3),
      vw.toFixed(3),
      vh.toFixed(3),
      radius.toFixed(3),
      over,
    ].join("|");
    if (geometry && geometry.key === key) {
      if (mode === "inline") layoutDirty = false;
      return true;
    }
    let rw, rh;
    if (dispW >= dispH) {
      rw = 192;
      rh = Math.max(8, Math.round((192 * dispH) / dispW));
    } else {
      rh = 192;
      rw = Math.max(8, Math.round((192 * dispW) / dispH));
    }
    const sx = rw / dispW,
      sy = rh / dispH,
      x0 = vx * sx,
      y0 = vy * sy,
      x1 = (vx + vw) * sx,
      y1 = (vy + vh) * sy,
      rr = Math.min(
        radius * ((sx + sy) / 2),
        Math.max(0, (x1 - x0) / 2),
        Math.max(0, (y1 - y0) / 2),
      ),
      top = Math.max(0, x1 - x0 - 2 * rr),
      right = Math.max(0, y1 - y0 - 2 * rr),
      arc = (Math.PI * rr) / 2;
    geometry = {
      key,
      W: rw,
      H: rh,
      x0,
      y0,
      x1,
      y1,
      r: rr,
      topLen: top,
      rightLen: right,
      arcLen: arc,
      P: 2 * (top + right + arc * 2),
      visibleExcess,
      clearedExcess: false,
    };
    if (mode === "inline") layoutDirty = false;
    renderPlan = null;
    samplePlan = null;
    glowImgData = null;
    if (canvas.width !== rw || canvas.height !== rh) {
      canvas.width = rw;
      canvas.height = rh;
    }
    return true;
  };
  const sample = (force) => {
    if (!video || !sampleCtx || video.readyState < 2 || document.hidden)
      return false;
    if (!measure(force)) return false;
    if (mode === "contain" && !geometry.visibleExcess) {
      if (!geometry.clearedExcess) {
        if (ctx) ctx.clearRect(0, 0, geometry.W, geometry.H);
        geometry.clearedExcess = true;
      }
      return false;
    }
    const vw = video.videoWidth,
      vh = video.videoHeight;
    if (!vw || !vh) return false;
    let sw, sh;
    if (vw >= vh) {
      sw = 192;
      sh = Math.max(8, Math.round((192 * vh) / vw));
    } else {
      sh = 192;
      sw = Math.max(8, Math.round((192 * vw) / vh));
    }
    if (sw !== sampleW || sh !== sampleH) {
      sampleW = sw;
      sampleH = sh;
      sampleCanvas.width = sw;
      sampleCanvas.height = sh;
      samplePlan = null;
    }
    let data;
    try {
      sampleCtx.drawImage(video, 0, 0, sampleW, sampleH);
      data = sampleCtx.getImageData(0, 0, sampleW, sampleH).data;
    } catch (err) {
      return false;
    }
    if (
      !samplePlan ||
      samplePlan.geometry !== geometry ||
      samplePlan.w !== sampleW ||
      samplePlan.h !== sampleH
    ) {
      const sourceRadius =
          geometry && geometry.x1 > geometry.x0
            ? (geometry.r / (geometry.x1 - geometry.x0)) * sampleW
            : 0,
        band = Math.max(2, 0.04 * Math.min(sampleW, sampleH)),
        taps = Math.max(1, Math.floor(band - 0.5) + 1),
        srcTop = Math.max(0, sampleW - 2 * sourceRadius),
        srcRight = Math.max(0, sampleH - 2 * sourceRadius),
        srcArc = (Math.PI * sourceRadius) / 2,
        srcArcFrac = srcArc / (2 * (srcTop + srcRight + 2 * srcArc)),
        topFrac = (srcTop + srcArc) / (2 * (srcTop + srcRight + 2 * srcArc)),
        totalTaps = count * taps,
        xArr = new Float32Array(count),
        yArr = new Float32Array(count),
        o00 = new Int32Array(totalTaps),
        o10 = new Int32Array(totalTaps),
        o01 = new Int32Array(totalTaps),
        o11 = new Int32Array(totalTaps),
        w00Arr = new Float32Array(totalTaps),
        w10Arr = new Float32Array(totalTaps),
        w01Arr = new Float32Array(totalTaps),
        w11Arr = new Float32Array(totalTaps),
        edgeArr = new Float32Array(totalTaps);
      for (let i = 0; i < count; i++) {
        const ringPos = i / count,
          pt = meelGlowPerimeterPoint(
            ringPos,
            0,
            0,
            sampleW,
            sampleH,
            sourceRadius,
          ),
          px = pt[0],
          py = pt[1];
        xArr[i] = px;
        yArr[i] = py;
        topMask[i] = ringPos <= topFrac || ringPos >= 1 - srcArcFrac ? 1 : 0;
        let inx, iny;
        const eps = 0.001;
        if (
          py <= eps &&
          px >= sourceRadius - eps &&
          px <= sampleW - sourceRadius + eps
        ) {
          inx = 0;
          iny = 1;
        } else if (
          px >= sampleW - eps &&
          py >= sourceRadius - eps &&
          py <= sampleH - sourceRadius + eps
        ) {
          inx = -1;
          iny = 0;
        } else if (
          py >= sampleH - eps &&
          px >= sourceRadius - eps &&
          px <= sampleW - sourceRadius + eps
        ) {
          inx = 0;
          iny = -1;
        } else if (
          px <= eps &&
          py >= sourceRadius - eps &&
          py <= sampleH - sourceRadius + eps
        ) {
          inx = 1;
          iny = 0;
        } else if (sourceRadius > 1e-4) {
          const ccx = px < sampleW / 2 ? sourceRadius : sampleW - sourceRadius,
            ccy = py < sampleH / 2 ? sourceRadius : sampleH - sourceRadius,
            vx = ccx - px,
            vy = ccy - py,
            vl = Math.hypot(vx, vy) || 1;
          inx = vx / vl;
          iny = vy / vl;
        } else {
          const ql = Math.SQRT1_2;
          inx = (px < sampleW / 2 ? 1 : -1) * ql;
          iny = (py < sampleH / 2 ? 1 : -1) * ql;
        }
        for (let k = 0; k < taps; k++) {
          const depth = 0.5 + k,
            fx = Math.max(
              0,
              Math.min(sampleW - 1, px + inx * depth - 0.5),
            ),
            fy = Math.max(
              0,
              Math.min(sampleH - 1, py + iny * depth - 0.5),
            ),
            x0 = Math.floor(fx),
            y0 = Math.floor(fy),
            x1 = Math.min(sampleW - 1, x0 + 1),
            y1 = Math.min(sampleH - 1, y0 + 1),
            tx = fx - x0,
            ty = fy - y0,
            t = i * taps + k,
            edgeFade = 1 - depth / band;
          o00[t] = (y0 * sampleW + x0) * 4;
          o10[t] = (y0 * sampleW + x1) * 4;
          o01[t] = (y1 * sampleW + x0) * 4;
          o11[t] = (y1 * sampleW + x1) * 4;
          w00Arr[t] = (1 - tx) * (1 - ty);
          w10Arr[t] = tx * (1 - ty);
          w01Arr[t] = (1 - tx) * ty;
          w11Arr[t] = tx * ty;
          edgeArr[t] = edgeFade * edgeFade;
        }
      }
      samplePlan = {
        geometry,
        w: sampleW,
        h: sampleH,
        taps,
        xArr,
        yArr,
        o00,
        o10,
        o01,
        o11,
        w00Arr,
        w10Arr,
        w01Arr,
        w11Arr,
        edgeArr,
      };
    }
    const plan = samplePlan,
      taps = plan.taps,
      o00 = plan.o00,
      o10 = plan.o10,
      o01 = plan.o01,
      o11 = plan.o11,
      w00Arr = plan.w00Arr,
      w10Arr = plan.w10Arr,
      w01Arr = plan.w01Arr,
      w11Arr = plan.w11Arr,
      edgeArr = plan.edgeArr;
    for (let i = 0; i < count; i++) {
      const px = plan.xArr[i],
        py = plan.yArr[i],
        base = i * taps;
      let sr = 0,
        sg = 0,
        sb = 0,
        swt = 0;
      for (let k = 0; k < taps; k++) {
        const t = base + k,
          o = o00[t],
          p = o10[t],
          q = o01[t],
          z = o11[t],
          w00 = w00Arr[t],
          w10 = w10Arr[t],
          w01 = w01Arr[t],
          w11 = w11Arr[t],
          r = data[o] * w00 + data[p] * w10 + data[q] * w01 + data[z] * w11,
          g =
            data[o + 1] * w00 +
            data[p + 1] * w10 +
            data[q + 1] * w01 +
            data[z + 1] * w11,
          b =
            data[o + 2] * w00 +
            data[p + 2] * w10 +
            data[q + 2] * w01 +
            data[z + 2] * w11,
          mx = r > g ? (r > b ? r : b) : g > b ? g : b,
          mn = r < g ? (r < b ? r : b) : g < b ? g : b,
          sat = mx > 0 ? (mx - mn) / mx : 0,
          edgeW = edgeArr[t];
        let w = edgeW * (0.3 + 0.7 * sat);
        if (mx < 8) w *= 0.15;
        sr += r * w;
        sg += g * w;
        sb += b * w;
        swt += w;
      }
      const o = i * 4;
      if (swt > 0.0001) {
        target[o] = sr / swt;
        target[o + 1] = sg / swt;
        target[o + 2] = sb / swt;
      } else {
        const cx = Math.min(
            sampleW - 1,
            Math.max(0, Math.floor(px)),
          ),
          cy = Math.min(
            sampleH - 1,
            Math.max(0, Math.floor(py)),
          ),
          po = (cy * sampleW + cx) * 4;
        target[o] = data[po];
        target[o + 1] = data[po + 1];
        target[o + 2] = data[po + 2];
      }
      target[o + 3] = 255;
    }
    if (force || !initialized) {
      cur.set(target);
      initialized = true;
    } else {
      for (let i = 0; i < cur.length; i++)
        cur[i] += (target[i] - cur[i]) * lerpFactor;
    }
    meelGlowSmoothRing(smooth, cur, count);
    return true;
  };
  const render = () => {
    if (!geometry || !ctx) return false;
    if (!geometry.visibleExcess) {
      if (!geometry.clearedExcess) {
        ctx.clearRect(0, 0, geometry.W, geometry.H);
        geometry.clearedExcess = true;
      }
      return false;
    }
    if (!glowImgData)
      glowImgData = ctx.createImageData(geometry.W, geometry.H);
    if (!renderPlan || renderPlan.geometry !== geometry) {
      const c = geometry,
        W = c.W,
        H = c.H,
        r = c.r,
        r2 = r * r,
        floor = mode === "contain" ? 0.26 : 0,
        ix0 = c.x0 + r,
        ix1 = c.x1 - r,
        iy0 = c.y0 + r,
        iy1 = c.y1 - r,
        seed1 = seed,
        seed2 = seed + 41,
        max = W * H,
        off = new Uint32Array(max),
        baseA = new Uint16Array(max),
        baseB = new Uint16Array(max),
        baseF = new Float32Array(max),
        detailA = new Uint16Array(max),
        detailB = new Uint16Array(max),
        detailF = new Float32Array(max),
        gainArr = new Float32Array(max),
        mixArr = new Float32Array(max),
        alphaArr = new Uint8ClampedArray(max),
        baseW = [0, 0, 0],
        detailW = [0, 0, 0];
      let n = 0;
      for (let y = 0; y < H; y++) {
        const py = y + 0.5;
        for (let x = 0; x < W; x++) {
          const px = x + 0.5,
            cx = px < ix0 ? ix0 : px > ix1 ? ix1 : px,
            cy = py < iy0 ? iy0 : py > iy1 ? iy1 : py,
            dx = px - cx,
            dy = py - cy,
            d2 = dx * dx + dy * dy;
          if (d2 <= r2) continue;
          const dist = Math.sqrt(d2),
            d = dist - r;
          if (d <= 0) continue;
          const inv = 1 / dist,
            ux = dx * inv,
            uy = dy * inv,
            nx = cx + ux * r,
            ny = cy + uy * r;
          let tx = Infinity,
            ty = Infinity;
          if (ux > 1e-7) tx = (W - nx) / ux;
          else if (ux < -1e-7) tx = -nx / ux;
          if (uy > 1e-7) ty = (H - ny) / uy;
          else if (uy < -1e-7) ty = -ny / uy;
          const reach = tx < ty ? tx : ty;
          if (!(reach > 0)) continue;
          let t = d / reach;
          if (t >= 1) {
            if (!floor) continue;
            t = 1;
          }
          const s = meelGlowPerimeterS(nx, ny, ux, uy, c),
            n1 = meelGlowNoise((px / W) * 2.6, (py / H) * 2.6, seed1),
            sBase = s + (n1 - 0.5) * 0.065 * t,
            dn = t < 0.6 ? 1 - t / 0.6 : 0,
            mix = dn * dn * (3 - 2 * dn);
          meelGlowRingWeights(sBase, count, baseW);
          baseA[n] = baseW[0];
          baseB[n] = baseW[1];
          baseF[n] = baseW[2];
          if (mix > 0.001) {
            const n2 = meelGlowNoise((px / W) * 8, (py / H) * 8, seed2),
              sDetail =
                s + (n1 - 0.5) * 0.12 * t + (n2 - 0.5) * 0.045 * t;
            meelGlowRingWeights(sDetail, count, detailW);
            detailA[n] = detailW[0];
            detailB[n] = detailW[1];
            detailF[n] = detailW[2];
            gainArr[n] = 0.86 + 0.28 * n2;
            mixArr[n] = mix;
          }
          const baseAValue = 0.86 * Math.pow(1 - t, 1.3),
            detailAValue = 0.95 * mix,
            rawA = baseAValue + (1 - baseAValue) * detailAValue,
            alpha = floor ? floor + (1 - floor) * rawA : rawA;
          alphaArr[n] = alpha * 255;
          off[n] = (y * W + x) * 4;
          n++;
        }
      }
      renderPlan = {
        geometry,
        count: n,
        off,
        baseA,
        baseB,
        baseF,
        detailA,
        detailB,
        detailF,
        gain: gainArr,
        mix: mixArr,
        alpha: alphaArr,
      };
    }
    const plan = renderPlan;
    if (!plan || !plan.count) return false;
    const data = glowImgData.data,
      off = plan.off,
      baseA = plan.baseA,
      baseB = plan.baseB,
      baseF = plan.baseF,
      detailA = plan.detailA,
      detailB = plan.detailB,
      detailF = plan.detailF,
      gainArr = plan.gain,
      mixArr = plan.mix,
      alphaArr = plan.alpha;
    for (let i = 0; i < plan.count; i++) {
      const a = baseA[i],
        b = baseB[i],
        f = baseF[i],
        rDiff = smooth[b] - smooth[a],
        gDiff = smooth[b + 1] - smooth[a + 1],
        bDiff = smooth[b + 2] - smooth[a + 2];
      let rC = smooth[a] + rDiff * f,
        gC = smooth[a + 1] + gDiff * f,
        bC = smooth[a + 2] + bDiff * f;
      const mix = mixArr[i];
      if (mix) {
        const da = detailA[i],
          db = detailB[i],
          df = detailF[i],
          gain = gainArr[i],
          dr =
            (cur[da] + (cur[db] - cur[da]) * df) * gain - rC,
          dg =
            (cur[da + 1] + (cur[db + 1] - cur[da + 1]) * df) * gain - gC,
          dbl =
            (cur[da + 2] + (cur[db + 2] - cur[da + 2]) * df) * gain - bC;
        rC += dr * mix;
        gC += dg * mix;
        bC += dbl * mix;
      }
      const o = off[i];
      data[o] = rC;
      data[o + 1] = gC;
      data[o + 2] = bC;
      data[o + 3] = alphaArr[i];
    }
    ctx.putImageData(glowImgData, 0, 0);
    return true;
  };
  const getNavbarColor = () => {
    if (!sampleW || !sampleH) return null;
    let sr = 0,
      sg = 0,
      sb = 0,
      sw = 0;
    for (let i = 0; i < count; i++) {
      if (!topMask[i]) continue;
      const o = i * 4,
        r = cur[o],
        g = cur[o + 1],
        b = cur[o + 2],
        mx = Math.max(r, g, b),
        mn = Math.min(r, g, b);
      if (mx <= 0) continue;
      const w =
        (0.25 + 0.75 * ((mx - mn) / mx)) *
        (0.25 + 0.75 * Math.min(1, mx / 255));
      sr += r * w;
      sg += g * w;
      sb += b * w;
      sw += w;
    }
    if (!sw) return "0,0,0";
    return `${Math.round(sr / sw)},${Math.round(sg / sw)},${Math.round(sb / sw)}`;
  };
  const clear = () => {
    target.fill(0);
    cur.fill(0);
    smooth.fill(0);
    initialized = false;
    sampleW = 0;
    sampleH = 0;
    samplePlan = null;
    renderPlan = null;
    glowImgData = null;
    layoutDirty = true;
    if (geometry) geometry.clearedExcess = false;
    if (ctx && canvas.width && canvas.height)
      ctx.clearRect(0, 0, canvas.width, canvas.height);
  };
  const destroy = () => {
    if (resizeObserver) {
      resizeObserver.disconnect();
      resizeObserver = null;
    }
    if (resizeListener && window.removeEventListener) {
      window.removeEventListener("resize", resizeListener);
      resizeListener = null;
    }
  };
  return { measure, sample, render, getNavbarColor, clear, destroy };
}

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
  function showNextPoster(url, transitionId) {
    const wrapper = document.getElementById("main-video-wrapper");
    if (!wrapper) return;
    let cover = wrapper.querySelector("#meel-next-poster");
    if (!url) {
      cover?.remove();
      return;
    }
    if (!cover) {
      cover = document.createElement("img");
      cover.id = "meel-next-poster";
      cover.alt = "";
      cover.setAttribute("aria-hidden", "true");
      wrapper.appendChild(cover);
    }
    cover.dataset.transitionId = String(transitionId);
    let imageReady = false;
    let playbackStarted = false;
    const removeCover = () => {
      if (!imageReady || !playbackStarted || transitionId !== nextVideoTransitionId) return;
      const activeCover = document.getElementById("meel-next-poster");
      if (activeCover?.dataset.transitionId === String(transitionId)) activeCover.remove();
    };
    cover.onload = () => {
      imageReady = true;
      removeCover();
    };
    cover.onerror = () => {
      imageReady = true;
      removeCover();
    };
    cover.src = url;
    videoElement.addEventListener("playing", function onNextPlaying() {
      videoElement.removeEventListener("playing", onNextPlaying);
      playbackStarted = true;
      removeCover();
    });
  }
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
      player.pause();
      showNextPoster(d, n);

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
          (o.style.cssText = [
            "position:absolute",
            "top:50%",
            "left:50%",
            "transform:translate3d(-50%,-50%,0) scale(1.04)",
            "width:100%",
            "height:100%",
            "pointer-events:none",
            "z-index:1",
            "filter:blur(8px) saturate(1.3) brightness(1.05)",
            "opacity:0",
            "will-change:transform,opacity",
            "transition:opacity 0.6s ease",
          ].join(";")),
          t.insertBefore(o, t.firstChild));
        const fsGlow = meelGlowCreate(o, {
          video: videoElement,
          mode: "contain",
          overscan: 1.04,
          samples: GLOW_RING_SAMPLES,
          lerp: GLOW_LERP_FACTOR,
          seed: (Number(videoId) || 7) * 97 + 13,
        });
        let c = null,
          d = 0;
        const p = () => {
            if (fsGlow.sample(!1)) fsGlow.render();
          },
          u = (timestamp) => {
            if (!c) return;
            if (timestamp - d >= GLOW_SAMPLE_INTERVAL) {
              d = timestamp;
              p();
            }
            c = requestAnimationFrame(u);
          },
          m = () => {
            if (!glowEnabled || c) return;
            if (document.documentElement.getAttribute("data-theme") === "light")
              return;
            o.style.opacity = "0.68";
            if (fsGlow.sample(!0)) fsGlow.render();
            d = 0;
            c = requestAnimationFrame(u);
          },
          y = () => {
            if (c) {
              cancelAnimationFrame(c);
              c = null;
            }
            o.style.opacity = "0";
            fsGlow.clear();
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
    const glow = meelGlowCreate(r, {
      video: videoElement,
      mode: "inline",
      wrapper: document.getElementById("main-video-wrapper"),
      samples: GLOW_RING_SAMPLES,
      lerp: GLOW_LERP_FACTOR,
      target: glowTargetData,
      cur: glowCurData,
      seed: (Number(videoId) || 7) * 97 + 13,
    });
    glowNavbar = document.querySelector("nav");
    const o = (force) => {
        if (!glow.sample(force)) return false;
        glow.render();
        if (glowNavbar) {
          const c = glow.getNavbarColor();
          if (
            c &&
            glowNavbar.style.getPropertyValue("--navbar-glow-color") !== c
          )
            glowNavbar.style.setProperty("--navbar-glow-color", c);
        }
        return true;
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
        }
        glowRAF = requestAnimationFrame(a);
      },
      i = () => {
        if (!glowEnabled || glowRAF) return;
        if (player && player.fullscreen && player.fullscreen.active) return;
        if (document.documentElement.getAttribute("data-theme") === "light")
          return;
        r.classList.add("glow-active");
        o(!0);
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
        e && glow.clear();
      },
      c = () => {
        if (glowRAF) {
          cancelAnimationFrame(glowRAF);
          glowRAF = null;
        }
      };
    ((glowStartFn = i), (glowStopFn = s));
    if (player?.elements?.container) {
      player.elements.container._meelGlowDestroy = glow.destroy;
    }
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
