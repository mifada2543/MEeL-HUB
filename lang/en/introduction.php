<?php
/* reference build: MEeL-C10H15N [57b6dee4b7d112c1] */
return [
    'meta' => [
        'title' => 'MEeL | User Guide',
        'desc' => 'Guide to using MEeL video & music features.',
    ],
    'sidebar' => [
        'menu_aria' => 'Open or close the side menu',
        'menu_title' => 'Open side menu',
        'help_center' => 'Help Center',
        'section' => 'Guide',
        'video_title' => 'Video feature guide',
        'music_title' => 'Music feature guide',
        'video' => 'Video',
        'music' => 'Music',
    ],
    'eyebrow' => 'Documentation · Features',
    'alt' => [
        'video_home' => 'Video Home',
        'music_home' => 'Music Home',
        'video_player' => 'Video Playback',
        'music_player' => 'Music Playback',
        'lightbox' => 'Preview',
    ],
    'lightbox' => [
        'close_title' => 'Click to close',
        'close' => 'Close',
    ],
    'zoom_title' => 'Click to enlarge',
    'heading' => [
        'home' => 'Home Page',
        'watch' => 'Playback Page',
        'keyboard' => 'Keyboard Controls',
    ],
    'video' => [
        'title' => '<span class="red">Video</span> Guide',
        'desc' => 'Get to know how to navigate and use the MEeL video player.',
        'index_sub' => 'List view & main navigation',
        'watch_sub' => 'Video player with Plyr HLS',
        'shortcut_sub' => 'Shortcuts for the video player',
    ],
    'music' => [
        'title' => '<span class="orange">Music</span> Guide',
        'desc' => 'Get to know how to navigate and use the MEeL music player.',
        'index_sub' => 'Music collection view & navigation',
        'watch_sub' => 'Music player with Plyr',
        'shortcut_sub' => 'Shortcuts for the music player',
    ],
    'resume' => [
        'heading' => 'Resume Session Modal',
        'sub' => 'Appears when a playback position is saved',
        'locked' => 'Controls locked',
        'locked_desc' => 'While the modal is open, playback shortcuts (Space, K, ↑ ↓, L, F, B, digits 0–9, etc.) are disabled so the video does not keep running behind your choice. If you do not pick anything, the video automatically plays from the start after 15 seconds.',
        'fullscreen' => 'Works in fullscreen',
        'fullscreen_desc' => 'The modal stays visible and can be operated with keyboard or mouse in both normal and fullscreen view.',
    ],
    'arrays' => [
        'video_index' => [
            0 => [
                'label' => 'HUB Menu',
                'desc' => 'Back to the MEeL home page',
            ],
            1 => [
                'label' => 'Search',
                'desc' => 'Search videos by title or keyword',
            ],
            2 => [
                'label' => 'Navigation Menu',
                'desc' => 'Move between pages — Video, Books, FikaAI',
            ],
            3 => [
                'label' => 'Video List',
                'desc' => 'Grid of videos available in the collection',
            ],
            4 => [
                'label' => 'Load More',
                'desc' => 'Lazily load the next batch of videos',
            ],
        ],
        'video_watch' => [
            0 => [
                'label' => 'Back to Home',
                'desc' => 'Navigation button to the video list page',
            ],
            1 => [
                'label' => 'Video Player',
                'desc' => 'Adaptive HLS video player powered by Plyr',
            ],
            2 => [
                'label' => 'Search',
                'desc' => 'Search other videos without leaving the page',
            ],
        ],
        'shortcuts_video' => [
            0 => [
                'label' => '0–9',
                'desc' => 'Jump to 0–90% of duration',
            ],
            1 => [
                'label' => 'Space / K',
                'desc' => 'Play / Pause',
            ],
            2 => [
                'label' => '←',
                'desc' => 'Rewind (seekTime)',
            ],
            3 => [
                'label' => '→',
                'desc' => 'Forward (seekTime)',
            ],
            4 => [
                'label' => '↑',
                'desc' => 'Volume up',
            ],
            5 => [
                'label' => '↓',
                'desc' => 'Volume down',
            ],
            6 => [
                'label' => 'M',
                'desc' => 'Mute / Unmute',
            ],
            7 => [
                'label' => 'F',
                'desc' => 'Fullscreen',
            ],
            8 => [
                'label' => 'C',
                'desc' => 'Toggle captions',
            ],
            9 => [
                'label' => 'L',
                'desc' => 'Toggle loop',
            ],
            10 => [
                'label' => 'A',
                'desc' => 'Toggle autoplay next',
            ],
            11 => [
                'label' => 'S',
                'desc' => 'Toggle AI Upscale',
            ],
            12 => [
                'label' => 'B',
                'desc' => 'Toggle Ambient Glow',
            ],
            13 => [
                'label' => 'N',
                'desc' => 'Next video',
            ],
            14 => [
                'label' => 'I',
                'desc' => 'Mini player',
            ],
        ],
        'resume_modal' => [
            0 => [
                'label' => '←',
                'desc' => 'Select the "Resume" button (left)',
            ],
            1 => [
                'label' => '→',
                'desc' => 'Select the "Restart" button (right)',
            ],
            2 => [
                'label' => 'Enter',
                'desc' => 'Activate the highlighted choice',
            ],
            3 => [
                'label' => 'Space',
                'desc' => 'Activate the highlighted choice',
            ],
            4 => [
                'label' => 'Esc',
                'desc' => 'Still works — exits fullscreen',
            ],
            5 => [
                'label' => '↑ ↓',
                'desc' => 'Inactive while the modal is open',
            ],
        ],
        'music_index' => [
            0 => [
                'label' => 'HUB Menu',
                'desc' => 'Back to the MEeL home page',
            ],
            1 => [
                'label' => 'Search',
                'desc' => 'Search songs by title, artist, or album',
            ],
            2 => [
                'label' => 'Navigation Menu',
                'desc' => 'Move between pages — Video, Books, FikaAI',
            ],
            3 => [
                'label' => 'Music List',
                'desc' => 'Grid of songs available in the music collection',
            ],
        ],
        'music_watch' => [
            0 => [
                'label' => 'Back to Home',
                'desc' => 'Navigation button to the music collection page',
            ],
            1 => [
                'label' => 'Music Player',
                'desc' => 'Opus audio player powered by Plyr',
            ],
            2 => [
                'label' => 'Search',
                'desc' => 'Search other songs without leaving the page',
            ],
        ],
        'shortcuts_music' => [
            0 => [
                'label' => '0–9',
                'desc' => 'Jump to 0–90% of duration',
            ],
            1 => [
                'label' => 'Space / K',
                'desc' => 'Play / Pause',
            ],
            2 => [
                'label' => '←',
                'desc' => 'Rewind (seekTime)',
            ],
            3 => [
                'label' => '→',
                'desc' => 'Forward (seekTime)',
            ],
            4 => [
                'label' => '↑',
                'desc' => 'Volume up',
            ],
            5 => [
                'label' => '↓',
                'desc' => 'Volume down',
            ],
            6 => [
                'label' => 'M',
                'desc' => 'Mute / Unmute',
            ],
            7 => [
                'label' => 'L',
                'desc' => 'Toggle loop',
            ],
            8 => [
                'label' => 'E',
                'desc' => 'Toggle equalizer',
            ],
            9 => [
                'label' => 'V',
                'desc' => 'Toggle visualizer',
            ],
            10 => [
                'label' => 'I',
                'desc' => 'Mini player',
            ],
        ],
    ],
];
