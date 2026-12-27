<?php
use PHPUnit\Framework\TestCase;

class SubtitleEditorTest extends TestCase
{
    public function testSubtitlePathUsesVideoFolderAndSanitizedLanguage(): void
    {
        $video = ['filename' => 'video/clip-folder/clip-folder.m3u8'];

        $this->assertSame(
            MEEL_ROOT . '/temp/media-test/video/upload/video/clip-folder/clip-folder.id.vtt',
            meel_video_subtitle_path($video, 'id')
        );
        $this->assertSame('id', meel_video_subtitle_language('../id'));
    }

    public function testWebVttParserReadsCuesAndRejectsInvalidPayload(): void
    {
        $content = "WEBVTT\n\n1\n00:00:01.000 --> 00:00:03.500\nHalo\n";
        $cues = meel_parse_webvtt_cues($content);

        $this->assertCount(1, $cues);
        $this->assertSame(1000, $cues[0]['start']);
        $this->assertSame(3500, $cues[0]['end']);
        $this->assertSame('Halo', $cues[0]['text']);
        $this->assertFalse(meel_webvtt_cues_valid('not webvtt'));
    }

    public function testSubtitlePagesExposeOwnerContextAndVideoParameter(): void
    {
        foreach (['admin/subtitle/index.php', 'admin/subtitle/edit.php'] as $path) {
            $source = (string) file_get_contents(MEEL_ROOT . '/' . $path);
            $this->assertStringContainsString("\$_SUBTITLE_CONTEXT = \$_SUBTITLE_CONTEXT ?? 'admin';", $source);
            $this->assertStringContainsString("\$_GET['v']", $source);
        }

        $this->assertStringContainsString("\$_SUBTITLE_CONTEXT = 'owner';", (string) file_get_contents(MEEL_ROOT . '/profile/subtitle/index.php'));
        $this->assertStringContainsString("\$_SUBTITLE_CONTEXT = 'owner';", (string) file_get_contents(MEEL_ROOT . '/profile/subtitle/edit.php'));
        $video_editor = (string) file_get_contents(MEEL_ROOT . '/admin/edit-video.php');
        $this->assertStringContainsString('manage_subtitles', $video_editor);
        $this->assertStringNotContainsString('name="subtitle"', $video_editor);
        $this->assertStringContainsString("'admin/subtitle'", (string) file_get_contents(MEEL_ROOT . '/modules/core/Router.php'));
        $this->assertStringContainsString("'profile/subtitle'", (string) file_get_contents(MEEL_ROOT . '/modules/core/Router.php'));
        $editor = (string) file_get_contents(MEEL_ROOT . '/admin/subtitle/edit.php');
        $this->assertStringContainsString('authorize_stream($video_id);', $editor);
        $this->assertStringContainsString('meel_register_stream_path((string)$video[\'filename\'], $video_id);', $editor);
        $this->assertStringContainsString('data-subtitle-toggle-preview', $editor);
        $this->assertStringNotContainsString('data-subtitle-fullscreen', $editor);
        $this->assertStringContainsString('if ($subtitle_track_exists):', $editor);
        $this->assertStringContainsString('data-subtitle-draft-key', $editor);
        $this->assertSame(1, substr_count($editor, 'name="save_subtitle"'));
        $this->assertSame(1, substr_count((string) file_get_contents(MEEL_ROOT . '/admin/subtitle/index.php'), 'admin.subtitle_page.create'));
        $subtitleJs = (string) file_get_contents(MEEL_ROOT . '/assets/js/admin/subtitle/index.js');
        $this->assertStringContainsString('data-subtitle-toggle-preview', $subtitleJs);
        $this->assertStringNotContainsString('data-subtitle-fullscreen', $subtitleJs);
        $this->assertStringContainsString('localStorage', $subtitleJs);
        $mainCss = (string) file_get_contents(MEEL_ROOT . '/assets/css/admin/subtitle/main.css');
        $editorCss = (string) file_get_contents(MEEL_ROOT . '/assets/css/admin/subtitle/editor.css');
        $this->assertStringContainsString('html[data-theme="light"] .subtitle-shell', $mainCss);
        $this->assertStringContainsString('html[data-theme="light"] .subtitle-preview-toolbar button', $mainCss);
        $this->assertStringContainsString('html[data-theme="light"] .subtitle-row input', $editorCss);
        $this->assertStringContainsString('Add at least one valid WebVTT row', (string) file_get_contents(MEEL_ROOT . '/lang/en/admin.php'));
        $this->assertStringContainsString('Tambahkan minimal satu baris WebVTT', (string) file_get_contents(MEEL_ROOT . '/lang/id/admin.php'));
    }
}

/* reference build: MEeL-C8H11NO2 [3e4d3a7d6306a2f4] */
