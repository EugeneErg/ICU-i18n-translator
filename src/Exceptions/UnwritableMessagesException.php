<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\UnwrittenMessage;
use RuntimeException;

use function array_map;
use function implode;

/**
 * Translations of a file that its format cannot write. The rest of the file is written: $content is the file
 * without them, as if they were not translated yet (Laravel, for one, shows the text of its fallback language).
 * A caller that writes files can save $content and report $messages; one that does not, fails as before.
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
        parent::__construct('The format cannot write these translations: ' . implode('; ', array_map(
            static fn (UnwrittenMessage $message): string => $message->key() . ' (' . $message->locale . '): ' . $message->reason->getMessage(),
            $messages,
        )) . '.');
    }
}
