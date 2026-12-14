/* reference build: MEeL-C₅H₅N₅O [52cd9642c6673f65] */
'use strict';
/**
 * Harness untuk assets/js/profile/coin-countdown.js.
 *
 * Menjalankan skrip di dalam VM context dengan DOM/fetch palsu,
 * lalu melaporkan perilaku sinkronisasi waktu server ↔ browser.
 * Ini penting karena bug yang dijaga di sini (countdown bergantung
 * pada jam klien, tidak refetch, tidak handle "Maks") TIDAK AKAN
 * terlihat dari pembacaan source: file-nya looks fine, yang rusak
 * baru terasa saat browser menjalankan setInterval/paint.
 */

const fs = require('fs');
const path = require('path');
const vm = require('vm');

const scenario = process.argv[2] || 'normal';
const root = path.join(__dirname, '..', '..');

const result = { scenario, threw: null };
const fetchCalls = [];
const intervals = [];

const coinIndicator = {
  __id: 'coin-indicator',
  getAttribute(name) {
    const attrs = {
      'data-role': 'user',
      'data-countdown': '7200',
      'data-balance': '10',
      'data-max': '25',
      'data-user-id': '42',
      'data-api-base': '../api/meelcoin',
    };
    return attrs[name] ?? null;
  },
  classList: {
    _classes: new Set(),
    add(c) { this._classes.add(c); },
    remove(c) { this._classes.delete(c); },
    contains(c) { return this._classes.has(c); },
  },
};

const countdownEl = {
  __id: 'coin-countdown',
  textContent: '',
};

const currentEl = {
  __id: 'coin-current',
  textContent: '10',
};

const maxEl = {
  __id: 'coin-max',
  textContent: '25',
};

const documentStub = {
  getElementById(id) {
    switch (id) {
      case 'coin-indicator': return coinIndicator;
      case 'coin-countdown': return countdownEl;
      case 'coin-current': return currentEl;
      case 'coin-max': return maxEl;
      default: return null;
    }
  },
  hidden: false,
  addEventListener(type, fn) {
    if (type === 'visibilitychange') this._visFn = fn;
  },
  _visFn: null,
};

const performanceStub = {
  now: 0,
  get now() { return this._now; },
  set now(v) { this._now = v; },
};
performanceStub.now = 0;

const windowStub = {
  performance: performanceStub,
  Date: Date,
  setInterval(fn, ms) {
    const id = intervals.push({ fn, ms, last: 0 }) - 1;
    return id;
  },
  clearInterval(id) {
    if (id >= 0 && id < intervals.length) intervals[id] = null;
  },
  addEventListener(type, fn) {
    if (type === 'focus') this._focusFn = fn;
    if (type === 'online') this._onlineFn = fn;
  },
  _focusFn: null,
  _onlineFn: null,
  fetch: async (url, opts) => {
    fetchCalls.push({ url, opts });
    if (scenario === 'network-fail') throw new Error('network');
    return {
      ok: true,
      json: async () => ({
        enabled: true,
        is_admin: false,
        balance: 10,
        max: 25,
        server_time: 1000000,
        next_refill_at: 1000000 + 7200,
        cycle_seconds: 18000,
      }),
    };
  },
};

const sandbox = vm.createContext({
  console: console,
  document: documentStub,
  window: windowStub,
  window: windowStub,
  fetch: windowStub.fetch.bind(windowStub),
  setInterval: windowStub.setInterval.bind(windowStub),
  clearInterval: windowStub.clearInterval.bind(windowStub),
  addEventListener: windowStub.addEventListener.bind(windowStub),
  performance: performanceStub,
});

function fireVisibilityChange(hidden) {
  documentStub.hidden = hidden;
  if (documentStub._visFn) documentStub._visFn({ type: 'visibilitychange' });
}

function fireFocus() {
  if (windowStub._focusFn) windowStub._focusFn({ type: 'focus' });
}

function advancePerformance(ms) {
  performanceStub.now += ms;
  for (let i = 0; i < intervals.length; i++) {
    const intv = intervals[i];
    if (!intv) continue;
    intv.last += ms;
    if (intv.last >= intv.ms) {
      intv.last = 0;
      try { intv.fn(); } catch (e) { result.threw = String(e); }
    }
  }
}

function runScript() {
  const code = fs.readFileSync(path.join(root, 'assets/js/profile/coin-countdown.js'), 'utf8');
  vm.runInContext(code, sandbox, { filename: 'coin-countdown.js' });
}

try {
  if (scenario === 'maxed') {
    coinIndicator.getAttribute = (name) => {
      const attrs = {
        'data-role': 'user',
        'data-countdown': '0',
        'data-balance': '25',
        'data-max': '25',
        'data-user-id': '42',
        'data-api-base': '../api/meelcoin',
      };
      return attrs[name] ?? null;
    };
    currentEl.textContent = '25';
    runScript();

    result.initialPaint = countdownEl.textContent;
    result.hasCoinMaxed = coinIndicator.classList.contains('coin-maxed');

    advancePerformance(1000);
    result.afterTick = countdownEl.textContent;

    fireFocus();
    result.fetchAfterFocus = fetchCalls.length;

  } else if (scenario === 'admin') {
    coinIndicator.getAttribute = (name) => {
      const attrs = {
        'data-role': 'admin',
        'data-countdown': '0',
        'data-balance': '-1',
        'data-max': '-1',
        'data-user-id': '1',
        'data-api-base': '../api/meelcoin',
      };
      return attrs[name] ?? null;
    };
    runScript();

    result.initialPaint = countdownEl.textContent;
    result.intervalCount = intervals.length;

  } else if (scenario === 'countdown-expires') {
    coinIndicator.getAttribute = (name) => {
      const attrs = {
        'data-role': 'user',
        'data-countdown': '5',
        'data-balance': '10',
        'data-max': '25',
        'data-user-id': '42',
        'data-api-base': '../api/meelcoin',
      };
      return attrs[name] ?? null;
    };
    runScript();

    result.initialPaint = countdownEl.textContent;

    advancePerformance(6000);

    result.afterExpiryPaint = countdownEl.textContent;
    result.fetchCount = fetchCalls.length;

  } else if (scenario === 'server-sync') {
    runScript();

    advancePerformance(0);

    result.firstFetchCount = fetchCalls.length;
    result.remainingAfterFetch = countdownEl.textContent;

    const before = countdownEl.textContent;
    advancePerformance(1000);
    result.after1s = countdownEl.textContent;
    result.decremented = before !== countdownEl.textContent;

    advancePerformance(60000);
    result.pollFetchCount = fetchCalls.length;

  } else if (scenario === 'visibility-restore') {
    runScript();
    advancePerformance(0);

    const initialFetch = fetchCalls.length;
    documentStub.hidden = true;
    fireVisibilityChange(true);
    advancePerformance(10000);

    fireVisibilityChange(false);
    advancePerformance(0);

    result.fetchOnVisible = fetchCalls.length - initialFetch;

  } else {
    runScript();
    advancePerformance(0);

    result.initialPaint = countdownEl.textContent;
    result.initialFetch = fetchCalls.length;
    result.hasCoinMaxed = coinIndicator.classList.contains('coin-maxed');

    advancePerformance(61000);
    result.pollFetch = fetchCalls.length;
  }
} catch (e) {
  result.threw = String(e && e.message ? e.message : e);
}

process.stdout.write(JSON.stringify(result) + '\n');