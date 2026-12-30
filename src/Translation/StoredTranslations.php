<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteTranslateRepositoryInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function array_values;

/**
 * The translations of some messages in some languages: read from the storage at once, changed in memory, and written
 * back at once with flush(). However many messages there are, that is a few calls of the repositories.
 *
 * @internal
 */
final class StoredTranslations
{
    /**
     * @var array<string, array<string, array<string, StoredText>>> group id => language => slot => text
     */
    private array $texts = [];

    /**
     * @var array<string, array{group: Group, key: string, locale: string, yields: bool}> what flush() has to write
     */
    private array $changed = [];

    /**
     * @var array<string, non-empty-list<GroupTranslate>> what the storage had when it was read, by slot
     */
    private array $read;

    /**
     * @param list<Group> $groups
     * @param list<string> $locales the languages of the groups are read too: a machine's text is linked to its source
     */
    public function __construct(
        private readonly ReadTranslateRepositoryInterface $readTranslates,
        private readonly WriteTranslateRepositoryInterface $writeTranslates,
        private readonly Links $links,
        array $groups,
        array $locales,
    ) {
        $ids = [];

        foreach ($groups as $group) {
            $ids[$group->id->value] = $group->id;
            $locales[] = $group->locale;
        }

        $this->read = $links->read(array_values($ids), array_values(array_unique($locales)));

        foreach ($this->read as $stored) {
            $link = Links::current($stored);
            $this->texts[$link->groupId->value][$link->translate->locale][$link->key]
                = new StoredText($link->translate->pattern, $link->sourceId !== null, link: $link);
        }
    }

    private static function slot(Group $group, string $locale, string $key): string
    {
        return $group->id->value . "\0" . $locale . "\0" . $key;
    }

    /**
     * The texts of the message in $locale by slot. (Numeric slots are int keys, as in every PHP array.).
     *
     * @return array<array-key, StoredText>
     */
    public function of(Group $group, string $locale): array
    {
        return $this->texts[$group->id->value][$locale] ?? [];
    }

    /**
     * The text of a slot, or of the nearest slot it falls back to.
     */
    public function find(Group $group, string $slot, string $locale): StoredText|null
    {
        $texts = $this->of($group, $locale);

        foreach (SlotKey::fallbacks($slot) as $key) {
            if (isset($texts[$key])) {
                return $texts[$key];
            }
        }

        return null;
    }

    /**
     * Whether a provider made the message in $locale, or a form of it; null for the message itself.
     */
    public function isMachine(Group $group, string $locale): bool|null
    {
        if ($group->locale === $locale) {
            return null;
        }

        foreach ($this->of($group, $locale) as $text) {
            if ($text->machine) {
                return true;
            }
        }

        return false;
    }

    /**
     * The variant of the message itself, in its own language: what translations of it are linked to.
     */
    public function source(Group $group, string $key, Types $variant): void
    {
        if (!isset($this->of($group, $group->locale)[$key])) {
            $this->set($group, $key, $group->locale, new StoredText((string) $variant, false), yields: true);
        }
    }

    /**
     * A person's text of a slot, instead of the current one: of the message itself too, in its own language.
     */
    public function put(Group $group, string $slot, string $pattern, string $locale): void
    {
        $this->set($group, $slot, $locale, new StoredText($pattern, false));
    }

    /**
     * A person's translation of a slot, instead of the current one.
     *
     * @param Types $variant the variant of the message the slot stands for
     */
    public function write(Group $group, string $slot, Types $translated, string $locale, Types $variant): void
    {
        $this->source($group, SlotKey::base($slot), $variant);
        $this->set($group, $slot, $locale, new StoredText((string) $translated, false));
    }

    /**
     * A machine's translation of a slot, instead of the current one.
     *
     * @param Types $variant the variant of the message the slot stands for
     */
    public function writeMachine(Group $group, string $slot, Types $translated, string $locale, Types $variant): void
    {
        $base = SlotKey::base($slot);
        $this->source($group, $base, $variant);
        $this->set($group, $slot, $locale, new StoredText((string) $translated, true, $base), yields: true);
    }

