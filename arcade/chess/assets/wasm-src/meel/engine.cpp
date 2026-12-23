// MEeL-Chess WASM search core (original implementation, inspired by standard chess engine techniques).
// Board encoding: 0 empty, 1 P, 2 N, 3 B, 4 R, 5 Q, 6 K, 7 p, 8 n, 9 b, 10 r, 11 q, 12 k.
#include <cstdint>
#include <cstring>
#include <cmath>
#include <algorithm>
#include <vector>
#include <chrono>
#include <emscripten/emscripten.h>

namespace {

constexpr int NONE = 0;
constexpr int WHITE = 0;
constexpr int BLACK = 1;
constexpr int INF = 32000;
constexpr int MATE = 30000;
constexpr int MATE_THRESHOLD = 29000;
constexpr int MAX_MOVES = 256;
constexpr int MAX_PLY = 96;
constexpr int TT_SIZE = 1 << 20;
constexpr int TT_MASK = TT_SIZE - 1;

const int PIECE_VALUES[13] = {0,100,320,330,500,900,20000,100,320,330,500,900,20000};

// Piece-square tables from white perspective (row 0 = rank 8, row 7 = rank 1).
const int PST[13][64] = {
  {0},
  { // P
    0,0,0,0,0,0,0,0,
    50,50,50,50,50,50,50,50,
    10,10,20,30,30,20,10,10,
    5,5,10,25,25,10,5,5,
    0,0,0,20,20,0,0,0,
    5,-5,-10,0,0,-10,-5,5,
    5,10,10,-20,-20,10,10,5,
    0,0,0,0,0,0,0,0
  },
  { // N
    -50,-40,-30,-30,-30,-30,-40,-50,
    -40,-20,0,0,0,0,-20,-40,
    -30,0,10,15,15,10,0,-30,
    -30,5,15,20,20,15,5,-30,
    -30,0,15,20,20,15,0,-30,
    -30,5,10,15,15,10,5,-30,
    -40,-20,0,5,5,0,-20,-40,
    -50,-40,-30,-30,-30,-30,-40,-50
  },
  { // B
    -20,-10,-10,-10,-10,-10,-10,-20,
    -10,0,0,0,0,0,0,-10,
    -10,0,5,10,10,5,0,-10,
    -10,5,5,10,10,5,5,-10,
    -10,0,10,10,10,10,0,-10,
    -10,10,10,10,10,10,10,-10,
    -10,5,0,0,0,0,5,-10,
    -20,-10,-10,-10,-10,-10,-10,-20
  },
  { // R
    0,0,0,0,0,0,0,0,
    5,10,10,10,10,10,10,5,
    -5,0,0,0,0,0,0,-5,
    -5,0,0,0,0,0,0,-5,
    -5,0,0,0,0,0,0,-5,
    -5,0,0,0,0,0,0,-5,
    -5,0,0,0,0,0,0,-5,
    0,0,0,5,5,0,0,0
  },
  { // Q
    -20,-10,-10,-5,-5,-10,-10,-20,
    -10,0,0,0,0,0,0,-10,
    -10,0,5,5,5,5,0,-10,
    -5,0,5,5,5,5,0,-5,
    0,0,5,5,5,5,0,-5,
    -10,5,5,5,5,5,0,-10,
    -10,0,5,0,0,0,0,-10,
    -20,-10,-10,-5,-5,-10,-10,-20
  },
  { // K
    -30,-40,-40,-50,-50,-40,-40,-30,
    -30,-40,-40,-50,-50,-40,-40,-30,
    -30,-40,-40,-50,-50,-40,-40,-30,
    -30,-40,-40,-50,-50,-40,-40,-30,
    -20,-30,-30,-40,-40,-30,-30,-20,
    -10,-20,-20,-20,-20,-20,-20,-10,
    20,20,0,0,0,0,20,20,
    20,30,10,0,0,10,30,20
  },
  {0},{0},{0},{0},{0},{0}
};

struct Move {
  uint8_t from, to, promo, flags;
};

struct Undo {
  int captured;
  int castling;
  int ep;
  int halfmove;
  int turn;
  uint64_t hash;
};

struct TTEntry {
  uint64_t key;
  int16_t score;
  int8_t depth;
  uint8_t flag;
  uint16_t move;
};

int board[64];
int sideToMove = WHITE;
int castlingRights = 0;
int epSquare = -1;
int halfmoveClock = 0;
uint64_t hashKey = 0;
int kingSquare[2] = {-1,-1};
int historyCount = 0;
int repetitionKeys[4096];

TTEntry tt[TT_SIZE];
int nodes = 0;
int64_t deadlineMs = 0;
bool aborted = false;
int maxDepth = 0;
int lastScore = 0;
int lastCompletedDepth = 0;
int lastBestMove = 0;
uint64_t seed = 0x123456789abcdefULL;

static inline int pieceColor(int p) { return p == 0 ? -1 : (p <= 6 ? WHITE : BLACK); }
static inline int pieceType(int p) { return p == 0 ? 0 : (p <= 6 ? p : p - 6); }
static inline int makePiece(int color, int type) { return color == WHITE ? type : type + 6; }
static inline uint64_t mix64(uint64_t x) {
  x ^= x >> 33; x *= 0xff51afd7ed558ccdULL;
  x ^= x >> 33; x *= 0xc4ceb9fe1a85ec53ULL;
  x ^= x >> 33; return x;
}
uint64_t zPiece[13][64], zSide, zCastle[16], zEp[65];

void initZobrist() {
  seed = 0x9e3779b97f4a7c15ULL;
  for (int p=1;p<=12;p++) for (int s=0;s<64;s++) { seed = mix64(seed + 0x9e3779b97f4a7c15ULL); zPiece[p][s]=seed; }
  seed = mix64(seed + 0x9e3779b97f4a7c15ULL); zSide = seed;
  for (int i=0;i<16;i++){ seed = mix64(seed + 0x9e3779b97f4a7c15ULL); zCastle[i]=seed; }
  for (int i=0;i<65;i++){ seed = mix64(seed + 0x9e3779b97f4a7c15ULL); zEp[i]=seed; }
}

uint64_t computeHash() {
  uint64_t h=0;
  for(int s=0;s<64;s++) if(board[s]) h ^= zPiece[board[s]][s];
  if(sideToMove==BLACK) h ^= zSide;
  h ^= zCastle[castlingRights];
  if(epSquare>=0) h ^= zEp[epSquare];
  return h;
}

static inline int fileOf(int s){return s&7;} static inline int rankOf(int s){return s>>3;}

bool isAttacked(int sq, int by) {
  int r=rankOf(sq), c=fileOf(sq);
  // pawns
  int pr = r + (by==WHITE ? 1 : -1);
  if(pr>=0 && pr<8) {
    int pc = c-1; if(pc>=0 && board[pr*8+pc]==makePiece(by,1)) return true;
    pc = c+1; if(pc<8 && board[pr*8+pc]==makePiece(by,1)) return true;
  }
  static const int nd[8][2]={{-2,-1},{-2,1},{-1,-2},{-1,2},{1,-2},{1,2},{2,-1},{2,1}};
  for(auto &d: nd){ int rr=r+d[0], cc=c+d[1]; if(rr>=0&&rr<8&&cc>=0&&cc<8&&board[rr*8+cc]==makePiece(by,2)) return true; }
  static const int kd[8][2]={{-1,-1},{-1,0},{-1,1},{0,-1},{0,1},{1,-1},{1,0},{1,1}};
  for(auto &d: kd){ int rr=r+d[0], cc=c+d[1]; if(rr>=0&&rr<8&&cc>=0&&cc<8&&board[rr*8+cc]==makePiece(by,6)) return true; }
  static const int rd[4][2]={{-1,0},{1,0},{0,-1},{0,1}};
  for(auto &d: rd){ int rr=r+d[0], cc=c+d[1]; while(rr>=0&&rr<8&&cc>=0&&cc<8){int p=board[rr*8+cc]; if(p){ if(pieceColor(p)==by && (pieceType(p)==4||pieceType(p)==5)) return true; break;} rr+=d[0]; cc+=d[1]; } }
  static const int bd[4][2]={{-1,-1},{-1,1},{1,-1},{1,1}};
  for(auto &d: bd){ int rr=r+d[0], cc=c+d[1]; while(rr>=0&&rr<8&&cc>=0&&cc<8){int p=board[rr*8+cc]; if(p){ if(pieceColor(p)==by && (pieceType(p)==3||pieceType(p)==5)) return true; break;} rr+=d[0]; cc+=d[1]; } }
  return false;
}

bool inCheck(int color){ int k=kingSquare[color]; return k>=0 && isAttacked(k, color^1); }

void generateMoves(Move* out, int& count, bool capturesOnly=false) {
  count=0;
  int us=sideToMove, them=us^1;
  for(int s=0;s<64;s++) {
    int p=board[s]; if(!p || pieceColor(p)!=us) continue;
    int r=rankOf(s), c=fileOf(s), t=pieceType(p);
    auto add=[&](int to, int promo=0, int flags=0){ if(capturesOnly && !promo && !board[to] && !(flags&2)) return; if(count<MAX_MOVES) out[count++]={(uint8_t)s,(uint8_t)to,(uint8_t)promo,(uint8_t)flags}; };
    if(t==1) {
      int dir=us==WHITE?-1:1, next=r+dir;
      if(next>=0&&next<8) {
        int to=next*8+c;
        if(!board[to]) {
          if(next==0||next==7){ add(to,2); add(to,3); add(to,4); add(to,5); }
          else { add(to); if(!capturesOnly && ((us==WHITE&&r==6)||(us==BLACK&&r==1))){ int to2=(r+2*dir)*8+c; if(!board[to2]) add(to2); } }
        }
        for(int dc: {-1,1}) {
          int cc=c+dc; if(cc<0||cc>7) continue; int to2=next*8+cc;
          if(board[to2] && pieceColor(board[to2])==them) { if(next==0||next==7){ add(to2,2); add(to2,3); add(to2,4); add(to2,5); } else add(to2); }
          else if(to2==epSquare && !board[to2]) add(to2,0,2);
        }
      }
    } else if(t==2) {
      static const int d[8][2]={{-2,-1},{-2,1},{-1,-2},{-1,2},{1,-2},{1,2},{2,-1},{2,1}};
      for(auto &dd:d){int rr=r+dd[0],cc=c+dd[1]; if(rr<0||rr>=8||cc<0||cc>=8) continue; int to=rr*8+cc; int q=board[to]; if(!q||pieceColor(q)==them) add(to);}
    } else if(t==3||t==4||t==5) {
      static const int dirs[8][2]={{-1,0},{1,0},{0,-1},{0,1},{-1,-1},{-1,1},{1,-1},{1,1}};
      int start = t==3?4:0, end=t==4?4:8;
      for(int i=start;i<end;i++){int dr=dirs[i][0],dc=dirs[i][1]; int rr=r+dr,cc=c+dc; while(rr>=0&&rr<8&&cc>=0&&cc<8){int to=rr*8+cc,q=board[to]; if(!q) add(to); else { if(pieceColor(q)==them) add(to); break;} rr+=dr; cc+=dc;}}
    } else if(t==6) {
      static const int d[8][2]={{-1,-1},{-1,0},{-1,1},{0,-1},{0,1},{1,-1},{1,0},{1,1}};
      for(auto &dd:d){int rr=r+dd[0],cc=c+dd[1]; if(rr<0||rr>=8||cc<0||cc>=8) continue; int to=rr*8+cc,q=board[to]; if(!q||pieceColor(q)==them) add(to);}
      if(!capturesOnly) {
        int home=us==WHITE?7:0;
        if(r==home && c==4) {
          if((us==WHITE&&(castlingRights&1)) || (us==BLACK&&(castlingRights&4))) {
            if(!board[home*8+5]&&!board[home*8+6]&&!isAttacked(home*8+4,them)&&!isAttacked(home*8+5,them)&&!isAttacked(home*8+6,them)) add(home*8+6,0,1);
          }
          if((us==WHITE&&(castlingRights&2)) || (us==BLACK&&(castlingRights&8))) {
            if(!board[home*8+3]&&!board[home*8+2]&&!board[home*8+1]&&!isAttacked(home*8+4,them)&&!isAttacked(home*8+3,them)&&!isAttacked(home*8+2,them)) add(home*8+2,0,1);
          }
        }
      }
    }
  }
}

bool makeMove(const Move& m, Undo& u) {
  int from=m.from, to=m.to;
  int p=board[from]; if(!p) return false;
  u.captured = board[to];
  u.castling=castlingRights; u.ep=epSquare; u.halfmove=halfmoveClock; u.turn=sideToMove; u.hash=hashKey;
  int us=sideToMove, them=us^1, t=pieceType(p);
  if(m.flags&2) { // en passant
    int capSq = rankOf(from)*8 + fileOf(to);
    u.captured = board[capSq];
    board[capSq]=0;
  }
  board[from]=0;
  int placed = m.promo ? makePiece(us,m.promo) : p;
  board[to]=placed;
  if(t==6) {
    kingSquare[us]=to;
    if(m.flags&1) { // castling
      int home=rankOf(from)*8;
      if(fileOf(to)==6) { board[home+5]=board[home+7]; board[home+7]=0; }
      else if(fileOf(to)==2) { board[home+3]=board[home+0]; board[home+0]=0; }
    }
  }
  // update castling rights
  auto clearRook=[&](int sq){ int r=rankOf(sq),c=fileOf(sq); if(r==7&&c==0) castlingRights&=~2; if(r==7&&c==7) castlingRights&=~1; if(r==0&&c==0) castlingRights&=~8; if(r==0&&c==7) castlingRights&=~4; };
  if(t==6) castlingRights &= us==WHITE ? ~3 : ~12;
  if(t==4) clearRook(from);
  if(u.captured && pieceType(u.captured)==4) clearRook(to);
  halfmoveClock = (t==1 || u.captured) ? 0 : halfmoveClock+1;
  epSquare = -1;
  if(t==1 && std::abs((int)to-(int)from)==16) {
    int between = (from+to)/2;
    // only set ep if an enemy pawn can capture
    int epc = fileOf(between);
    bool can=false;
    int rr=rankOf(between);
    for(int dc:{-1,1}){ int cc=epc+dc; if(cc>=0&&cc<8&&board[rr*8+cc]==makePiece(them,1)) { can=true; break; } }
    if(can) epSquare=between;
  }
  sideToMove=them;
  hashKey=computeHash();
  if(inCheck(us)) { // illegal: undo immediately
    // caller will check legality; do quick restore
    board[from]=p; board[to]=u.captured;
    if(m.flags&2) board[rankOf(from)*8+fileOf(to)] = u.captured;
    if(t==6) { kingSquare[us]=from; if(m.flags&1){ int home=rankOf(from)*8; if(fileOf(to)==6){board[home+7]=board[home+5];board[home+5]=0;} else if(fileOf(to)==2){board[home+0]=board[home+3];board[home+3]=0;} } }
    castlingRights=u.castling; epSquare=u.ep; halfmoveClock=u.halfmove; sideToMove=u.turn; hashKey=u.hash;
    return false;
  }
  if(historyCount < 4096) repetitionKeys[historyCount++] = (int)(hashKey & 0x7fffffff);
  return true;
}

void unmakeMove(const Move& m, const Undo& u) {
  int from=m.from, to=m.to;
  int us=u.turn, them=us^1;
  int p=board[to];
  if(m.promo) p=makePiece(us,1);
  board[from]=p;
  board[to]=u.captured;
  if(m.flags&2) board[rankOf(from)*8+fileOf(to)] = u.captured, board[to]=0;
  if(pieceType(p)==6) {
    kingSquare[us]=from;
    if(m.flags&1) { int home=rankOf(from)*8; if(fileOf(to)==6){board[home+7]=board[home+5];board[home+5]=0;} else if(fileOf(to)==2){board[home+0]=board[home+3];board[home+3]=0;} }
  }
  castlingRights=u.castling; epSquare=u.ep; halfmoveClock=u.halfmove; sideToMove=us; hashKey=u.hash;
  if(historyCount > 0) historyCount--;
}

bool isInsufficientMaterial() {
  int minors=0, bishops[2]={0,0}, knight=0;
  for(int s=0;s<64;s++){ int p=board[s]; if(!p||pieceType(p)==6) continue; int t=pieceType(p); if(t==1||t==4||t==5) return false; if(t==2){minors++; knight++;} else if(t==3){minors++; bishops[pieceColor(p)]++;} }
  if(minors<=1) return true;
  if(minors==2 && knight==0 && bishops[0]==1 && bishops[1]==1) return false; // opposite bishops: not insufficient generally
  if(minors==2 && knight==0) return true;
  return false;
}

int evaluate() {
  // Symmetric evaluation: all terms computed white-positive, with side-to-move tempo added only in evalForTurn.
  int score=0;
  int phaseUnits=0;
  int bishopCount[2]={0,0};
  int pawnFiles[2][8]={{0}};
  int pawnRanks[2][8]={{0}};
  int pawns[2][64]={};
  for(int s=0;s<64;s++) {
    int p=board[s]; if(!p) continue; int c=pieceColor(p), t=pieceType(p);
    int rr=rankOf(s), cc=fileOf(s);
    int pr = c==WHITE ? rr : 7-rr;
    int idx = pr*8+cc;
    int pst = PST[t][idx];
    int val = PIECE_VALUES[p] + pst;
    score += c==WHITE ? val : -val;
    if(t==2||t==3) phaseUnits+=1; else if(t==4) phaseUnits+=2; else if(t==5) phaseUnits+=4;
    if(t==3) bishopCount[c]++;
    if(t==1) { pawnFiles[c][cc]++; pawnRanks[c][pr]++; pawns[c][rr*8+cc]=1; }
  }
  int phase=std::min(24,phaseUnits);
  // bishop pair
  if(bishopCount[WHITE]>=2) score+=30; if(bishopCount[BLACK]>=2) score-=30;
  // pawn structure
  for(int c=0;c<2;c++) {
    int sign=c==WHITE?1:-1;
    for(int f=0;f<8;f++) if(pawnFiles[c][f]>1) score -= sign*(pawnFiles[c][f]-1)*12;
    for(int s=0;s<64;s++) if(pawns[c][s]) {
      int r=rankOf(s), f=fileOf(s);
      bool isolated=true, connected=false;
      for(int dc:{-1,1}){int ff=f+dc;if(ff<0||ff>7)continue; for(int rr=0;rr<8;rr++){int q=board[rr*8+ff]; if(q==makePiece(c,1)){isolated=false; if(std::abs(rr-r)<=1) connected=true;}}}
      if(isolated) score -= sign*10;
      if(connected) score += sign*6;
      bool passed=true;
      int dir=c==WHITE?-1:1;
      for(int rr=r+dir; rr>=0&&rr<8; rr+=dir) for(int dc:{-1,0,1}){int ff=f+dc;if(ff<0||ff>7)continue; if(board[rr*8+ff]==makePiece(c^1,1)) passed=false;}
      if(passed){ int progress=c==WHITE?std::max(0,6-r):std::max(0,r-1); score += sign*(14+progress*10); }
    }
  }
  // mobility
  int mobW=0,mobB=0;
  for(int s=0;s<64;s++){ int p=board[s]; if(!p) continue; int c=pieceColor(p),t=pieceType(p); if(t!=2&&t!=3&&t!=4&&t!=5) continue; int m=0;
    if(t==2){static const int d[8][2]={{-2,-1},{-2,1},{-1,-2},{-1,2},{1,-2},{1,2},{2,-1},{2,1}}; for(auto &dd:d){int rr=rankOf(s)+dd[0],cc=fileOf(s)+dd[1]; if(rr>=0&&rr<8&&cc>=0&&cc<8){int q=board[rr*8+cc]; if(!q||pieceColor(q)!=c) m++;}}}
    else { static const int dirs[8][2]={{-1,0},{1,0},{0,-1},{0,1},{-1,-1},{-1,1},{1,-1},{1,1}}; int st=t==3?4:0, en=t==4?4:8; for(int i=st;i<en;i++){int dr=dirs[i][0],dc=dirs[i][1]; int rr=rankOf(s)+dr,cc=fileOf(s)+dc; while(rr>=0&&rr<8&&cc>=0&&cc<8){int q=board[rr*8+cc]; if(q&&pieceColor(q)==c) break; m++; if(q) break; rr+=dr; cc+=dc;}} }
    int w = t==2?3:t==3?3:t==4?2:1; if(c==WHITE) mobW+=m*w; else mobB+=m*w;
  }
  score += mobW-mobB;
  // king safety
  for(int c=0;c<2;c++){ int k=kingSquare[c]; if(k<0) continue; int sign=c==WHITE?1:-1; int dir=c==WHITE?-1:1; int r=rankOf(k),f=fileOf(k); int ks=0; for(int dc:{-1,0,1}){int ff=f+dc; if(ff<0||ff>7) continue; int shield=0; for(int step=1;step<=2;step++){int rr=r+dir*step; if(rr<0||rr>7)continue; int p=board[rr*8+ff]; if(p==makePiece(c,1)){shield=step==1?12:6;break;}} ks += shield?shield:-12; } score += sign*((ks*phase)/24); }
  // rook open files
  for(int s=0;s<64;s++){int p=board[s]; if(!p||pieceType(p)!=4) continue; int c=pieceColor(p),f=fileOf(s); bool own=false,enemy=false; for(int r=0;r<8;r++){int q=board[r*8+f]; if(q==makePiece(c,1)) own=true; else if(q==makePiece(c^1,1)) enemy=true;} int v=(!own&&!enemy)?15:(!own?8:0); score += c==WHITE?v:-v; }
  return score;
}

static inline int evalForTurn() { int s=evaluate(); if(sideToMove==WHITE) s+=8; else s-=8; return sideToMove==WHITE ? s : -s; }

int see(const Move& m) {
  int from=m.from, to=m.to;
  int attacker=board[from], victim=(m.flags&2)?makePiece(sideToMove^1,1):board[to];
  if(!victim) return 0;
  int gain[32]; int d=0; gain[0]=PIECE_VALUES[victim];
  int savedBoard[64]; std::memcpy(savedBoard,board,sizeof(board));
  int savedSide=sideToMove;
  board[to]=m.promo?makePiece(sideToMove,m.promo):attacker; board[from]=0;
  if(m.flags&2) board[rankOf(from)*8+fileOf(to)]=0;
  int side=sideToMove^1;
  while(d<24) {
    Move moves[MAX_MOVES]; int count=0;
    // generate only captures to target by side (simple pseudo)
    for(int s=0;s<64;s++){ int p=board[s]; if(!p||pieceColor(p)!=side) continue; int t=pieceType(p); int r=rankOf(s),c=fileOf(s);
      bool hit=false;
      if(t==1){ int dir=side==WHITE?-1:1; if(r+dir==rankOf(to) && std::abs(c-fileOf(to))==1) hit=true; }
      else if(t==2){static const int dd[8][2]={{-2,-1},{-2,1},{-1,-2},{-1,2},{1,-2},{1,2},{2,-1},{2,1}}; for(auto &x:dd) if(r+x[0]==rankOf(to)&&c+x[1]==fileOf(to)) hit=true;}
      else if(t==3||t==4||t==5){ static const int dirs[8][2]={{-1,0},{1,0},{0,-1},{0,1},{-1,-1},{-1,1},{1,-1},{1,1}}; int st=t==3?4:0,en=t==4?4:8; for(int i=st;i<en;i++){int dr=dirs[i][0],dc=dirs[i][1]; int rr=r+dr,cc=c+dc; while(rr>=0&&rr<8&&cc>=0&&cc<8){if(rr==rankOf(to)&&cc==fileOf(to)){hit=true;break;} if(board[rr*8+cc]) break; rr+=dr; cc+=dc;} if(hit)break;} }
      else if(t==6){ if(std::abs(r-rankOf(to))<=1&&std::abs(c-fileOf(to))<=1) hit=true; }
      if(hit) moves[count++]={(uint8_t)s,(uint8_t)to,0,0};
    }
    if(count==0) break;
    // choose least valuable attacker
    int best=0,bv=99999; for(int i=0;i<count;i++){int v=PIECE_VALUES[board[moves[i].from]]; if(v<bv){bv=v;best=i;}}
    int p=board[moves[best].from]; int captured=board[to];
    board[to]=p; board[moves[best].from]=0;
    d++; gain[d]=PIECE_VALUES[captured]-gain[d-1];
    side^=1;
  }
  while(d>0){ gain[d-1] = -std::max(-gain[d-1], gain[d]); d--; }
  std::memcpy(board,savedBoard,sizeof(board)); sideToMove=savedSide;
  return gain[0];
}

void orderMoves(Move* moves, int count, int ttMove) {
  int scores[MAX_MOVES];
  for(int i=0;i<count;i++) {
    int s=0; Move &m=moves[i];
    if((int(m.from)<<8|m.to|(m.promo<<16))==ttMove) s=10000000;
    else if(m.promo) s=900000 + PIECE_VALUES[m.promo];
    else {
      int victim = (m.flags&2)?makePiece(sideToMove^1,1):board[m.to];
      if(victim) { int ex=see(m); s = ex>=0 ? 200000+ex : 50000+ex; s += PIECE_VALUES[victim]*16 - PIECE_VALUES[board[m.from]]; }
    }
    scores[i]=s;
  }
  for(int i=1;i<count;i++){ int j=i; Move mv=moves[i]; int sc=scores[i]; while(j>0&&scores[j-1]<sc){moves[j]=moves[j-1];scores[j]=scores[j-1];j--;} moves[j]=mv; scores[j]=sc; }
}

int quiescence(int alpha,int beta,int ply,int qdepth) {
  if(deadlineMs && (nodes&1023)==0 && std::chrono::duration_cast<std::chrono::milliseconds>(std::chrono::steady_clock::now().time_since_epoch()).count()>=deadlineMs){aborted=true;return 0;}
  nodes++;
  if(halfmoveClock>=100) return 0;
  if(isInsufficientMaterial()) return 0;
  bool inChk=inCheck(sideToMove);
  if(inChk) {
    Move moves[MAX_MOVES]; int count=0; generateMoves(moves,count,false);
    int legalCount=0;
    for(int i=0;i<count;i++){ Undo u; if(!makeMove(moves[i],u)) continue; legalCount++; unmakeMove(moves[i],u); }
    if(legalCount==0) return -MATE+ply;
  }
  int stand=evalForTurn();
  if(!inChk) {
    if(stand>=beta) return beta;
    if(stand>alpha) alpha=stand;
    if(qdepth>=4) return alpha;
  }
  Move moves[MAX_MOVES]; int count=0; generateMoves(moves,count,!inChk);
  orderMoves(moves,count,0);
  int best=inChk ? -INF : alpha;
  int legal=0;
  for(int i=0;i<count;i++) {
    Undo u; if(!makeMove(moves[i],u)) continue;
    legal++;
    int score=-quiescence(-beta,-alpha,ply+1,qdepth+1);
    unmakeMove(moves[i],u);
    if(aborted) return 0;
    if(score>best) best=score;
    if(best>alpha) alpha=best;
    if(alpha>=beta) return beta;
  }
  if(inChk && legal==0) return -MATE+ply;
  return best==-INF?alpha:best;
}

int search(int depth,int alpha,int beta,int ply,bool allowNull=true,int extensions=0) {
  if(deadlineMs && (nodes&1023)==0 && std::chrono::duration_cast<std::chrono::milliseconds>(std::chrono::steady_clock::now().time_since_epoch()).count()>=deadlineMs){aborted=true;return 0;}
  nodes++;
  if(halfmoveClock>=100) return 0;
  if(isInsufficientMaterial()) return 0;
  if(ply>=MAX_PLY-4) return evalForTurn();
  // repetition in search
  int reps=0; int hk=(int)(hashKey & 0x7fffffff); for(int i=0;i<historyCount;i++) if(repetitionKeys[i]==hk) reps++; if(reps>=2) return 0;
  if(depth<=0) return quiescence(alpha,beta,ply,0);
  int origAlpha=alpha;
  TTEntry &e=tt[hashKey&TT_MASK];
  int ttMove=0;
  if(e.key==hashKey) {
    ttMove=e.move;
    if(e.depth>=depth) {
      int sc=e.score;
      if(sc>MATE_THRESHOLD) sc-=ply; else if(sc<-MATE_THRESHOLD) sc+=ply;
      if(e.flag==0) return sc;
      if(e.flag==1 && sc>=beta) return sc;
      if(e.flag==2 && sc<=alpha) return sc;
    }
  }
  bool inChk=inCheck(sideToMove);
  int ext = 0;
  if(inChk && extensions<4) { ext=1; }
  if(allowNull && depth>=3 && !inChk && beta<MATE_THRESHOLD && beta>-MATE_THRESHOLD) {
    int savedSide=sideToMove; int savedEp=epSquare; int savedHalf=halfmoveClock; uint64_t savedHash=hashKey;
    sideToMove^=1; epSquare=-1; halfmoveClock++;
    hashKey=computeHash();
    int R = depth>=6?3:2;
    int sc=-search(depth-1-R,-beta,-beta+1,ply+1,false,extensions);
    sideToMove=savedSide; epSquare=savedEp; halfmoveClock=savedHalf; hashKey=savedHash;
    if(aborted) return 0;
    if(sc>=beta && std::abs(sc)<MATE_THRESHOLD) return beta;
  }
  Move moves[MAX_MOVES]; int count=0; generateMoves(moves,count,false);
  orderMoves(moves,count,ttMove);
  int best=-INF, bestMove=0, legal=0, moveIndex=0;
  for(int i=0;i<count;i++) {
    Undo u; if(!makeMove(moves[i],u)) continue;
    legal++;
    bool isCap = u.captured || (moves[i].flags&2);
    bool isQuiet = !isCap && !moves[i].promo && !(moves[i].flags&1);
    int reduction = (depth>=3 && moveIndex>=4 && isQuiet && !inChk) ? (depth>=6?2:1) : 0;
    moveIndex++;
    int score;
    if(moveIndex==1) score=-search(depth-1-reduction+ext,-beta,-alpha,ply+1,true,extensions+ext);
    else {
      score=-search(depth-1-reduction+ext,-alpha-1,-alpha,ply+1,true,extensions+ext);
      if(score>alpha && reduction) score=-search(depth-1+ext,-alpha-1,-alpha,ply+1,true,extensions+ext);
      if(score>alpha && score<beta) score=-search(depth-1+ext,-beta,-alpha,ply+1,true,extensions+ext);
    }
    unmakeMove(moves[i],u);
    if(aborted) return 0;
    if(score>best){best=score;bestMove=(moves[i].from<<8)|moves[i].to|(moves[i].promo<<16);}
    if(score>alpha) alpha=score;
    if(alpha>=beta) break;
  }
  if(legal==0) return inChk ? -MATE+ply : 0;
  int storeScore=best;
  if(storeScore>MATE_THRESHOLD) storeScore+=ply; else if(storeScore<-MATE_THRESHOLD) storeScore-=ply;
  uint8_t flag = best<=origAlpha?2:(best>=beta?1:0);
  if(e.key!=hashKey || e.depth<=depth) { e.key=hashKey; e.score=(int16_t)std::max(-30000,std::min(30000,storeScore)); e.depth=(int8_t)depth; e.flag=flag; e.move=(uint16_t)bestMove; }
  return best;
}

int searchRoot(int depth,int alpha,int beta,int& outBest) {
  Move moves[MAX_MOVES]; int count=0; generateMoves(moves,count,false);
  TTEntry &e=tt[hashKey&TT_MASK]; int ttMove=(e.key==hashKey)?e.move:0;
  orderMoves(moves,count,ttMove);
  int best=-INF, bestMove=0, legal=0;
  for(int i=0;i<count;i++) {
    Undo u; if(!makeMove(moves[i],u)) continue;
    legal++;
    int score;
    if(legal==1) score=-search(depth-1,-beta,-alpha,1,true,0);
    else {
      score=-search(depth-1,-alpha-1,-alpha,1,true,0);
      if(score>alpha && score<beta) score=-search(depth-1,-beta,-alpha,1,true,0);
    }
    unmakeMove(moves[i],u);
    if(aborted) break;
    if(score>best){best=score;bestMove=(moves[i].from<<8)|moves[i].to|(moves[i].promo<<16);}
    if(score>alpha) alpha=score;
    if(alpha>=beta) break;
  }
  if(legal==0) return inCheck(sideToMove)?-MATE:0;
  outBest=bestMove;
  int storeScore=best; if(storeScore>MATE_THRESHOLD) storeScore+=0; // root ply 0
  tt[hashKey&TT_MASK]={hashKey,(int16_t)std::max(-30000,std::min(30000,storeScore)),(int8_t)depth,(uint8_t)(best<=alpha?2:0),(uint16_t)bestMove};
  return best;
}

int searchIterative(int depthLimit, int timeMs) {
  aborted=false; nodes=0; lastCompletedDepth=0; lastScore=0; lastBestMove=0;
  deadlineMs = timeMs>0 ? std::chrono::duration_cast<std::chrono::milliseconds>(std::chrono::steady_clock::now().time_since_epoch()).count()+timeMs : 0;
  Move moves[MAX_MOVES]; int count=0; generateMoves(moves,count,false);
  if(count==0) return 0;
  int best=0;
  for(int d=1; d<=depthLimit; d++) {
    historyCount=1;
    repetitionKeys[0]=(int)(hashKey & 0x7fffffff);
    int alpha=-INF,beta=INF;
    int out=0;
    int sc=searchRoot(d,alpha,beta,out);
    if(aborted) break;
    lastCompletedDepth=d; lastScore=sc; lastBestMove=out; best=out;
    if(std::abs(sc)>=MATE_THRESHOLD) break;
  }
  return best;
}

} // namespace

