<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Files;

/**
 * The path to a message in its file as one array key. Its parts are not joined with a dot: "a.b" and "b" under "a" would
 * be one message.
 *
 * @internal
 */
final class KeyPath
{
    public const SEPARATOR = "\0";

    /**
     * The path as people write it: "menu.open".
     */
    public static function shown(int|string $path): string
    {
        return str_replace(self::SEPARATOR, '.', (string) $path);
    }
}
