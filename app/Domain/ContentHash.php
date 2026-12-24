<?php

declare(strict_types=1);

namespace App\Domain;

use JsonException;

/**
 * O que as partes assinam é o SHA-256 deste JSON: chaves em ordem, UTF-8, sem espaço.
 */
final class ContentHash
{
    /**
     * @param  array<array-key, mixed>  $content
     *
     * @throws JsonException
     */
    public static function canonicalJson(array $content): string
    {
        return json_encode(self::sortKeys($content), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<array-key, mixed>  $content
     *
     * @throws JsonException
     */
    public static function of(array $content): string
    {
        return self::ofJson(self::canonicalJson($content));
    }

    public static function ofJson(string $canonicalJson): string
    {
        return hash('sha256', $canonicalJson);
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private static function sortKeys(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::sortKeys($item);
            }
        }

        return $value;
    }
}
