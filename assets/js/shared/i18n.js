/* reference build: MEeL-C5H5N5O [ff5ef10ab97e8eb2] */
window.MEEL_I18N = (function () {
  'use strict';
  var STORAGE_KEY = 'meel_lang';
  var COOKIE_NAME = 'meel_lang';
  var SUPPORTED = ['id', 'en'];
  var payload = window.MEEL_I18N || {};
  var lang = SUPPORTED.indexOf(payload.lang) >= 0 ? payload.lang : 'id';
  var messages = payload.messages || {};
  var fallbackMessages = payload.fallbackMessages || {};

  function basePath() {
    var base = String(window.MEEL_BASE || '').replace(/^\/+|\/+$/g, '');
    return base ? '/' + base : '/';
  }

  function readCookie() {
    var match = document.cookie.match(new RegExp('(?:^|; )' + COOKIE_NAME + '=([^;]*)'));
    return match ? decodeURIComponent(match[1]) : '';
  }

  function writeCookie(value) {
    document.cookie = COOKIE_NAME + '=' + encodeURIComponent(value) +
      ';path=' + basePath() + ';max-age=31536000;SameSite=Lax';
  }

  function stored() {
    try {
      var value = localStorage.getItem(STORAGE_KEY);
      if (SUPPORTED.indexOf(value) >= 0) return value;
    } catch (e) {}
    return '';
  }

  function sync() {
    var value = stored();
    if (value && value !== readCookie()) writeCookie(value);
    return value || readCookie() || lang;
  }

  function resolve(map, key) {
    var parts = String(key).split('.');
    var node = map;
    for (var i = 0; i < parts.length; i++) {
      if (!node || typeof node !== 'object' || !(parts[i] in node)) return null;
      node = node[parts[i]];
    }
    return node;
  }

  function lookup(key) {
    var value = resolve(messages, key);
    if (value === null) value = resolve(fallbackMessages, key);
    return value;
  }

  function pick(value, count) {
    if (typeof value === 'string') return value;
    if (!value || typeof value !== 'object') return '';
    if (count === 1 && value.one) return value.one;
    return value.other || '';
  }

  function interpolate(text, params) {
    params = params || {};
    return String(text).replace(/\{(\w+)\}/g, function (match, name) {
      return Object.prototype.hasOwnProperty.call(params, name) ? String(params[name]) : match;
    });
  }

  function t(key, params) {
    var value = lookup(key);
    return value === null ? key : interpolate(pick(value, null), params);
  }

  function js(key, fallback, params) {
    var value = lookup(key);
    if (value !== null) return interpolate(pick(value, null), params);
    var text = String(fallback == null ? '' : fallback);
    if (!params) return text;
    return interpolate(text, params);
  }

  function plural(key, count, params) {
    var value = lookup(key);
    if (value === null) return key;
    var merged = {};
    if (params) {
      for (var name in params) {
        if (Object.prototype.hasOwnProperty.call(params, name)) merged[name] = params[name];
      }
    }
    merged.count = count;
    merged.n = count;
    return interpolate(pick(value, count), merged);
  }

  function setLang(next) {
    if (SUPPORTED.indexOf(next) < 0) return false;
    try {
      localStorage.setItem(STORAGE_KEY, next);
    } catch (e) {}
    writeCookie(next);
    window.location.reload();
    return true;
  }

  function toggle() {
    return setLang(lang === 'en' ? 'id' : 'en');
  }

  function current() {
    return lang;
  }

  sync();

  return {
    t: t,
    js: js,
    plural: plural,
    setLang: setLang,
    toggle: toggle,
    current: current,
    supported: SUPPORTED.slice()
  };
})();
