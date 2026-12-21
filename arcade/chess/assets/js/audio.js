/* reference build: MEeL-C5H9NO2 [a7dbc92c959ffb7c] */
const STORAGE_KEY = "meelChessMuted";
const MASTER_GAIN = 0.85;

function readMutedPreference() {
  try {
    return globalThis.localStorage.getItem(STORAGE_KEY) === "1";
  } catch (e) {
    return false;
  }
}

export class ChessSoundEffects {
  constructor() {
    this.ctx = null;
    this.initialized = false;
    this.muted = readMutedPreference();
    this.master = null;
    this.noise = null;
  }

  init() {
    try {
      if (!this.ctx) {
        const AudioCtor =
          globalThis.AudioContext || globalThis.webkitAudioContext;
        if (!AudioCtor) return;
        this.ctx = new AudioCtor();
      }
      this.initialized = true;
      if (this.ctx.state === "suspended") {
        const resumed = this.ctx.resume();
        if (resumed && typeof resumed.catch === "function") {
          resumed.catch(() => {});
        }
      }
    } catch (e) {
      this.ctx = null;
      this.initialized = false;
    }
  }

  ensureMaster() {
    if (this.master) return true;
    if (!this.ctx) return false;
    try {
      const master = this.ctx.createGain();
      master.gain.setValueAtTime(MASTER_GAIN, this.ctx.currentTime);
      master.connect(this.ctx.destination);
      this.master = master;
      return true;
    } catch (e) {
      this.master = null;
      return false;
    }
  }

  noiseBuffer() {
    if (this.noise) return this.noise;
    const ctx = this.ctx;
    const length = Math.max(1, Math.floor(ctx.sampleRate * 0.25));
    const buffer = ctx.createBuffer(1, length, ctx.sampleRate);
    const data = buffer.getChannelData(0);
    for (let i = 0; i < length; i += 1) {
      data[i] = Math.random() * 2 - 1;
    }
    this.noise = buffer;
    return buffer;
  }

  playTone({
    type = "sine",
    freq1,
    freq2 = null,
    duration = 0.24,
    vol = 0.05,
    attack = 0.012,
    release = 0.18,
    at = 0,
  } = {}) {
    if (!this.ctx || !this.master || !freq1) return;
    try {
      const ctx = this.ctx;
      const start = ctx.currentTime + Math.max(0, at);
      const dur = Math.max(0.04, duration);
      const atk = Math.max(0.003, Math.min(attack, dur * 0.35));
      const rel = Math.max(0.03, Math.min(release, dur - atk));
      const peak = Math.max(0.0005, Math.min(vol, 0.2));
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = type === "triangle" ? "triangle" : "sine";
      osc.frequency.setValueAtTime(freq1, start);
      if (freq2) {
        osc.frequency.exponentialRampToValueAtTime(freq2, start + dur);
      }
      gain.gain.setValueAtTime(0.0001, start);
      gain.gain.exponentialRampToValueAtTime(peak, start + atk);
      gain.gain.setValueAtTime(peak, start + Math.max(atk + 0.001, dur - rel));
      gain.gain.exponentialRampToValueAtTime(0.0001, start + dur);
      osc.connect(gain).connect(this.master);
      osc.start(start);
      osc.stop(start + dur + 0.03);
    } catch (e) {}
  }

  woodKnock({
    at = 0,
    level = 0.06,
    tone = 1700,
    q = 1.2,
    decay = 0.08,
    body = 0.03,
    bodyFreq = 150,
    bodyEnd = 78,
    bodyDecay = 0.09,
  } = {}) {
    if (!this.ctx || !this.master) return;
    try {
      const ctx = this.ctx;
      const start = ctx.currentTime + Math.max(0, at);
      const jitter = 1 + (Math.random() - 0.5) * 0.1;
      const hitTone = Math.max(240, tone * jitter);
      const hitBody = Math.max(60, bodyFreq * jitter);
      const bodyTail = Math.max(55, bodyEnd * jitter);

      const source = ctx.createBufferSource();
      source.buffer = this.noiseBuffer();
      const filter = ctx.createBiquadFilter();
      filter.type = "bandpass";
      filter.Q.setValueAtTime(q, start);
      filter.frequency.setValueAtTime(hitTone, start);
      filter.frequency.exponentialRampToValueAtTime(
        Math.max(200, hitTone * 0.42),
        start + decay,
      );
      const burst = ctx.createGain();
      burst.gain.setValueAtTime(0.0001, start);
      burst.gain.exponentialRampToValueAtTime(level, start + 0.0015);
      burst.gain.exponentialRampToValueAtTime(0.0001, start + decay);
      source.connect(filter).connect(burst).connect(this.master);
      source.start(start);
      source.stop(start + decay + 0.03);

      const thump = ctx.createOscillator();
      thump.type = "sine";
      thump.frequency.setValueAtTime(hitBody, start);
      thump.frequency.exponentialRampToValueAtTime(
        bodyTail,
        start + bodyDecay,
      );
      const thumpGain = ctx.createGain();
      thumpGain.gain.setValueAtTime(0.0001, start);
      thumpGain.gain.exponentialRampToValueAtTime(body, start + 0.004);
      thumpGain.gain.exponentialRampToValueAtTime(0.0001, start + bodyDecay);
      thump.connect(thumpGain).connect(this.master);
      thump.start(start);
      thump.stop(start + bodyDecay + 0.03);
    } catch (e) {}
  }

