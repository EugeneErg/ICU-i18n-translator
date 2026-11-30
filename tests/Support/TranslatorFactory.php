<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\ICUMessageFormatParser\Parser;

/**
 * Translator wired to in-memory repositories, a dictionary MT and a JSON formatter.
 */
final readonly class TranslatorFactory
{
    public Translator $translator;

    public DictionaryTranslator $machine;

    /**
     * @param array<string, string> $dictionary
     */
    public function __construct(array $dictionary, public InMemoryStore $store = new InMemoryStore())
    {
        $this->machine = new DictionaryTranslator($dictionary);
        $groups = new InMemoryGroupRepository($store);
        $translates = new InMemoryTranslateRepository($store);
        $paths = new InMemoryPathRepository($store);

        $this->translator = new Translator(
            readGroupRepository: $groups,
            writeGroupRepository: $groups,
            readTranslateRepository: $translates,
            writeTranslateRepository: $translates,
            writeGroupTranslateRepository: new InMemoryGroupTranslateRepository($store),
            readPathRepository: $paths,
            writePathRepository: $paths,
            parser: new Parser(),
            translators: [$this->machine],
            formatters: ['json' => new IcuJsonFormatter()],
        );
    }
}
