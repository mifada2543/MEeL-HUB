<?php
/* reference build: MEeL-C8H11NO2 [bcdc287d138244f9] */
use PHPUnit\Framework\TestCase;

/**
 * Kontrak resolusi metadata auto-fill upload dari output ffprobe dan paket XMP.
 *
 * @coversNothing
 */
class AutoMetadataTagsTest extends TestCase
{
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        $this->tempFiles = [];
        parent::tearDown();
    }

    private function tempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'meel_meta_');
        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;
        return $path;
    }

    private function probe(array $formatTags = [], array $streams = [], string $duration = ''): array
    {
        $format = ['tags' => $formatTags];
        if ($duration !== '') {
            $format['duration'] = $duration;
        }
        return ['format' => $format, 'streams' => $streams];
    }

    private function xmpPacket(string $body): string
    {
        return '<?xpacket begin="" id="W5M0MpCehiHzreSzNTczkc9d"?>'
            . '<x:xmpmeta xmlns:x="adobe:ns:meta/">'
            . '<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            . '<rdf:Description rdf:about="" xmlns:dc="http://purl.org/dc/elements/1.1/">'
            . $body
            . '</rdf:Description></rdf:RDF></x:xmpmeta>'
            . '<?xpacket end="w"?>';
    }

    public function testDescriptionIsReadFromSubtitleTag(): void
    {
        $result = meel_metadata_resolve($this->probe(['subtitle' => 'Subjudul sebagai deskripsi']), false);
        $this->assertSame('Subjudul sebagai deskripsi', $result['description']);
    }

    public function testDescriptionIsReadFromRawTit3Tag(): void
    {
        $result = meel_metadata_resolve($this->probe(['TIT3' => 'Deskripsi TIT3 mentah']), false);
        $this->assertSame('Deskripsi TIT3 mentah', $result['description']);
    }

    public function testDescriptionKeepsBlankLines(): void
    {
        $result = meel_metadata_resolve($this->probe(['description' => "Baris satu\n\nBaris tiga"]), false);
        $this->assertSame("Baris satu\n\nBaris tiga", $result['description']);
    }

    public function testDescriptionNormalizesWindowsLineEndings(): void
    {
        $result = meel_metadata_resolve($this->probe(['comment' => "Baris satu\r\n\r\nBaris tiga"]), false);
        $this->assertSame("Baris satu\n\nBaris tiga", $result['description']);
    }

    public function testTitleIsCollapsedToSingleLine(): void
    {
        $result = meel_metadata_resolve($this->probe(['title' => "Judul   panjang\nkedua"]), false);
        $this->assertSame('Judul panjang kedua', $result['title']);
    }

    public function testDescriptionIsReadFromSynopsisTag(): void
    {
        $result = meel_metadata_resolve($this->probe(['synopsis' => 'Deskripsi panjang']), true);
        $this->assertSame('Deskripsi panjang', $result['description']);
    }

    public function testDescriptionFallsBackToComment(): void
    {
        $result = meel_metadata_resolve($this->probe(['comment' => 'Komentar sebagai deskripsi']), false);
        $this->assertSame('Komentar sebagai deskripsi', $result['description']);
    }

    public function testNoisyCommentDoesNotHideRealDescription(): void
    {
        $result = meel_metadata_resolve($this->probe([
            'comment' => 'iTunNORM 00000200 00000200 00004A2F 00004A2F',
            'description' => 'Deskripsi asli',
        ]), false);
        $this->assertSame('Deskripsi asli', $result['description']);
    }

    public function testTagsAreMatchedCaseInsensitively(): void
    {
        $result = meel_metadata_resolve($this->probe([
            'TITLE' => 'Judul Besar',
            'ARTIST' => 'Artis Besar',
            'ALBUM' => 'Album Besar',
            'DESCRIPTION' => 'Deskripsi Besar',
        ]), false);
        $this->assertSame('Judul Besar', $result['title']);
        $this->assertSame('Artis Besar', $result['artist']);
        $this->assertSame('Album Besar', $result['album']);
        $this->assertSame('Deskripsi Besar', $result['description']);
    }

    public function testStreamTagsAreReadForAudioStreamsOnly(): void
    {
        $streams = [
            ['codec_type' => 'video', 'tags' => ['description' => 'Dari stream video']],
            ['codec_type' => 'audio', 'tags' => ['description' => 'Dari stream audio']],
        ];
        $result = meel_metadata_resolve($this->probe([], $streams), false);
        $this->assertSame('Dari stream audio', $result['description']);
    }

    public function testLyricsTagIsLastResortForDescription(): void
    {
        $result = meel_metadata_resolve($this->probe(['lyrics-eng' => 'Teks lirik']), false);
        $this->assertSame('Teks lirik', $result['description']);
    }

    public function testArrayTagValuesAreJoined(): void
    {
        $result = meel_metadata_resolve($this->probe(['comment' => ['Bagian satu', 'Bagian dua']]), false);
        $this->assertSame('Bagian satu, Bagian dua', $result['description']);
    }

    public function testNonUtf8TagIsConverted(): void
    {
        $result = meel_metadata_resolve($this->probe(['title' => "Caf\xE9"]), false);
        $this->assertSame('Café', $result['title']);
    }

    public function testDurationIsReadFromFormat(): void
    {
        $result = meel_metadata_resolve($this->probe([], [], '12.5'), true);
        $this->assertSame(12.5, $result['duration']);
    }

    public function testXmpDescriptionIsUsedWhenProbeHasNone(): void
    {
        $result = meel_metadata_resolve($this->probe(), false, ['description' => 'Deskripsi XMP']);
        $this->assertSame('Deskripsi XMP', $result['description']);
    }

    public function testXmpDescriptionBeatsGenericComment(): void
    {
        $result = meel_metadata_resolve(
            $this->probe(['comment' => 'Komentar umum']),
            false,
            ['description' => 'Deskripsi XMP']
        );
        $this->assertSame('Deskripsi XMP', $result['description']);
    }

    public function testExplicitProbeDescriptionBeatsXmp(): void
    {
        $result = meel_metadata_resolve(
            $this->probe(['description' => 'Deskripsi container']),
            false,
            ['description' => 'Deskripsi XMP']
        );
        $this->assertSame('Deskripsi container', $result['description']);
    }

    public function testXmpTitleAndCreatorFillMissingFields(): void
    {
        $result = meel_metadata_resolve($this->probe(), false, [
            'title' => 'Judul XMP',
            'creator' => 'Kreator XMP',
        ]);
        $this->assertSame('Judul XMP', $result['title']);
        $this->assertSame('Kreator XMP', $result['artist']);
    }

    public function testXmpExtractReadsDublinCoreFields(): void
    {
        $path = $this->tempFile('biner' . $this->xmpPacket(
            '<dc:title><rdf:Alt><rdf:li xml:lang="x-default">Judul XMP</rdf:li></rdf:Alt></dc:title>'
            . '<dc:creator><rdf:Seq><rdf:li>Kreator XMP</rdf:li></rdf:Seq></dc:creator>'
            . '<dc:description><rdf:Alt><rdf:li xml:lang="x-default">Deskripsi XMP</rdf:li></rdf:Alt></dc:description>'
        ) . 'ekor');
        $xmp = meel_xmp_extract($path);
        $this->assertSame('Judul XMP', $xmp['title']);
        $this->assertSame('Kreator XMP', $xmp['creator']);
        $this->assertSame('Deskripsi XMP', $xmp['description']);
    }

    public function testXmpExtractCombinesMultiplePackets(): void
    {
        $path = $this->tempFile(
            $this->xmpPacket('<dc:title><rdf:Alt><rdf:li xml:lang="x-default">Judul XMP</rdf:li></rdf:Alt></dc:title>')
            . 'jeda'
            . $this->xmpPacket('<dc:description><rdf:Alt><rdf:li xml:lang="x-default">Deskripsi XMP</rdf:li></rdf:Alt></dc:description>')
        );
        $xmp = meel_xmp_extract($path);
        $this->assertSame('Judul XMP', $xmp['title']);
        $this->assertSame('Deskripsi XMP', $xmp['description']);
    }

    public function testXmpExtractKeepsDescriptionLineBreaks(): void
    {
        $path = $this->tempFile($this->xmpPacket(
            '<dc:description><rdf:Alt><rdf:li xml:lang="x-default">Baris satu&#10;&#10;Baris tiga</rdf:li></rdf:Alt></dc:description>'
        ));
        $xmp = meel_xmp_extract($path);
        $this->assertSame("Baris satu\n\nBaris tiga", $xmp['description']);
    }

    public function testXmpExtractIgnoresInvalidXml(): void
    {
        $path = $this->tempFile('<x:xmpmeta><dc:description>rusak');
        $xmp = meel_xmp_extract($path);
        $this->assertSame('', $xmp['description']);
    }

    public function testXmpExtractDoesNotExpandExternalEntities(): void
    {
        $path = $this->tempFile(
            '<?xpacket begin=""?><x:xmpmeta xmlns:x="adobe:ns:meta/">'
            . '<!DOCTYPE x [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
            . '<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            . '<rdf:Description xmlns:dc="http://purl.org/dc/elements/1.1/">'
            . '<dc:description>&xxe;</dc:description>'
            . '</rdf:Description></rdf:RDF></x:xmpmeta><?xpacket end="w"?>'
        );
        $xmp = meel_xmp_extract($path);
        $this->assertStringNotContainsString('root:', $xmp['description']);
    }
}
