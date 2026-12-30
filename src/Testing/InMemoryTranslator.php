<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\Glossary;
use EugeneErg\IcuI18nTranslator\MessageTranslatorInterface;
use EugeneErg\IcuI18nTranslator\Plural\LocaleVariator;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\ICUMessageFormatParser\Parser;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * A complete Translator in memory, for tests of formats and providers: the same import,
 * export and translation path as in production, without a database.
 *
 *     $memory = new InMemoryTranslator(['json' => new JsonFormatter()], ['Hello' => 'Привет']);
 *     $memory->translator->addFile('json', 'm', '{"a": "Hello"}', 'en');
 *     $memory->translator->getFile('json', 'm', 'ru');   // {"a": "Привет"}
 */
final readonly class InMemoryTranslator
{
    public Translator $translator;

    public DictionaryTranslator $machine;

    /**
     * @param array<string, FormatterInterface> $formatters
     * @param array<string, string> $dictionary phrase => translation, for the last provider
     * @param array<MessageTranslatorInterface|TranslatorInterface> $providers tried before the dictionary
     */
    public function __construct(
        array $formatters = [],
        array $dictionary = [],
        array $providers = [],
        public InMemoryStore $store = new InMemoryStore(),
        LocaleVariator $localeVariator = new LocaleVariator(),
        Glossary $glossary = new Glossary(),
        LoggerInterface $logger = new NullLogger(),
    ) {
        $this->machine = new DictionaryTranslator($dictionary);
        $groups = new InMemoryGroupRepository($this->store);
        $translates = new InMemoryTranslateRepository($this->store);
        $paths = new InMemoryPathRepository($this->store);

        $this->translator = new Translator(
            readGroupRepository: $groups,
            writeGroupRepository: $groups,
            readTranslateRepository: $translates,
            writeTranslateRepository: $translates,
            writeGroupTranslateRepository: new InMemoryGroupTranslateRepository($this->store),
            readPathRepository: $paths,
            writePathRepository: $paths,
            parser: new Parser(),
            translators: [...$providers, $this->machine],
            formatters: $formatters,
            localeVariator: $localeVariator,
            glossary: $glossary,
            transaction: new InMemoryTransaction($this->store),
            logger: $logger,
        );
    }
}
