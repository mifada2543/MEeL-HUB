/* reference build: MEeL-C4H9NO2 [c3482e52023068bd] */
import { sounds } from "../../js/audio.js?v=20261224-2";
import { createRulesMethods } from "./rules.js?v=20261224-2";
import { stateMethods } from "./state.js?v=20261224-2";

export class ChessGame {
  constructor() {
    this.gameMode = "local";
    this.aiDifficulty = "easy";
    this.muteSounds = false;
    this.rng = Math.random;
    this.trackZobrist = false;
    this.searchRepetition = null;
    this.zobristHash = 0;
    this.searchNodes = 0;
    this.nodeLimit = 0;
    this.searchDeadline = 0;
    this.searchAborted = false;
    this.lastCompletedDepth = 0;
    this.lastSearchInfo = null;
    this.checkExtension = false;
    this.reset();
  }
}

Object.assign(ChessGame.prototype, createRulesMethods(sounds), stateMethods);

let aiPromise = null;

export function loadAi() {
  if (!aiPromise) {
    aiPromise = Promise.all([
      import("./evaluation.js?v=20261224-2"),
      import("./search.js?v=20261224-2"),
      import("./ai.js?v=20261224-2"),
    ])
      .then(([evaluation, search, ai]) => {
        Object.assign(
          ChessGame.prototype,
          evaluation.evaluationMethods,
          search.searchMethods,
          ai.aiMethods,
        );
      })
      .catch((error) => {
        aiPromise = null;
        throw error;
      });
  }
  return aiPromise;
}

ChessGame.prototype.loadAi = loadAi;
ChessGame.prototype.getBestMove = function getBestMove() {
  throw new Error("Engine AI belum dimuat. Panggil await game.loadAi() terlebih dahulu.");
};
