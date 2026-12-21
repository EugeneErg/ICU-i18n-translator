<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\UnwrittenMessage;
use RuntimeException;

use function array_map;
use function implode;

/**
 * Translations left out of a file: the format cannot write them, or no provider made them. The rest of the file is
 * written: $content is the file without them, as if they were not translated yet (Laravel, for one, shows the text
 * of its fallback language), and the next call asks for them again. A caller that writes files can save $content
 * and report $messages; one that does not, fails as before.
 */
final class UnwritableMessagesException extends RuntimeException implements TranslatorExceptionInterface
{
    /**
     * @param non-empty-list<UnwrittenMessage> $messages
     */
    public function __construct(
        public readonly string $content,
        public readonly array $messages,
    ) {
        parent::__construct('These translations are left out of the file: ' . implode('; ', array_map(
            static fn (UnwrittenMessage $message): string => $message->key() . ' (' . $message->locale . '): ' . $message->reason->getMessage(),
            $messages,
        )) . '.');
    }
}
