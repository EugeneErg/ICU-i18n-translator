<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadPathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\TransactionInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\ICUMessageFormatParser\Parser;

/**
 * The parts of a storage, for StoragePromises.
 */
final readonly class Storage
{
    public function __construct(
        public ReadGroupRepositoryInterface $readGroups,
        public WriteGroupRepositoryInterface $writeGroups,
        public ReadTranslateRepositoryInterface $readTranslates,
        public WriteTranslateRepositoryInterface $writeTranslates,
        public WriteGroupTranslateRepositoryInterface $links,
        public ReadPathRepositoryInterface $readPaths,
        public WritePathRepositoryInterface $writePaths,
        public TransactionInterface $transaction,
    ) {
    }

    /**
     * @param WriteGroupTranslateRepositoryInterface|null $links instead of those of the storage
     */
    public function translator(TranslatorInterface|null $provider = null, WriteGroupTranslateRepositoryInterface|null $links = null): Translator
    {
        return new Translator(
            readGroupRepository: $this->readGroups,
            writeGroupRepository: $this->writeGroups,
            readTranslateRepository: $this->readTranslates,
            writeTranslateRepository: $this->writeTranslates,
            writeGroupTranslateRepository: $links ?? $this->links,
            readPathRepository: $this->readPaths,
            writePathRepository: $this->writePaths,
            parser: new Parser(),
            translators: $provider === null ? [] : [$provider],
            formatters: [],
            transaction: $this->transaction,
        );
    }
}