extern "C" {

EMSCRIPTEN_KEEPALIVE
void meel_init() {
  initZobrist();
  std::memset(tt,0,sizeof(tt));
}

// FEN parser: supports full FEN. Returns 1 on success.
EMSCRIPTEN_KEEPALIVE
int meel_set_fen(const char* fen) {
  std::memset(board,0,sizeof(board));
  kingSquare[0]=kingSquare[1]=-1;
  castlingRights=0; epSquare=-1; halfmoveClock=0; historyCount=0;
  int idx=0; const char* p=fen;
  while(*p && *p!=' ' && idx<64) {
    char ch=*p++;
    if(ch=='/') continue;
    if(ch>='1'&&ch<='8'){ idx += ch-'0'; continue; }
    int color = (ch>='A'&&ch<='Z')?WHITE:BLACK;
    char lo = (ch>='A'&&ch<='Z')?ch:(char)(ch-32);
    int type=0;
    if(lo=='P')type=1; else if(lo=='N')type=2; else if(lo=='B')type=3; else if(lo=='R')type=4; else if(lo=='Q')type=5; else if(lo=='K')type=6; else return 0;
    int piece=makePiece(color,type);
    board[idx]=piece;
    if(type==6) kingSquare[color]=idx;
    idx++;
  }
  if(kingSquare[0]<0||kingSquare[1]<0) return 0;
  while(*p==' ') p++;
  if(*p=='b') sideToMove=BLACK; else sideToMove=WHITE;
  while(*p && *p!=' ') p++;
  while(*p==' ') p++;
  while(*p && *p!=' ') {
    char ch=*p++;
    if(ch=='K') castlingRights|=1;
    else if(ch=='Q') castlingRights|=2;
    else if(ch=='k') castlingRights|=4;
    else if(ch=='q') castlingRights|=8;
  }
  while(*p==' ') p++;
  if(*p && *p!='-') { char f=*p++; char r=*p++; epSquare=(8-(r-'0'))*8 + (f-'a'); }
  while(*p && *p!=' ') p++;
  while(*p==' ') p++;
  halfmoveClock=0; while(*p>='0'&&*p<='9'){halfmoveClock=halfmoveClock*10+(*p-'0');p++;}
  hashKey=computeHash();
  return 1;
}

EMSCRIPTEN_KEEPALIVE
int meel_search(int depth, int timeMs) {
  return searchIterative(depth, timeMs);
}

// Search with a full position-history hash list supplied by JS (oldest..newest).
EMSCRIPTEN_KEEPALIVE
int meel_search_with_history(int depth, int timeMs, const uint64_t* keys, int count) {
  historyCount = 0;
  if (keys && count > 0) {
    int start = count > 4096 ? count - 4096 : 0;
    for (int i = start; i < count && historyCount < 4096; i++) repetitionKeys[historyCount++] = (int)(keys[i] & 0x7fffffff);
  }
  return searchIterative(depth, timeMs);
}

EMSCRIPTEN_KEEPALIVE
int meel_last_depth() { return lastCompletedDepth; }
EMSCRIPTEN_KEEPALIVE
int meel_last_score() { return lastScore; }
EMSCRIPTEN_KEEPALIVE
int meel_nodes() { return nodes; }
EMSCRIPTEN_KEEPALIVE
int meel_eval() { return evaluate(); }
EMSCRIPTEN_KEEPALIVE
void meel_free() {}

}
