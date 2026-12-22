/* reference build: MEeL-C₄H₉NO₂ [e2aa6ae4f15364ad] */
import test from 'node:test';
import assert from 'node:assert/strict';
import {
  getMultiplier,
  pointsFor,
  clampScore,
  getAccuracy,
  precisionBonus,
} from '../../../../arcade/tangkap-pukul/assets/js/scoring.js';

test('multiplier naik tiap 3 pukulan dan maksimal 5', () => {
  assert.equal(getMultiplier(0), 1);
  assert.equal(getMultiplier(2), 1);
  assert.equal(getMultiplier(3), 1.5);
  assert.equal(getMultiplier(6), 2);
  assert.equal(getMultiplier(24), 5);
  assert.equal(getMultiplier(100), 5);
});

test('poin sesuai jenis tikus dan dibulatkan', () => {
  assert.equal(pointsFor('biasa', 1), 10);
  assert.equal(pointsFor('emas', 2), 60);
  assert.equal(pointsFor('bom', 1), -20);
  assert.equal(pointsFor('biasa', 1.5), 15);
  assert.equal(pointsFor('emas', 1.5), 45);
});

test('skor tidak boleh negatif', () => {
  assert.equal(clampScore(120 - 20), 100);
  assert.equal(clampScore(10 - 20), 0);
});

test('akurasi aman saat tidak ada target', () => {
  assert.equal(getAccuracy({ hits: 0, hittable: 0 }), 0);
  assert.equal(getAccuracy({ hits: 3, hittable: 4 }), 0.75);
});

test('bonus presisi hanya untuk ronde bersih', () => {
  const clean = { misses: 0, bombsHit: 0, hits: 5, hittable: 10 };
  assert.equal(precisionBonus(clean), 100);
  assert.equal(precisionBonus({ ...clean, misses: 1 }), 0);
  assert.equal(precisionBonus({ ...clean, bombsHit: 1 }), 0);
  assert.equal(precisionBonus({ ...clean, hits: 4 }), 0);
  assert.equal(precisionBonus({ misses: 0, bombsHit: 0, hits: 0, hittable: 0 }), 0);
});
