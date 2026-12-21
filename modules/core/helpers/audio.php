<?php
if (!function_exists('get_audio_mime_type')) {
function get_audio_mime_type(string $ext): string
{
    return match (strtolower($ext)) {
        'mp3' => 'audio/mpeg',
        'm4a' => 'audio/mp4',
        'ogg', 'opus' => 'audio/ogg',
        'flac' => 'audio/flac',
        'wav' => 'audio/wav',
        default => 'audio/ogg',
    };
}
}

if (!function_exists('get_audio_format_label')) {
function get_audio_format_label(string $ext): string
{
    $lower = strtolower($ext);
    return strtoupper($lower === 'ogg' ? 'OPUS' : $lower);
}
}

if (!function_exists('get_audio_format_description')) {
function get_audio_format_description(string $ext): string
{
    return match (strtolower($ext)) {
        'ogg', 'opus' => meel_t_or('upload.audio_desc.opus', 'Opus adalah codec audio modern untuk web'),
        'm4a' => meel_t_or('upload.audio_desc.m4a', 'M4a adalah codec audio terbaik dalam hal kompatibilitas'),
        'mp3' => meel_t_or('upload.audio_desc.mp3', 'Ini adalah codec audio universal yang sangat populer'),
        'flac' => meel_t_or('upload.audio_desc.flac', 'Ini adalah codec audio yang memiliki kualitas audio terbaik'),
        default => meel_t_or('upload.audio_desc.unknown', 'Format audio tidak dikenal'),
    };
}
}

/* reference build: MEeL-C9H11NO2 [83972aeac92d56f5] */