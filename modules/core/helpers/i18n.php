<?php
/* reference build: MEeL-C8H11NO2 [377f3aed97e0b00e] */
if (!function_exists('meel_supported_locales')) {
    function meel_supported_locales(): array
    {
        return ['id', 'en'];
    }
}

if (!function_exists('meel_locale')) {
    function meel_locale(): string
    {
        $candidate = strtolower(trim((string) ($_COOKIE['meel_lang'] ?? '')));
        return in_array($candidate, meel_supported_locales(), true) ? $candidate : 'id';
    }
}

if (!function_exists('meel_lang_root')) {
    function meel_lang_root(): string
    {
        return dirname(__DIR__, 3) . '/lang';
    }
}

if (!function_exists('meel_lang_catalog')) {
    function meel_lang_catalog(string $locale, string $domain): array
    {
        static $cache = [];
        if (!in_array($locale, meel_supported_locales(), true)) {
            return [];
        }
        $domain = (string) preg_replace('/[^a-z0-9_]/', '', strtolower($domain));
        if ($domain === '') {
            return [];
        }
        $cache_key = $locale . ':' . $domain;
        if (!array_key_exists($cache_key, $cache)) {
            $file = meel_lang_root() . '/' . $locale . '/' . $domain . '.php';
            if (!is_file($file)) {
                foreach (glob(dirname(meel_lang_root()) . '/*/lang/' . $locale . '/' . $domain . '.php') ?: [] as $module_file) {
                    if (is_file($module_file)) {
                        $file = $module_file;
                        break;
                    }
                }
            }
            $data = is_file($file) ? require $file : [];
            $cache[$cache_key] = is_array($data) ? $data : [];
        }
        return $cache[$cache_key];
    }
}

if (!function_exists('meel_lang_lookup')) {
    function meel_lang_lookup(string $key): array
    {
        $parts = explode('.', $key);
        $domain = (string) array_shift($parts);
        if ($domain === '') {
            return [null, null];
        }
        foreach (array_unique([meel_locale(), 'id']) as $locale) {
            $node = meel_lang_catalog($locale, $domain);
            foreach ($parts as $part) {
                if (!is_array($node) || !array_key_exists($part, $node)) {
                    $node = null;
                    break;
                }
                $node = $node[$part];
            }
            if (is_string($node) && $node !== '') {
                return [$node, $locale];
            }
            if (is_array($node) && $node !== []) {
                return [$node, $locale];
            }
        }
        return [null, null];
    }
}

if (!function_exists('meel_lang_interpolate')) {
    function meel_lang_interpolate(string $text, array $params): string
    {
        foreach ($params as $name => $value) {
            if (is_scalar($value)) {
                $text = str_replace('{' . $name . '}', (string) $value, $text);
            }
        }
        return $text;
    }
}

if (!function_exists('meel_lang_pick')) {
    function meel_lang_pick(string|array $value, ?int $count): string
    {
        if (is_string($value)) {
            return $value;
        }
        if ($count === 1 && isset($value['one'])) {
            return (string) $value['one'];
        }
        return (string) ($value['other'] ?? reset($value) ?: '');
    }
}

if (!function_exists('meel_t')) {
    function meel_t(string $key, array $params = []): string
    {
        [$value] = meel_lang_lookup($key);
        if ($value === null) {
            return $key;
        }
        return meel_lang_interpolate(meel_lang_pick($value, null), $params);
    }
}

if (!function_exists('meel_te')) {
    function meel_te(string $key, array $params = []): string
    {
        return htmlspecialchars(meel_t($key, $params), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('meel_t_or')) {
    /**
     * Translate a catalog key, falling back to the given ID text when the
     * catalog/domain is unavailable (e.g. CLI workers without a locale).
     */
    function meel_t_or(string $key, string $fallback, array $params = []): string
    {
        [$value] = meel_lang_lookup($key);
        if ($value === null) {
            return meel_lang_interpolate($fallback, $params);
        }
        return meel_lang_interpolate(meel_lang_pick($value, null), $params);
    }
}

if (!function_exists('meel_t_plural')) {
    function meel_t_plural(string $key, int $count, array $params = []): string
    {
        [$value] = meel_lang_lookup($key);
        if ($value === null) {
            return $key;
        }
        $params += ['count' => $count, 'n' => $count];
        return meel_lang_interpolate(meel_lang_pick($value, $count), $params);
    }
}

if (!function_exists('meel_i18n_script')) {
    function meel_i18n_script(array $domains = ['common']): void
    {
        $lang = meel_locale();
        $messages = [];
        $fallback = [];
        foreach (array_unique($domains) as $domain) {
            $domain = (string) $domain;
            $messages[$domain] = meel_lang_catalog($lang, $domain);
            if ($lang !== 'id') {
                $fallback[$domain] = meel_lang_catalog('id', $domain);
            }
        }
        $payload = [
            'lang' => $lang,
            'fallback' => 'id',
            'messages' => $messages,
            'fallbackMessages' => $fallback,
        ];
        $json = json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        echo '<script>(function(p){var c=window.MEEL_I18N||{};var m={};var d;for(d in c.messages||{}){m[d]=c.messages[d];}for(d in p.messages||{}){m[d]=p.messages[d];}var f={};for(d in c.fallbackMessages||{}){f[d]=c.fallbackMessages[d];}for(d in p.fallbackMessages||{}){f[d]=p.fallbackMessages[d];}window.MEEL_I18N={lang:p.lang||c.lang||"id",fallback:c.fallback||p.fallback||"id",messages:m,fallbackMessages:f};})(' . $json . ');</script>' . "\n";
    }
}
