/* reference build: MEeL-C4H9NO2 [c3482e52023068bd] */
import { sounds } from "./audio.js?v=20261223-15";
import { createRulesMethods } from "./engine/rules.js?v=20261223-15";
import { stateMethods } from "./engine/state.js?v=20261223-15";
import { evaluationMethods } from "./engine/evaluation.js?v=20261223-15";
import { searchMethods } from "./engine/search.js?v=20261223-15";
import { aiMethods } from "./engine/ai.js?v=20261223-15";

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

Object.assign(
  ChessGame.prototype,
  createRulesMethods(sounds),
  stateMethods,
  evaluationMethods,
  searchMethods,
  aiMethods,
);
