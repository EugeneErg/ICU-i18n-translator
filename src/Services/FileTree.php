<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Services;

use Closure;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewPath;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Exceptions\FileNotFoundException;
use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadPathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\TransactionInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;

use function array_push;
use function count;

/**
 * The trees of files in the storage. A tree is read level by level, so the calls of the repositories depend on how
 * deep a file is and not on how many messages it has.
 *
 * @internal
 */
final readonly class FileTree
{
    public function __construct(
        private ReadPathRepositoryInterface $readPaths,
        private WritePathRepositoryInterface $writePaths,
        private ReadGroupRepositoryInterface $readGroups,
        private TransactionInterface $transaction,
    ) {
    }

    /**
     * @param list<StoredNode> $nodes
     *
     * @return list<PathId> children before their parents
     */
    private static function ids(array $nodes): array
    {
        $result = [];

        foreach ($nodes as $node) {
            $result = [...$result, ...self::ids(array_values($node->children)), $node->path->id];
        }

        return $result;
    }

    /**
     * @param list<FileNode> $nodes
     */
    private static function same(StoredNode $stored, array $nodes): bool
    {
        $children = array_values($stored->children);

        if (count($children) !== count($nodes)) {
            return false;
        }

        foreach ($children as $index => $child) {
            if (!$nodes[$index]->equals($child->path)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<array-key, list<Path>> $children by the id of their parent
     * @param array<array-key, Group> $groups by id
     */
    private static function node(Path $path, array $children, array $groups): StoredNode
    {
        $nodes = [];

        foreach ($children[$path->id->value] ?? [] as $child) {
            $nodes[$child->value] = self::node($child, $children, $groups);
        }

        return new StoredNode($path, $nodes, $path->groupId === null ? null : $groups[$path->groupId->value] ?? null);
    }

    /**
     * @throws FileNotFoundException
     */
    public function file(string $name): StoredNode
    {
        return $this->load($this->readPaths->findRoot($name) ?? throw FileNotFoundException::named($name));
    }

    /**
     * The file of this name, an empty one when there is none.
     */
    public function root(string $name): Path
    {
        return $this->readPaths->findRoot($name) ?? $this->writePaths->createMany([new NewPath($name)])[0];
    }

    /**
     * The file becomes one with these objects and messages, in this order.
     *
     * @param Closure(StoredNode): list<FileNode> $children given the file as it is stored; it may be called again
     */
    public function save(string $name, Closure $children): StoredNode
    {
        $root = $this->root($name); // before the transaction: it is what the transaction locks

        return $this->transaction->run([$root->id], fn (): StoredNode => $this->write($root, $children));
    }

    public function delete(PathId $id): void
    {
        $this->transaction->run([$id], function () use ($id): void {
            $path = $this->readPaths->find($id);

            if ($path !== null) {
                $this->writePaths->deleteMany(self::ids([$this->load($path)]));
            }
        });
    }

    /**
     * @param Closure(StoredNode): list<FileNode> $children
     */
    private function write(Path $root, Closure $children): StoredNode
    {
        $stored = $this->load($root);
        $delete = [];
        $create = [];
        $this->compare($stored, $children($stored), $delete, $create);

        if ($delete === [] && $create === []) {
            return $stored;
        }

        if ($delete !== []) {
            $this->writePaths->deleteMany($delete);
        }

        while ($create !== []) {
            $create = $this->create($create);
        }

        return $this->load($stored->path);
    }

    private function load(Path $root): StoredNode
    {
        $children = [];
        $groups = [];
        $parents = [$root->id];

        while ($parents !== []) {
            $paths = $this->readPaths->listByParentIds($parents);
            $parents = [];

            foreach ($paths as $path) {
                $children[(string) $path->parentId?->value][] = $path;

                if ($path->groupId === null) {
                    $parents[] = $path->id;
                } else {
                    $groups[$path->groupId->value] = $path->groupId;
                }
            }
        }

        $found = [];

        foreach ($groups === [] ? [] : $this->readGroups->findMany(array_values($groups)) as $group) {
            $found[$group->id->value] = $group;
        }

        return self::node($root, $children, $found);
    }

    /**
     * What to delete and what to create to make the children of $stored these. Where the keys of an object, their
     * messages or their order changed, all of its children are written anew: the order of a file is the order in
     * which its keys were created.
     *
     * @param list<FileNode> $nodes
     * @param list<PathId> $delete
     * @param list<array{PathId, FileNode}> $create nodes with the id of their parent
     */
    private function compare(StoredNode $stored, array $nodes, array &$delete, array &$create): void
    {
        if (!self::same($stored, $nodes)) {
            array_push($delete, ...self::ids(array_values($stored->children)));

            foreach ($nodes as $node) {
                $create[] = [$stored->path->id, $node];
            }

            return;
        }

        foreach (array_values($stored->children) as $index => $child) {
            $this->compare($child, $nodes[$index]->children, $delete, $create);
        }
    }

    /**
     * @param non-empty-list<array{PathId, FileNode}> $nodes
     *
     * @return list<array{PathId, FileNode}> their children, to create next
     */
    private function create(array $nodes): array
    {
        $paths = $this->writePaths->createMany(array_map(
            static fn (array $item): NewPath => new NewPath($item[1]->value, $item[0], $item[1]->groupId, $item[1]->note),
            $nodes,
        ));
        $next = [];

        foreach ($nodes as $index => [, $node]) {
            foreach ($node->children as $child) {
                $next[] = [$paths[$index]->id, $child];
            }
        }

        return $next;
    }
}
