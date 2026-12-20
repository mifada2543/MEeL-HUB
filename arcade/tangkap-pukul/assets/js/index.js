/* reference build: MEeL-C₄H₉NO₂ [99d17dc4b946275c] */
import { ui } from './ui.js';
import { Game } from './game.js';
import { bindInput } from './input.js';
import { initAudio, setMuted as setAudioMuted } from './audio.js';
import * as storage from './storage.js';

const game = new Game(ui);

ui.init();
const savedMuted = storage.getMuted();
setAudioMuted(savedMuted);
ui.setMuted(savedMuted);
game.goToStart();

document.querySelectorAll('[data-difficulty]').forEach((button) => {
  button.addEventListener('click', () => game.setDifficulty(button.dataset.difficulty));
});
document.querySelectorAll('[data-duration]').forEach((button) => {
  button.addEventListener('click', () => game.setDuration(button.dataset.duration));
});

document.getElementById('btn-start').addEventListener('click', () => {
  initAudio();
  game.start();
});
document.getElementById('btn-again').addEventListener('click', () => game.start());
document.getElementById('btn-settings').addEventListener('click', () => game.goToStart());
document.getElementById('btn-pause').addEventListener('click', () => game.togglePause());
document.getElementById('btn-mute').addEventListener('click', () => game.toggleMute());
document.getElementById('btn-restart').addEventListener('click', () => game.start());

document.getElementById('btn-resume').addEventListener('click', () => game.togglePause());
document.getElementById('btn-pause-restart').addEventListener('click', () => game.start());
document.getElementById('btn-quit').addEventListener('click', () => game.goToStart());

bindInput({
  board: ui.board,
  onWhack: (index) => game.whack(index),
  onAction: (name) => game.action(name),
});

document.addEventListener('visibilitychange', () => {
  if (document.hidden && game.status === 'playing') game.togglePause();
});
