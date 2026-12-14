<?php
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class EditVideoMetadataMergeTest extends TestCase
{
    private function source(): string
    {
        $path = MEEL_ROOT . '/admin/edit-video.php';
        $this->assertFileExists($path, 'Berkas tidak ditemukan: admin/edit-video.php');
        return (string) file_get_contents($path);
    }

    /**
     * Ambil hanya badan branch `elseif (isset($_POST['update']))`.
     * Supaya pemanggilan generate_search_metadata() di branch upload tidak ikut terdeteksi.
     */
    private function updateBranch(string $src): string
    {
        $needle = "elseif (isset(\$_POST['update']))";
        $pos = strpos($src, $needle);
        $this->assertNotFalse($pos, 'Branch update tidak ditemukan di admin/edit-video.php.');
        $open = strpos($src, '{', $pos + strlen($needle));
        $this->assertNotFalse($open, 'Pembuka branch update tidak ditemukan.');

        $depth = 1;
        $len = strlen($src);
        for ($i = $open + 1; $i < $len && $depth > 0; $i++) {
            if ($src[$i] === '{') {
                $depth++;
            } elseif ($src[$i] === '}') {
                $depth--;
            }
        }
        $this->assertSame(0, $depth, 'Branch update tidak seimbang.');
        return substr($src, $open + 1, $i - $open - 2);
    }

    public function testUpdateBranchMergesExistingSearchMetadataWithNewTitle(): void
    {
        $body = $this->updateBranch($this->source());

        $this->assertStringContainsString(
            '$adminMedia->updateVideo($id, $title, $description, $thumbnail_url, $meta)',
            $body,
            'Branch update yang dimaksud tidak ditemukan.'
        );

        $metaStatement = '';
        foreach (explode(';', $body) as $segment) {
            if (str_contains($segment, 'merge_search_metadata(')) {
                $metaStatement = $segment;
                break;
            }
        }
        $this->assertNotSame(
            '',
            $metaStatement,
            'Branch update harus memanggil merge_search_metadata().'
        );
        $this->assertStringContainsString(
            "\$video['search_metadata']",
            $metaStatement,
            'merge_search_metadata() harus menerima search_metadata lama dari $video.'
        );
        $this->assertStringContainsString(
            '$title',
            $metaStatement,
            'merge_search_metadata() harus menerima judul baru.'
        );
    }

    public function testUpdateBranchDoesNotRegenerateMetadataFromTitleOnly(): void
    {
        $body = $this->updateBranch($this->source());

        $this->assertStringNotContainsString(
            'generate_search_metadata(',
            $body,
            'Branch update tidak boleh mengganti metadata hanya dari judul '
                . '(artist/album/token English yang tersimpan akan hilang).'
        );
    }
}
/* reference build: MEeL-C8H11NO2 [edit-video-metadata-merge-test] */