    /**
     * Writes what changed. The texts of a person are stored; those of a machine, and the variants of the message, only
     * where nothing else has been stored since they were read: that is what the message has from now on.
     *
     * The texts are created before the links change: that needs no transaction, and in one MySQL would not show a
     * text that another process has created meanwhile.
     */
    public function flush(): void
    {
        if ($this->changed === []) {
            return;
        }

        $patterns = [];

        foreach ($this->changed as ['group' => $group, 'key' => $key, 'locale' => $locale]) {
            $patterns[$locale][] = $this->texts[$group->id->value][$locale][$key]->pattern;
        }

        $translates = $this->translates($patterns);
        $changed = array_values($this->changed);
        $links = [];

        foreach ($changed as ['group' => $group, 'key' => $key, 'locale' => $locale, 'yields' => $yields]) {
            $text = $this->texts[$group->id->value][$locale][$key];
            $source = $text->sourceKey === null ? null : $this->texts[$group->id->value][$group->locale][$text->sourceKey];
            $links[] = new NewLink(
                new GroupTranslate(
                    $group->id,
                    $key,
                    $translates[$locale]["\0" . $text->pattern],
                    $source === null ? null : ($source->link->translate ?? $translates[$group->locale]["\0" . $source->pattern])->id,
                ),
                $this->read[self::slot($group, $locale, $key)] ?? [],
                $yields,
            );
        }

        foreach ($this->links->store($links) as $index => $link) {
            ['group' => $group, 'key' => $key, 'locale' => $locale] = $changed[$index];
            $this->read[self::slot($group, $locale, $key)] = [$link];
            $this->texts[$group->id->value][$locale][$key] = new StoredText($link->translate->pattern, $link->sourceId !== null, link: $link);
        }

        $this->changed = [];
    }

    /**
     * Removes what machines translated of the messages into $locale.
     *
     * @param list<Group> $groups
     *
     * @return int how many texts
     */
    public function deleteMachine(array $groups, string $locale): int
    {
        $ids = [];

        foreach ($groups as $group) {
            if ($group->locale === $locale) {
                continue;
            }

            $ids[] = $group->id;

            foreach ($this->of($group, $locale) as $slot => $text) {
                if ($text->machine) {
                    unset($this->texts[$group->id->value][$locale][$slot], $this->read[self::slot($group, $locale, (string) $slot)]);
                }
            }
        }

        return $ids === [] ? 0 : $this->links->removeMachine($ids, $locale);
    }

    /**
     * @param bool $yields see NewLink::$yields
     */
    private function set(Group $group, string $key, string $locale, StoredText $text, bool $yields = false): void
    {
        $this->texts[$group->id->value][$locale][$key] = $text;
        $this->changed[self::slot($group, $locale, $key)] = ['group' => $group, 'key' => $key, 'locale' => $locale, 'yields' => $yields];
    }

    /**
     * The texts as they are stored, the new ones created.
     *
     * @param array<string, list<string>> $patterns by language
     *
     * @return array<string, array<string, Translate>> by language and text, the text after "\0": "1" is no number
     */
    private function translates(array $patterns): array
    {
        $result = [];

        foreach ($patterns as $locale => $texts) {
            $texts = array_values(array_unique($texts));
            $found = [];

            foreach ($this->readTranslates->findMany($texts, $locale) as $translate) {
                $found["\0" . $translate->pattern] ??= $translate;
            }

            $missing = array_values(array_filter($texts, static fn (string $text): bool => !isset($found["\0" . $text])));

            foreach ($missing === [] ? [] : $this->writeTranslates->createMany($missing, $locale) as $translate) {
                $found["\0" . $translate->pattern] = $translate;
            }

            $result[$locale] = $found;
        }

        return $result;
    }
}
