<?php

require_once __DIR__ . '/SearchEngine.php';
require_once __DIR__ . '/EmbeddingGemmaClient.php';
require_once __DIR__ . '/VideoSemanticSearch.php';
require_once __DIR__ . '/MusicSemanticSearch.php';
require_once __DIR__ . '/../core/helpers/url.php';
require_once __DIR__ . '/../core/helpers/storage_paths.php';
require_once __DIR__ . '/../core/helpers/storage_media_urls.php';
require_once __DIR__ . '/../core/helpers/metadata.php';
require_once __DIR__ . '/../core/helpers/i18n.php';

/**
 * Pencarian video + musik dalam satu kumpulan hasil.
 *
 * Urutan global ditentukan oleh skor kecocokan, bukan oleh jenis media.
 * Paging dilakukan pemanggil lewat renderBatch(), bukan di sini.
 */
final class UnifiedSearch
{
    private SearchEngine $engine;

    public function __construct(private mysqli $conn)
    {
        $this->engine = new SearchEngine($conn);
    }

    public function params(): array
    {
        if (isset($_GET['q'])) {
            $_GET['search'] = is_scalar($_GET['q']) ? (string)$_GET['q'] : '';
        }
        return $this->engine->parseParams();
    }

    /** @return array<int, array<string, mixed>> */
    public function keyword(array $params, int $limit): array
    {
        $source = $params;
        $source['offset'] = 0;
        $items = [];
        foreach ([
            'video' => $this->engine->searchVideo($source, $limit),
            'music' => $this->engine->searchMusic($source, $limit),
        ] as $kind => $result) {
            foreach ($result['results'] ?? [] as $row) {
                $row['_type'] = $kind;
                $row['_score'] = (float)($row['relevance'] ?? 0);
                $items[] = $row;
            }
        }
        usort($items, static function (array $a, array $b): int {
            return (($b['_score'] <=> $a['_score'])
                ?: ((int)($b['rank'] ?? 0) <=> (int)($a['rank'] ?? 0)))
                ?: ((int)($b['views'] ?? 0) <=> (int)($a['views'] ?? 0))
                ?: ((int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0));
        });
        return $items;
    }

    /** @return array<int, array<string, mixed>> */
    public function semantic(array $params, EmbeddingGemmaClient $model, int $limit, float $minScore): array
    {
        try {
            $vector = $model->embedQuery((string)($params['query'] ?? ''));
        } catch (Throwable $exception) {
            error_log('[MEeL] Embed kueri terpadu gagal: ' . $exception->getMessage());
            return [];
        }
        if ($vector === null) {
            return [];
        }
        $exclude = (int)($params['exclude'] ?? 0);
        $items = [];
        foreach ([
            'video' => new VideoSemanticSearch($this->conn, $model),
            'music' => new MusicSemanticSearch($this->conn, $model),
        ] as $kind => $search) {
            foreach ($search->searchWithVector($vector, $exclude, $limit, $minScore) as $row) {
                $row['_type'] = $kind;
                $row['_score'] = (float)($row['score'] ?? 0);
                $items[] = $row;
            }
        }
        usort($items, static function (array $a, array $b): int {
            return ($b['_score'] <=> $a['_score'])
                ?: ((int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0));
        });
        return $items;
    }

    public function thumbnailMatches(array $params, ?float $minimumScore = null): array
    {
        $videos = VideoSemanticSearch::searchThumbnails(
            $this->conn,
            (string)($params['query'] ?? ''),
            (int)($params['exclude'] ?? 0),
            $minimumScore
        );
        return array_map(static function (array $video): array {
            $video['_type'] = 'video';
            $video['_thumbnail_match'] = true;
            return $video;
        }, $videos);
    }

    public function hasReadyIndex(EmbeddingGemmaClient $model): bool
    {
        return (new VideoSemanticSearch($this->conn, $model))->hasReadyIndex()
            || (new MusicSemanticSearch($this->conn, $model))->hasReadyIndex();
    }

