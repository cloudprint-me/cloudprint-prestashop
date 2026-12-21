<?php
declare(strict_types=1);

namespace PrestaShopCloudPrint;

final class Languages
{
    public const NAMES = [
        'ru' => 'Русский', 'en' => 'English', 'pl' => 'Polski', 'de' => 'Deutsch',
        'es' => 'Español', 'fr' => 'Français', 'it' => 'Italiano', 'uk' => 'Українська',
        'lt' => 'Lietuvių', 'tr' => 'Türkçe', 'ar' => 'العربية', 'zh' => '简体中文',
        'ja' => '日本語', 'ko' => '한국어',
    ];

    public static function supported(mixed $tag): ?string
    {
        if (!is_string($tag) || !preg_match('/^([a-z]{2,3})(?:[-_][a-z0-9]{1,8})*$/iD', trim($tag), $match)) {
            return null;
        }
        $code = strtolower($match[1]);

        return isset(self::NAMES[$code]) ? $code : null;
    }

    public static function browser(string $accept): ?string
    {
        $ranked = [];
        foreach (explode(',', $accept) as $entry) {
            if (!preg_match('/^\s*([^;,\s]+)\s*(?:;\s*q\s*=\s*(0(?:\.\d{0,3})?|1(?:\.0{0,3})?))?\s*$/iD', $entry, $match)) {
                continue;
            }
            $code = self::supported($match[1]);
            $quality = (float) ($match[2] ?? 1);
            if ($code && $quality > 0) {
                $ranked[$code] = max($quality, $ranked[$code] ?? 0);
            }
        }
        arsort($ranked, SORT_NUMERIC);

        return array_key_first($ranked);
    }

    public static function labels(string $language): array
    {
        $code = self::supported($language) ?? 'en';

        return json_decode(file_get_contents(__DIR__ . '/../languages/' . $code . '.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
