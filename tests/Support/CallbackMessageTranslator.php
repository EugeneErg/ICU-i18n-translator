<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceMessage;
use EugeneErg\IcuI18nTranslator\MessageTranslatorInterface;
use Exception;

/**
 * Provider of whole messages whose answers are a callback; remembers the requests.
 */
final class CallbackMessageTranslator implements MessageTranslatorInterface
{
    /**
     * @var list<array{from: string, to: string, messages: array<string, SourceMessage>}>
     */
    public array $requests = [];

    /**
     * @param Closure(SourceMessage): (string|null) $translate null leaves the message out
     */
    public function __construct(
        private readonly Closure $translate,
        private readonly bool|Exception $supports = true,
    ) {
    }

    public function translateMessages(array $messages, string $fromLocale, string $toLocale): array
    {
        $this->requests[] = ['from' => $fromLocale, 'to' => $toLocale, 'messages' => $messages];

        return array_filter(array_map($this->translate, $messages), static fn (string|null $answer): bool => $answer !== null);
    }

    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        return $this->supports instanceof Exception ? throw $this->supports : $this->supports;
    }
}