    public function renderCard(array $item, string $kind): void
    {
        $isMusic = $kind === 'music';
        $id = (int)($item['id'] ?? 0);
        $title = (string)($item['title'] ?? '');
        $href = base_url(($isMusic ? '/music/watch?v=' : '/video/watch?v=') . $id);
        $prefix = base_url($isMusic ? '/music/upload/thumbnail/' : '/video/upload/thumbnail/');
        $fallback = base_url($isMusic
            ? '/assets/img/placeholder-music.svg'
            : '/assets/img/placeholder-video.svg');

        $thumb = '';
        if ($isMusic && function_exists('music_thumbnail_url')) {
            $thumb = music_thumbnail_url((string)($item['thumbnail'] ?? ''), $prefix);
        } elseif (!$isMusic && function_exists('video_thumbnail_url')) {
            $thumb = video_thumbnail_url((string)($item['thumbnail'] ?? ''), $prefix);
        }
        if ($thumb === '' || str_starts_with($thumb, '../')) {
            $thumb = $fallback;
        }

        $views = number_format((int)($item['views'] ?? 0));
        $uploader = '';
        if ($isMusic) {
            $artist = function_exists('meel_music_artist')
                ? meel_music_artist(isset($item['artist']) ? (string)$item['artist'] : null)
                : trim((string)($item['artist'] ?? ''));
            if ($artist === '') {
                $artist = meel_t_or('search.by_uploader', 'By Uploader');
            }
            $badge = meel_t_or('search.badge_music', 'MUSIK');
            $kindAttr = 'music';
        } else {
            $uploader = (string)($item['uploader_name'] ?? $item['uploader'] ?? '');
            $badge = meel_t_or('search.badge_video', 'VIDEO');
            $kindAttr = 'video';
        }
        $label = $isMusic ? meel_t_or('search.music', 'Musik') : meel_t_or('search.video', 'Video');
        ?>
        <a href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>"
           class="search-card group"
           data-kind="<?= $kindAttr ?>"
           data-id="<?= $id ?>"
           aria-label="<?= htmlspecialchars($label . ': ' . $title, ENT_QUOTES, 'UTF-8') ?>">
            <span class="search-card-thumb">
                <img src="<?= htmlspecialchars($thumb, ENT_QUOTES, 'UTF-8') ?>"
                     alt="Thumbnail <?= $kindAttr ?> <?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>"
                     width="240" height="135" loading="lazy" decoding="async"
                     class="search-card-img">
                <span class="search-card-badge" aria-hidden="true"><?= $badge ?></span>
            </span>
            <span class="search-card-body">
                <span class="search-card-title"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="search-card-sub<?= $isMusic ? ' search-card-artist' : '' ?>"><?= htmlspecialchars($isMusic ? $artist : $uploader, ENT_QUOTES, 'UTF-8') ?></span>
                <?php if (!empty($item['_thumbnail_match'])): ?>
                    <span class="search-card-sub"><?= meel_te('search.matched_thumbnail') ?></span>
                <?php endif; ?>
                <span class="search-card-views"><?= htmlspecialchars(meel_t_or('search.views', '{views} tayangan', ['views' => $views]), ENT_QUOTES, 'UTF-8') ?></span>
            </span>
        </a>
        <?php
    }

    /**
     * Render satu halaman kartu, lengkap dengan tombol lanjutan HTMX bila
     * masih ada hasil setelah offset.
     */
    public function renderBatch(array $items, int $offset, int $perPage, int $total, array $query): void
    {
        foreach ($items as $item) {
            $kind = (string)($item['_type'] ?? 'video');
            $this->renderCard($item, $kind === 'music' ? 'music' : 'video');
        }
        $shown = count($items);
        $next = $offset + ($shown > 0 ? $shown : max(0, $perPage));
        if ($next >= $total) {
            return;
        }
        $q = (string)($query['q'] ?? $query['query'] ?? '');
        $url = 'search?q=' . rawurlencode($q)
            . '&semantic=1&offset=' . $next . '&partial=1';
        ?>
        <div id="search-more" class="search-sentinel"
             hx-get="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>"
             hx-swap="outerHTML"
             hx-trigger="revealed"
             hx-indicator="#search-indicator"
             role="status"
             aria-label="<?= meel_te('search.load_more_aria') ?>">
            <span class="search-spinner" aria-hidden="true"></span>
            <span class="search-sentinel-label"><?= meel_te('search.loading') ?></span>
        </div>
        <?php
    }
}
/* reference build: MEeL-C6H12O6 [tb6mUcmpDoQdwnCL] */
