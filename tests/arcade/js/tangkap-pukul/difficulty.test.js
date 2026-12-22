/* reference build: MEeL-C₄H₉NO₂ [289d791e42585270] */
import test from 'node:test';
import assert from 'node:assert/strict';
import {
  lerp,
  getProgress,
  getSpawnInterval,
  getUpTime,
  getMaxConcurrent,
  getBurstChance,
} from '../../../../arcade/tangkap-pukul/assets/js/difficulty.js';
import { PRESETS } from '../../../../arcade/tangkap-pukul/assets/js/config.js';

test('lerp interpolasi linier', () => {
  assert.equal(lerp(100, 200, 0), 100);
  assert.equal(lerp(100, 200, 0.5), 150);
  assert.equal(lerp(100, 200, 1), 200);
});

test('getProgress clamp ke 0..1', () => {
  assert.equal(getProgress(-100, 1000), 0);
  assert.equal(getProgress(500, 1000), 0.5);
  assert.equal(getProgress(5000, 1000), 1);
});

test('spawn interval menyusut sesuai progres', () => {
  const p = PRESETS.standar;
  assert.equal(getSpawnInterval(0, p), p.spawnStart);
  assert.equal(getSpawnInterval(1, p), p.spawnEnd);
  assert.ok(getSpawnInterval(0.5, p) < p.spawnStart);
});

test('up time menyusut sesuai progres', () => {
  const p = PRESETS.tantangan;
  assert.equal(getUpTime(0, p), p.upStart);
  assert.equal(getUpTime(1, p), p.upEnd);
});

test('maksimal tikus bersamaan bertahap 1 -> 2 -> 3', () => {
  assert.equal(getMaxConcurrent(0), 1);
  assert.equal(getMaxConcurrent(0.09), 1);
  assert.equal(getMaxConcurrent(0.1), 2);
  assert.equal(getMaxConcurrent(0.44), 2);
  assert.equal(getMaxConcurrent(0.45), 3);
  assert.equal(getMaxConcurrent(1), 3);
});

test('peluang burst naik sesuai progres', () => {
  assert.equal(getBurstChance(0, PRESETS.standar), 0.18);
  assert.equal(getBurstChance(1, PRESETS.standar), 0.4);
  assert.ok(getBurstChance(0.5, PRESETS.tantangan) > getBurstChance(0.5, PRESETS.santai));
});
