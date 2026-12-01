<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Syntax;

use EugeneErg\IcuI18nTranslator\Exceptions\IncorrectTransferPatternException;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Exceptions\ExceptionInterface;
use EugeneErg\ICUMessageFormatParser\Parser;

/**
 * Messages written in ICU MessageFormat, taken as they are.
 */
final readonly class IcuSyntax implements MessageSyntaxInterface
{
    public function __construct(private Parser $parser = new Parser())
    {
    }

    public function toIcu(string $message, string $locale): Types
    {
        try {
            return $this->parser->parse($message);
        } catch (ExceptionInterface $exception) {
            throw new IncorrectTransferPatternException($exception->getMessage(), 0, $exception);
        }
    }

    public function fromIcu(Types $message, string $locale): string
    {
        return (string) $message;
    }
}
