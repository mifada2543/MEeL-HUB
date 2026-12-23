<?php
/* reference build: MEeL-C₈H₁₁NO₂ [641e50c2dd0a45ee] */
function chess_boot_config(array $query, bool $loggedIn): array
{
    $config = [
        'mode' => 'local',
        'difficulty' => 'easy',
        'loggedIn' => $loggedIn,
        'lan' => false,
        'room' => null,
        'error' => null,
        'requiresLogin' => false,
    ];

    if (array_key_exists('lan', $query)) {
        $config['mode'] = 'lan';
        $config['lan'] = true;
        $config['requiresLogin'] = !$loggedIn;
        $raw = $query['lan'];
        $value = is_string($raw) || is_int($raw) ? trim((string) $raw) : '';
        $codeParam = '';
        foreach (['code', 'room'] as $key) {
            if (
                isset($query[$key]) &&
                (is_string($query[$key]) || is_int($query[$key]))
            ) {
                $codeParam = trim((string) $query[$key]);
                if ($codeParam !== '') {
                    break;
                }
            }
        }
        if ($value === '' || $value === '1' || strtolower($value) === 'menu') {
            $value = $codeParam;
        }
        if ($value !== '') {
            $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $value));
            if (preg_match('/^[A-Z0-9]{4,12}$/', $code)) {
                $config['room'] = $code;
            } else {
                $config['error'] = 'Kode room tidak valid.';
            }
        }
        return $config;
    }
    if (array_key_exists('bot', $query)) {
        $raw = $query['bot'];
        $value = is_string($raw) || is_int($raw) ? strtolower(trim((string) $raw)) : '';
        $aliases = [
            'mudah' => 'easy',
            'normal' => 'medium',
            'sukar' => 'hard',
            'ahli' => 'expert',
            'master' => 'expert',
            'berbahaya' => 'extreme',
            'ekstrem' => 'extreme',
            'ahli-upgrade' => 'expert-upgrade',
            'berbahaya-upgrade' => 'extreme-upgrade',
            'ekstrem-upgrade' => 'extreme-upgrade',
        ];
        if (isset($aliases[$value])) {
            $value = $aliases[$value];
        }
        if (!in_array($value, ['easy', 'medium', 'hard', 'expert', 'extreme', 'expert-upgrade', 'extreme-upgrade'], true)) {
            $value = 'easy';
        }
        $config['mode'] = 'ai';
        $config['difficulty'] = $value;
    }
    return $config;
}
