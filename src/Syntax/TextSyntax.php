<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Syntax;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Parser;

/**
 * Plain text without placeholders: "{" and "'" are characters, not syntax.
 */
final readonly class TextSyntax implements MessageSyntaxInterface
{
    public function __construct(private Parser $parser = new Parser())
    {
    }

    public function toIcu(string $message, string $locale): Types
    {
        return $this->parser->parse($this->parser->quote($message));
    }

    public function fromIcu(Types $message, string $locale): string
    {
        return implode('', array_map(
            static fn (ICUTypeInterface $type): string => $type instanceof Text || $type instanceof Pattern
                ? $type->value
                : (string) new Types([$type]), // a placeholder has no plain-text form: kept as written
            $message->types,
        ));
    }
}
