<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\IcuI18nTranslator\MessageTranslatorInterface;
use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;

/**
 * Translator wired to in-memory repositories, a dictionary MT and a JSON formatter.
 */
final readonly class TranslatorFactory
{
    public Translator $translator;

    public DictionaryTranslator $machine;

    /**
     * @param array<string, string> $dictionary
     * @param array<MessageTranslatorInterface|TranslatorInterface> $providers tried before the dictionary
     */
    public function __construct(array $dictionary, public InMemoryStore $store = new InMemoryStore(), array $providers = [])
    {
        $memory = new InMemoryTranslator(['json' => new IcuJsonFormatter()], $dictionary, $providers, $store);
        $this->translator = $memory->translator;
        $this->machine = $memory->machine;
    }
}
