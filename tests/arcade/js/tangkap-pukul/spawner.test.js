/* reference build: MEeL-C₄H₉NO₂ [ad8ffae442e0476e] */
import test from 'node:test';
import assert from 'node:assert/strict';
import {
  pickHole,
  pickCornerHole,
  pickType,
  makeMole,
  getSpawnCount,
} from '../../../../arcade/tangkap-pukul/assets/js/spawner.js';
import { PRESETS } from '../../../../arcade/tangkap-pukul/assets/js/config.js';

const occupied = { type: 'biasa', state: 'up' };

test('pickHole skip lubang aktif dan lubang terakhir', () => {
  const holes = Array(9).fill(null);
  holes[0] = occupied;
  for (let i = 0; i < 50; i += 1) {
    const index = pickHole(holes, 1);
    assert.ok(index >= 0 && index <= 8);
    assert.notEqual(index, 0, 'lubang aktif tidak boleh dipilih');
    assert.notEqual(index, 1, 'lubang terakhir tidak boleh dipilih');
  }
  assert.ok([1, 2, 3, 4, 5, 6, 7, 8].includes(pickHole(holes, -1)));
});

test('pickHole return -1 bila tidak ada kandidat', () => {
  const holes = Array(9).fill(occupied);
  assert.equal(pickHole(holes, -1), -1);
});

test('pickCornerHole hanya memilih sudut', () => {
  const holes = Array(9).fill(null);
  const corners = [0, 2, 6, 8];
  for (let i = 0; i < 20; i += 1) {
    assert.ok(corners.includes(pickCornerHole(holes)));
  }
  holes[0] = occupied;
  holes[2] = occupied;
  holes[6] = occupied;
  holes[8] = occupied;
  assert.equal(pickCornerHole(holes), -1);
});

test('pickType memprioritaskan emas', () => {
  assert.equal(pickType(20000, PRESETS.tantangan, true), 'emas');
});

test('pickType tidak memunculkan bom sebelum ambang waktu', () => {
  assert.equal(pickType(1000, PRESETS.standar, false), 'biasa');
});

test('pickType memunculkan bom sesuai probabilitas', () => {
  const originalRandom = Math.random;
  Math.random = () => 0.01;
  try {
    assert.equal(pickType(9000, PRESETS.standar, false), 'bom');
    Math.random = () => 0.99;
    assert.equal(pickType(9000, PRESETS.standar, false), 'biasa');
    assert.equal(pickType(9000, PRESETS.santai, false), 'biasa');
  } finally {
    Math.random = originalRandom;
  }
});

test('spawn count = 1 jika batas konkuren masih 1', () => {
  const originalRandom = Math.random;
  Math.random = () => 0;
  try {
    assert.equal(getSpawnCount(0, PRESETS.tantangan, 1), 1);
  } finally {
    Math.random = originalRandom;
  }
});

test('burst menghasilkan 2 tikus, sesekali 3 jika izin', () => {
  const originalRandom = Math.random;
  try {
    Math.random = () => 0.99;
    assert.equal(getSpawnCount(0.5, PRESETS.standar, 3), 1);
    Math.random = () => 0.01;
    assert.equal(getSpawnCount(0.5, PRESETS.standar, 3), 3);
    assert.equal(getSpawnCount(0.5, PRESETS.standar, 2), 2);
    Math.random = () => 0.4;
    assert.equal(getSpawnCount(0.5, PRESETS.tantangan, 3), 2);
  } finally {
    Math.random = originalRandom;
  }
});

test('makeMole membentuk state awal yang benar', () => {
  const mole = makeMole('emas', 1200);
  assert.deepEqual(mole, {
    type: 'emas',
    state: 'up',
    remainingUp: 1200,
    hitRemaining: 0,
    whacked: false,
  });
});
