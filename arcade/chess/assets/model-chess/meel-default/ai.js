/* reference build: MEeL-C₂H₅NO₂ [35da71a0ff862b10] */
import { DIFFICULTY_SETTINGS, EASY_SETTINGS, mateFromScore } from "./constants.js";

export const aiMethods = {
    pickEasy(moves) {
    if (moves.length === 0) return null;
    const rng = this.rng || Math.random;
    const scored = [];
    let bestScore = -Infinity;
    for (const move of moves) {
      const state = this.makeSearchMove(move);
      const score = -this.evalForTurn();
      this.unmakeSearchMove(state);
      scored.push({ move, score });
      if (score > bestScore) bestScore = score;
    }
    scored.sort((a, b) => b.score - a.score);
    const candidates = scored
      .filter((entry) => entry.score >= bestScore - EASY_SETTINGS.windowCp)
      .slice(0, EASY_SETTINGS.randomPool);
    if (candidates.length > 1 && rng() < EASY_SETTINGS.blunderRate) {
      const pool = candidates.slice(1);
      const index = Math.min(pool.length - 1, Math.floor(rng() * pool.length));
      return pool[index].move;
    }
    return scored[0].move;
  },
    getBestMove(color = this.turn) {
    const startedAt = Date.now();
    this.searchNodes = 0;
    this.searchAborted = false;
    const savedTurn = this.turn;
    const savedTrackZobrist = this.trackZobrist;
    const savedSearchRepetition = this.searchRepetition;
    const savedZobristHash = this.zobristHash;
    const savedSearchDeadline = this.searchDeadline;
    const savedSearchTT = this.searchTT;
    const savedSearchStats = this.searchStats;
    const savedKillers = this.searchKillers;
    const savedHistory = this.searchHistory;
    const savedCheckExtension = this.checkExtension;
    if (color !== this.turn) this.turn = color;
    this.zobristHash = this.computeZobristHash();
    this.trackZobrist = true;
    this.searchTT = new Map();
    this.searchKillers = [];
    this.searchHistory = new Map();
    this.searchStats = {
      ttHits: 0,
      ttStores: 0,
      nullCuts: 0,
      lmrReductions: 0,
      killerCuts: 0,
      pvsSearches: 0,
      pvsResearches: 0,
      checkExtensions: 0,
    };
    this.searchDeadline = 0;
    const rootHash = this.zobristHash;
    const rootGameCount = this.positionHistory
      ? this.positionHistory[this.getBoardHash()] || 1
      : 1;
    this.searchRepetition = this.buildSearchRepetition();
    this.searchRepetition.set(
      rootHash,
      Math.max(
        1,
        this.searchRepetition.get(rootHash) || 0,
        rootGameCount,
      ),
    );
    this.lastRootScore = null;
    try {
      const moves = this.generateMoves(this.turn);
      if (moves.length === 0) {
        this.lastSearchInfo = {
          level: this.aiDifficulty,
          depth: 0,
          nodes: 0,
          timeMs: Date.now() - startedAt,
          ttHits: 0,
          ttStores: 0,
          nullCuts: 0,
          lmrReductions: 0,
          killerCuts: 0,
          pvsSearches: 0,
          pvsResearches: 0,
          checkExtensions: 0,
          scoreCp: null,
          scoreMate: null,
        };
        return null;
      }
      const level = DIFFICULTY_SETTINGS[this.aiDifficulty]
        ? this.aiDifficulty
        : "hard";
      const settings = DIFFICULTY_SETTINGS[level];
      this.checkExtension = !!settings.checkExtension;
      if (level === "easy") {
        const move = this.pickEasy(moves);
        this.lastSearchInfo = {
          level: "easy",
          depth: 1,
          nodes: moves.length,
          timeMs: Date.now() - startedAt,
          ttHits: 0,
          ttStores: 0,
          nullCuts: 0,
          lmrReductions: 0,
          killerCuts: 0,
          pvsSearches: 0,
          pvsResearches: 0,
          checkExtensions: 0,
          scoreCp: null,
          scoreMate: null,
        };
        return move;
      }
      if (level === "medium") {
        this.orderMoves(moves);
        const { best, bestScore } = this.searchRoot(moves, settings.depth);
        this.lastRootScore = bestScore;
        this.lastSearchInfo = {
          level: "medium",
          depth: settings.depth,
          nodes: this.searchNodes,
          timeMs: Date.now() - startedAt,
          ttHits: this.searchStats.ttHits,
          ttStores: this.searchStats.ttStores,
          nullCuts: this.searchStats.nullCuts,
          lmrReductions: this.searchStats.lmrReductions,
          killerCuts: this.searchStats.killerCuts,
          pvsSearches: this.searchStats.pvsSearches,
          pvsResearches: this.searchStats.pvsResearches,
          checkExtensions: this.searchStats.checkExtensions,
          scoreCp: bestScore,
          scoreMate: mateFromScore(bestScore),
        };
        return best;
      }
      const move = this.searchIterative(moves, settings.depth, settings.timeCap);
      this.lastSearchInfo = {
        level,
        depth: this.lastCompletedDepth,
        nodes: this.searchNodes,
        timeMs: Date.now() - startedAt,
        ttHits: this.searchStats.ttHits,
        ttStores: this.searchStats.ttStores,
        nullCuts: this.searchStats.nullCuts,
        lmrReductions: this.searchStats.lmrReductions,
        killerCuts: this.searchStats.killerCuts,
        pvsSearches: this.searchStats.pvsSearches,
        pvsResearches: this.searchStats.pvsResearches,
        checkExtensions: this.searchStats.checkExtensions,
        scoreCp: this.lastRootScore,
        scoreMate: mateFromScore(this.lastRootScore),
      };
      return move;
    } finally {
      this.turn = savedTurn;
      this.trackZobrist = savedTrackZobrist;
      this.checkExtension = savedCheckExtension;
      this.searchRepetition = savedSearchRepetition;
      this.zobristHash = savedZobristHash;
      this.searchDeadline = savedSearchDeadline;
      this.searchTT = savedSearchTT;
      this.searchStats = savedSearchStats;
      this.searchKillers = savedKillers;
      this.searchHistory = savedHistory;
    }
  }
};
