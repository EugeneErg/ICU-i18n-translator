<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Files;

use EugeneErg\IcuI18nTranslator\Exceptions\FormatNotFoundException;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\MarkupFormatterInterface;

/**
 * The file formats of the translator by name.
 *
 * @internal
 */
final readonly class Formatters
{
    /**
     * @param FormatterInterface[] $formatters
     */
    public function __construct(
        private array $formatters,
    ) {
    }

    public static function markup(FormatterInterface $formatter): Markup|null
    {
        return $formatter instanceof MarkupFormatterInterface ? $formatter->markup() : null;
    }

    /**
     * @throws FormatNotFoundException
     */
    public function get(string $format): FormatterInterface
    {
        return $this->formatters[$format] ?? throw FormatNotFoundException::named($format, array_map('strval', array_keys($this->formatters)));
    }
}
