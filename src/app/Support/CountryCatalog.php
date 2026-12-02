<?php

namespace App\Support;

use Locale;
use ResourceBundle;

/**
 * ISO ülke listesi + ülke → mağaza dili (tr/en/it) eşlemesi.
 */
final class CountryCatalog
{
    /** Ülke kodu → tercih edilen mağaza dili */
    private const LOCALE_BY_COUNTRY = [
        'TR' => 'tr',
        'IT' => 'it',
        // İsviçre / San Marino / Vatikan İtalyanca ağırlıklı bölgeler
        'SM' => 'it',
        'VA' => 'it',
    ];

    /** Eski serbest metin başvurular için kabaca eşleme */
    private const LEGACY_NAME_LOCALE = [
        'türkiye' => 'tr',
        'turkiye' => 'tr',
        'turkey' => 'tr',
        'turchia' => 'tr',
        'italia' => 'it',
        'italy' => 'it',
        'italya' => 'it',
    ];

    /**
     * @return array<string, string> ISO2 => localized country name
     */
    public static function options(?string $locale = null): array
    {
        $locale = StoreLocale::isSupported($locale) ? (string) $locale : StoreLocale::current();
        $displayLocale = match ($locale) {
            'tr' => 'tr_TR',
            'it' => 'it_IT',
            default => 'en_GB',
        };

        $codes = self::isoCodes();
        $options = [];
        foreach ($codes as $code) {
            $options[$code] = self::label($code, $displayLocale);
        }

        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        // Sık kullanılanları üste al
        $pinned = [];
        foreach (['TR', 'IT', 'DE', 'GB', 'FR', 'NL', 'US'] as $pin) {
            if (isset($options[$pin])) {
                $pinned[$pin] = $options[$pin];
                unset($options[$pin]);
            }
        }

        return $pinned + $options;
    }

    public static function label(string $code, ?string $displayLocale = null): string
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return '';
        }

        $displayLocale ??= match (StoreLocale::current()) {
            'tr' => 'tr_TR',
            'it' => 'it_IT',
            default => 'en_GB',
        };

        if (class_exists(Locale::class)) {
            $name = Locale::getDisplayRegion('-'.$code, $displayLocale);
            if (is_string($name) && $name !== '' && $name !== $code) {
                return $name;
            }
        }

        return $code;
    }

    public static function isValidCode(?string $code): bool
    {
        if ($code === null || $code === '') {
            return false;
        }

        return isset(self::isoCodes()[strtoupper(trim($code))]);
    }

    /**
     * Ülke kodu veya eski serbest metinden mağaza dili.
     */
    public static function localeForCountry(?string $country): string
    {
        if ($country === null || trim($country) === '') {
            return StoreLocale::default();
        }

        $raw = trim($country);
        $code = strtoupper($raw);

        if (isset(self::LOCALE_BY_COUNTRY[$code])) {
            return self::LOCALE_BY_COUNTRY[$code];
        }

        if (strlen($code) === 2 && self::isValidCode($code)) {
            return 'en';
        }

        $normalized = mb_strtolower($raw);
        $normalized = str_replace(['ı', 'İ'], ['i', 'i'], $normalized);
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? $normalized;

        if (isset(self::LEGACY_NAME_LOCALE[$normalized])) {
            return self::LEGACY_NAME_LOCALE[$normalized];
        }

        return 'en';
    }

    /**
     * @return array<string, string> code => code (set)
     */
    private static function isoCodes(): array
    {
        static $codes = null;
        if (is_array($codes)) {
            return $codes;
        }

        $codes = [];
        if (class_exists(ResourceBundle::class)) {
            $bundle = ResourceBundle::create('en', 'ICUDATA-region', false);
            $countries = $bundle?->get('Countries');
            if ($countries !== null) {
                foreach ($countries as $code => $_name) {
                    $code = (string) $code;
                    if (strlen($code) === 2 && ctype_alpha($code) && strtoupper($code) !== 'ZZ') {
                        $codes[strtoupper($code)] = strtoupper($code);
                    }
                }
            }
        }

        if ($codes === []) {
            // Intl region bundle yoksa minimal liste
            foreach (['TR', 'IT', 'DE', 'GB', 'FR', 'NL', 'US', 'AE', 'SA', 'EG', 'GR', 'ES', 'PT', 'PL', 'RO', 'BG', 'RU', 'UA', 'CN', 'JP', 'KR', 'IN', 'BR', 'CA', 'AU', 'AT', 'BE', 'CH', 'SE', 'NO', 'DK', 'FI', 'IE', 'CZ', 'HU', 'SK', 'SI', 'HR', 'RS', 'BA', 'MK', 'AL', 'GE', 'AZ', 'KZ', 'UZ', 'IQ', 'IR', 'IL', 'JO', 'LB', 'MA', 'TN', 'DZ', 'ZA', 'NG', 'KE', 'MX', 'AR', 'CL', 'CO', 'PE'] as $code) {
                $codes[$code] = $code;
            }
        }

        return $codes;
    }
}
