<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Files;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewPath;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Exceptions\InvalidPaginationException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Glossary;
use EugeneErg\IcuI18nTranslator\Repositories\ReadPathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Translation\IcuMessages;
use EugeneErg\IcuI18nTranslator\Translation\TranslationMemory;
use EugeneErg\IcuI18nTranslator\Translation\Words;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;

/**
 * The files in the storage: which there are, their trees, and what machines translated of them.
 *
 * @internal
 */
final readonly class StoredFiles
{
    public function __construct(
        private FileTree $trees,
        private ReadPathRepositoryInterface $readPaths,
        private WritePathRepositoryInterface $writePaths,
        private TranslationMemory $memory,
        private IcuMessages $icu,
        private Words $words = new Words(),
    ) {
    }

    public function findFile(string $fileName): Path|null
    {
        return $this->readPaths->findRoot($fileName);
    }

    /**
     * @return Path[]
     *
     * @throws InvalidPaginationException
     */
    public function getFiles(int $pageSize, int $page): array
    {
        if ($pageSize < 1 || $page < 1) {
            throw new InvalidPaginationException($pageSize, $page);
        }

        return $this->readPaths->listRoot(offset: ($page - 1) * $pageSize, limit: $pageSize);
    }

    /**
     * @return list<string>
     *
     * @throws TranslatorExceptionInterface
     */
    public function machineKeys(string $name, string $locale): array
    {
        $tree = $this->trees->file($name);
        $stored = $this->memory->open($tree->groups(), [$locale]);
        $result = [];

        foreach ($tree->messages() as $keys => $node) {
            if ($node->group !== null && $stored->isMachine($node->group, $locale) === true) {
                $result[] = implode('.', $keys);
            }
        }

        return $result;
    }

    /**
     * @param list<string> $words only of the messages that have one of them; of all when empty
     *
     * @throws TranslatorExceptionInterface
     */
    public function deleteMachineTranslations(string $name, string $locale, array $words): int
    {
        $messages = $this->trees->file($name)->groups();

        if ($words !== []) {
            $messages = array_values(array_filter($messages, fn (Group $group): bool => $this->mentions($group, $words)));
        }

        return $this->memory->open($messages, [$locale])->deleteMachine($messages, $locale);
    }

    /**
     * @return list<Path>
     */
    public function getFileBranch(PathId $parentId): array
    {
        return $this->readPaths->listByParentIds([$parentId]);
    }

    public function createEmptyFile(string $fileName): PathId
    {
        return $this->trees->root($fileName)->id;
    }

    public function addFilePath(PathId $parentId, string $value): PathId
    {
        return $this->writePaths->createMany([new NewPath($value, $parentId)])[0]->id;
    }

    public function deleteFileBranch(PathId $pathId): void
    {
        $this->trees->delete($pathId);
    }

    /**
     * @param list<string> $words
     *
     * @throws TranslatorExceptionInterface
     */
    private function mentions(Group $group, array $words): bool
    {
        $text = $this->words->ofAll($this->icu->cases($this->icu->parse($group->originalPattern))->types);

        foreach ($words as $word) {
            if (Glossary::mentions($text, $word)) {
                return true;
            }
        }

        return false;
    }
}
