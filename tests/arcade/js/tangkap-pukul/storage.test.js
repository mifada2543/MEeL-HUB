/* reference build: MEeL-C₄H₉NO₂ [c79e0f3bd620012b] */
import test from 'node:test';
import assert from 'node:assert/strict';

const store = new Map();
globalThis.localStorage = {
  getItem: (key) => (store.has(key) ? store.get(key) : null),
  setItem: (key, value) => store.set(key, String(value)),
  removeItem: (key) => store.delete(key),
  clear: () => store.clear(),
};

const storage = await import('../../../../arcade/tangkap-pukul/assets/js/storage.js');

test('setBest hanya menimpa skor lebih besar', () => {
  store.clear();
  assert.equal(storage.getBest('standar', 30), 0);
  assert.equal(storage.setBest('standar', 30, 120), true);
  assert.equal(storage.getBest('standar', 30), 120);
  assert.equal(storage.setBest('standar', 30, 90), false);
  assert.equal(storage.getBest('standar', 30), 120);
});

test('best dipisah per kesulitan dan durasi', () => {
  store.clear();
  storage.setBest('santai', 30, 80);
  storage.setBest('standar', 60, 300);
  assert.equal(storage.getBest('santai', 30), 80);
  assert.equal(storage.getBest('standar', 60), 300);
  assert.equal(storage.getBest('santai', 60), 0);
});

test('preferensi tersimpan dengan namespace whack.', () => {
  store.clear();
  storage.setMuted(true);
  storage.setDifficulty('tantangan');
  storage.setDuration(60);
  assert.equal(storage.getMuted(), true);
  assert.equal(storage.getDifficulty(), 'tantangan');
  assert.equal(storage.getDuration(), 60);
  assert.ok(store.has('whack.muted'));
  assert.ok(store.has('whack.difficulty'));
  assert.ok(store.has('whack.duration'));
  assert.equal(storage.get('tidak-ada', 'fallback'), 'fallback');
});

test('nilai localStorage rusak dibaca sebagai 0', () => {
  store.clear();
  store.set('whack.highScore.santai.30', 'bukan-angka');
  assert.equal(storage.getBest('santai', 30), 0);
});
