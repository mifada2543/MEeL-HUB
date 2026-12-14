<?php
/* reference build: MEeL-C₉H₁₁NO₂ [4a06da86968c1c29] */

use PHPUnit\Framework\TestCase;

final class PublishAllUploadsTest extends TestCase
{
    private function read(string $relative): string
    {
        return (string)file_get_contents(MEEL_ROOT . '/' . $relative);
    }

    private function methodBody(string $src, string $method): string
    {
        $start = strpos($src, 'function ' . $method . '(');
        $this->assertNotFalse($start);
        $brace = strpos($src, '{', (int)$start);
        $this->assertNotFalse($brace);
        $depth = 0;
        for ($i = (int)$brace; $i < strlen($src); $i++) {
            if ($src[$i] === '{') $depth++;
            if ($src[$i] === '}') {
                $depth--;
                if ($depth === 0) return substr($src, (int)$start, $i - (int)$start + 1);
            }
        }
        $this->fail('Unclosed method.');
    }

    private function blockAfter(string $body, string $needle): string
    {
        $start = strpos($body, $needle);
        $this->assertNotFalse($start);
        $brace = strpos($body, '{', (int)$start);
        $this->assertNotFalse($brace);
        $depth = 0;
        for ($i = (int)$brace; $i < strlen($body); $i++) {
            if ($body[$i] === '{') $depth++;
            if ($body[$i] === '}') {
                $depth--;
                if ($depth === 0) return substr($body, (int)$start, $i - (int)$start + 1);
            }
        }
        $this->fail('Unclosed block.');
    }

    public function testAdvancedUploadPublishesEvenWhenHlsSelfContainedCheckWarns(): void
    {
        $download = $this->read('modules/transcoder/DownloadService.php');
        $persist = $this->methodBody($download, 'persistVideoToHdd');
        $this->assertStringContainsString("\$encode_status = 'ok';", $persist);
        $this->assertStringNotContainsString('$encode_status = $needs_repair', $persist);

        $finalize = $this->methodBody($download, 'finalizeVideo');
        $invalid = $this->blockAfter($finalize, 'hlsSegmentsAreSelfContained(');
        $this->assertStringNotContainsString("\$this->emit('error'", $invalid);
        $this->assertStringNotContainsString("\$this->emit(\"error\"", $invalid);
    }

    public function testDirectVideoUploadPublishesEvenWhenHlsSelfContainedCheckWarns(): void
    {
        $uploader = $this->read('modules/core/Uploader.php');
        $process = $this->methodBody($uploader, 'processVideo');
        $this->assertStringNotContainsString("\$needs_repair ? 'needs_repair' : 'ok'", $process);
        $this->assertMatchesRegularExpression('/insertVideoRecord\s*\([\s\S]*?\'ok\'\s*,/', $process);
    }
}
