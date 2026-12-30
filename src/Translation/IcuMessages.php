<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\Exceptions\IncorrectTransferPatternException;
use EugeneErg\ICUMessageFormatParser\Assembler\CasesAssemblerInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractPluralSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Variable;
use EugeneErg\ICUMessageFormatParser\Parser;
use MessageFormatter;
use Throwable;

/**
 * ICU operations used by the translator, with errors turned into translator exceptions.
 *
 * @internal
 */
final readonly class IcuMessages
{
    public function __construct(public Parser $parser)
    {
    }

    /**
     * @throws IncorrectTransferPatternException
     */
    public function parse(string $pattern): Types
    {
        try {
            return $this->parser->parse($pattern);
        } catch (Throwable $exception) {
            // not only the parser's own: a number skeleton that is not one fails in PHP's exceptions
            throw new IncorrectTransferPatternException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * A hand-written variant may reference a plural number as `{n}`, which intl prints
     * unformatted. It is rewritten the way flat variants do it: `{n, number}`, or the
     * `{n, plural, offset:N other {#}}` stand-in when the plural has an offset. With a plural of each kind over the
     * number, `{n}` is the number itself.
     */
    public function withPluralNumbers(Types $variant, Types $message): Types
    {
        $numbers = [];

        foreach ($message->getSelectors() as $selector) {
            if ($selector instanceof AbstractPluralSelect) {
                $numbers[$selector->value] = $selector->offset === 0
                    ? Number::create($selector->value)
                    : $numbers[$selector->value] ?? $selector::create($selector->value, ['offset' => $selector->offset, AbstractSelect::OTHER => [new Variable('#')]]);
            }
        }

        return $variant->map(
            static fn (ICUTypeInterface $type): ICUTypeInterface => $type instanceof Variable ? $numbers[$type->value] ?? $type : $type,
        );
    }

    public function quote(string $text): string
    {
        return $this->parser->quote($text);
    }

    public function cases(Types $types): Cases
    {
        return $this->parser->typesToCases($types);
    }

    public function assemble(Cases $cases, CasesAssemblerInterface|null $assembler = null): Types
    {
        return $this->parser->casesToTypes($cases, $assembler);
    }

    /**
     * @param array<string, scalar> $values
     *
     * @throws IncorrectTransferPatternException
     */
    public function format(string $locale, string $pattern, array $values): string
    {
        try {
            $formatter = new MessageFormatter($locale, $pattern);
        } catch (Throwable $exception) {
            throw new IncorrectTransferPatternException($exception->getMessage(), (int) $exception->getCode(), $exception);
        }

        $result = $formatter->format($values);

        if ($result === false) {
            throw new IncorrectTransferPatternException($formatter->getErrorMessage(), $formatter->getErrorCode());
        }

        return $result;
    }
}
