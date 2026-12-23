# 🎮 Games & Controls

This page lists the 10 games provided by the Arcade extension and their
controls. The same data drives the hub page (`arcade/index.php`) for search,
category filtering, sorting, favorites, and the detail modal.

## Game List

| # | Game | Folder | Type | Players | Controls |
|---|---|---|---|---|---|
| 1 | Miku & Teto Run | `arcade/dino/` | Static | 1 | Up Arrow (↑) jump, Down Arrow (↓) duck |
| 2 | Chess | `arcade/chess/` | PHP + DB | 2 | Mouse/touch (click or drag piece), keyboard arrows + Enter/Space |
| 3 | Snake | `arcade/snake/` | Static | 1 | Arrow keys & WASD |
| 4 | 2048 | `arcade/2048/` | Static | 1 | Arrow keys, WASD, swipe |
| 5 | Tetris | `arcade/tetris/` | Static | 1 | Arrow keys & WASD |
| 6 | Breakout | `arcade/breakout/` | Static | 1 | Mouse, touch, arrow keys |
| 7 | Simon Says | `arcade/simon-says/` | Static | 1 | Click, tap, keys 1–4 |
| 8 | Ludo | `arcade/ludo/` | Static | 2–4 | Mouse, tap, dice |
| 9 | MEeL!Mania | `arcade/rhythm/` | PHP + DB | 1 | A, S, K, L keys & touch |
| 10 | Tangkap Pukul | `arcade/tangkap-pukul/` | Static | 1 | Mouse, tap, keys 1–9 |

## Per-Game Notes

- **Miku & Teto Run** (`arcade/dino/`) — endless runner in the Chrome Dino
  style; jump over obstacles or duck under them. The folder name stays `dino/`.
- **Chess** (`arcade/chess/`) — real-time LAN multiplayer chess with 5 AI levels
  (Easy/Medium/Hard/Expert/Extreme-Berbahaya), Friend-vs-Friend,
  Player-vs-Computer, and LAN modes. The board supports drag-and-drop,
  click-to-move, and keyboard navigation.
  Model documentation: [MEeL-Chess Model](chess-ai.md).
  AI strength benchmark: [AI Elo Benchmark](benchmark.md).
- **Snake** (`arcade/snake/`) — classic grid snake.
- **2048** (`arcade/2048/`) — merge numbered tiles until you reach 2048.
- **Tetris** (`arcade/tetris/`) — classic tetromino with rotation and drop.
- **Breakout** (`arcade/breakout/`) — bounce the ball to break every brick.
- **Simon Says** (`arcade/simon-says/`) — color-sequence memory game; keys 1–4
  map to the four pads.
- **Ludo** (`arcade/ludo/`) — dice board game for 2–4 players or against bots.
- **MEeL!Mania** (`arcade/rhythm/`) — 4-lane rhythm game in the osu!mania style
  with tap and hold notes, built-in songs, and user-uploaded songs.
- **Tangkap Pukul** (`arcade/tangkap-pukul/`) — 9-hole whack-a-mole with
  regular/gold/bomb moles; keys 1–9 map to the holes.

## Arcade Hub

The `/arcade` page (alias `/arcade/beranda`) provides:

- title/developer search, category filter, and sorting (newest year, oldest
  year, name A–Z, highest rating);
- a "Favorites Only" filter — favorite state is stored in the browser's
  `localStorage` under the key `arcade_games`;
- a detail modal with each game's category, year, controls, player count,
  rating, and description.

The controls above are summarized from the `$games` metadata in
`arcade/index.php`; see [Development](development.md#adding-a-new-game) to add
a game entry.