  playMove() {
    this.init();
    if (this.muted || !this.ctx || !this.ensureMaster()) return;
    this.woodKnock({
      level: 0.058,
      tone: 1950,
      q: 1.25,
      decay: 0.072,
      body: 0.028,
      bodyFreq: 165,
      bodyEnd: 88,
      bodyDecay: 0.078,
    });
  }

  playCapture() {
    this.init();
    if (this.muted || !this.ctx || !this.ensureMaster()) return;
    this.woodKnock({
      level: 0.075,
      tone: 1500,
      q: 1,
      decay: 0.12,
      body: 0.05,
      bodyFreq: 132,
      bodyEnd: 62,
      bodyDecay: 0.13,
    });
    this.woodKnock({
      at: 0.03,
      level: 0.045,
      tone: 950,
      q: 0.85,
      decay: 0.09,
      body: 0.03,
      bodyFreq: 96,
      bodyEnd: 52,
      bodyDecay: 0.1,
    });
  }

  playCheck() {
    this.init();
    if (this.muted || !this.ctx || !this.ensureMaster()) return;
    this.playTone({
      type: "sine",
      freq1: 523.25,
      duration: 0.32,
      vol: 0.05,
      attack: 0.012,
      release: 0.26,
    });
    this.playTone({
      type: "triangle",
      freq1: 783.99,
      duration: 0.4,
      vol: 0.035,
      attack: 0.014,
      release: 0.32,
      at: 0.13,
    });
  }

  playCastle() {
    this.init();
    if (this.muted || !this.ctx || !this.ensureMaster()) return;
    this.woodKnock({
      level: 0.052,
      tone: 1800,
      q: 1.15,
      decay: 0.07,
      body: 0.026,
      bodyFreq: 158,
      bodyEnd: 84,
      bodyDecay: 0.08,
    });
    this.woodKnock({
      at: 0.09,
      level: 0.046,
      tone: 1500,
      q: 1.05,
      decay: 0.075,
      body: 0.024,
      bodyFreq: 140,
      bodyEnd: 74,
      bodyDecay: 0.085,
    });
  }

  playPromotion() {
    this.init();
    if (this.muted || !this.ctx || !this.ensureMaster()) return;
    [
      { f: 523.25, at: 0, vol: 0.05, dur: 0.3 },
      { f: 659.25, at: 0.095, vol: 0.045, dur: 0.3 },
      { f: 783.99, at: 0.19, vol: 0.04, dur: 0.32 },
      { f: 1046.5, at: 0.285, vol: 0.034, dur: 0.45 },
    ].forEach(({ f, at, vol, dur }) => {
      this.playTone({
        type: "triangle",
        freq1: f,
        duration: dur,
        vol,
        attack: 0.014,
        release: dur - 0.06,
        at,
      });
    });
  }

  playGameOver() {
    this.init();
    if (this.muted || !this.ctx || !this.ensureMaster()) return;
    [
      { f: 659.25, at: 0, vol: 0.045, dur: 0.34 },
      { f: 523.25, at: 0.14, vol: 0.042, dur: 0.36 },
      { f: 392, at: 0.28, vol: 0.04, dur: 0.42 },
    ].forEach(({ f, at, vol, dur }) => {
      this.playTone({
        type: "triangle",
        freq1: f,
        duration: dur,
        vol,
        attack: 0.016,
        release: dur - 0.08,
        at,
      });
    });
    this.playTone({
      type: "sine",
      freq1: 261.63,
      duration: 0.78,
      vol: 0.05,
      attack: 0.02,
      release: 0.6,
      at: 0.44,
    });
    this.playTone({
      type: "sine",
      freq1: 392,
      duration: 0.7,
      vol: 0.025,
      attack: 0.024,
      release: 0.54,
      at: 0.44,
    });
  }

  setMuted(value) {
    this.muted = Boolean(value);
    try {
      globalThis.localStorage.setItem(STORAGE_KEY, this.muted ? "1" : "0");
    } catch (e) {}
    return this.muted;
  }

  toggleMuted() {
    return this.setMuted(!this.muted);
  }

  isMuted() {
    return this.muted;
  }
}
export const sounds = new ChessSoundEffects();
