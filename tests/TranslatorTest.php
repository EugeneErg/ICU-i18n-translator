<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Translate as SlotTranslate;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Exceptions\FileNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\FormatNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\GroupNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\IncorrectTransferPatternException;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\BatchDictionaryTranslator;
use Tests\Support\TranslatorFactory;

use function array_slice;

/**
 * The methods of Translator, one by one.
 *
 * @internal
 */
final class TranslatorTest extends TestCase
{
    private const PLURAL = '{count, plural, one {# item} other {# items}}';

    private static function group(TranslatorFactory $factory): Group
    {
        return array_values($factory->store->groups)[0];
    }

    /**
     * @return list<string> the languages of the links
     */
    private static function linked(TranslatorFactory $factory): array
    {
        return array_map(static fn (GroupTranslate $link): string => $link->translate->locale, $factory->store->groupTranslates);
    }

    #[Test]
    public function aTextIsTranslatedOnce(): void
    {
        $factory = new TranslatorFactory(['Hello' => 'Hallo']);

        $this->assertSame('Hallo', $factory->translator->translateText('Hello', 'de', 'en'));
        $this->assertSame('Hallo', $factory->translator->translateText('Hello', 'de', 'en'));
        $this->assertSame('Hallo', $factory->translator->translateText('Hello', 'de'));
        $this->assertSame(['Hello'], $factory->machine->requests);
    }

    #[Test]
    public function theSourceOfATranslationIsStoredInItsOwnLanguage(): void
    {
        $factory = new TranslatorFactory(['Hello' => 'Hallo']);

        $this->assertSame('Hallo', $factory->translator->translateText('Hello', 'de'));
        $this->assertSame('en', self::group($factory)->locale, 'as the provider detected it');
        $this->assertSame(
            ['Hello' => 'en', 'Hallo' => 'de'],
            array_column($factory->store->translates, 'locale', 'pattern'),
        );
        [$source, $target] = $factory->store->groupTranslates;
        $this->assertNull($source->sourceId);
        $this->assertSame($source->translate->id->value, $target->sourceId?->value);
    }

    #[Test]
    public function theDetectedLanguageUsesTheMessageKnownInIt(): void
    {
        $factory = new TranslatorFactory(['Hello' => 'Hallo', 'items' => 'Dinge']);
        $factory->translator->translateMessage(self::PLURAL, ['count' => 5], 'de', 'en');
        $this->assertCount(1, $factory->store->groups);

        $this->assertSame('5 Dinge', $factory->translator->translateMessage(self::PLURAL, ['count' => 5], 'de'));
        $this->assertCount(1, $factory->store->groups);
    }

    #[Test]
    public function onlyTheNeededVariantIsAsked(): void
    {
        $factory = new TranslatorFactory([' items' => ' Dinge', ' item' => ' Ding']);

        $this->assertSame('1 Ding', $factory->translator->translateMessage(self::PLURAL, ['count' => 1], 'de', 'en'));
        $this->assertSame(['{0} item'], $factory->machine->requests);
    }

    #[Test]
    public function theContextOfATextIsAskedAndTellsItApart(): void
    {
        $provider = new BatchDictionaryTranslator(['Open' => 'Öffnen']);
        $factory = new TranslatorFactory([], providers: [$provider]);
        $factory->translator->translateText('Open', 'de', 'en');
        $factory->translator->translateText('Open', 'de', 'en', 'state of an order');
        $factory->translator->translateText('Open', 'de', context: 'menu');

        $this->assertEquals([
            new TranslationRequest([new SourceText(['Open'])], 'de', 'en'),
            new TranslationRequest([new SourceText(['Open'], 'state of an order')], 'de', 'en'),
            new TranslationRequest([new SourceText(['Open'], 'menu')], 'de', 'en'),
        ], $provider->requests, 'the language of the last one is that of the stored text');
    }

    #[Test]
    public function groupsArePaged(): void
    {
        $factory = new TranslatorFactory(['a' => 'x']);

        foreach (['a', 'b', 'c'] as $text) {
            $factory->translator->translateText($text, 'de', 'en');
        }

        $patterns = static fn (Group $group): string => $group->originalPattern;
        $this->assertSame(['a', 'b'], array_map($patterns, $factory->translator->getGroups(pageSize: 2)));
        $this->assertSame(['c'], array_map($patterns, $factory->translator->getGroups(pageSize: 2, page: 2)));
    }

    #[Test]
    public function translatesListEveryVariantOfTheMessage(): void
    {
        $factory = new TranslatorFactory([' item' => ' article']);
        $factory->translator->translateMessage(self::PLURAL, ['count' => 1], 'fr', 'en');

        $translates = $factory->translator->getTranslates(self::group($factory)->id, 'fr');

        $this->assertSame(
            ['{count, number} article', null],
            array_values(array_map(static fn (SlotTranslate $translate): string|null => $translate->pattern, array_slice($translates, 0, 2))),
        );
    }

    #[Test]
    public function translatesOfAnUnknownGroup(): void
    {
        $this->expectException(GroupNotFoundException::class);

        (new TranslatorFactory([]))->translator->getTranslates(new GroupId('unknown'), 'en');
    }

    #[Test]
    public function aTranslateIsSetReplacedAndRemoved(): void
    {
        $factory = new TranslatorFactory(['Hello' => 'Hallo']);
        $factory->translator->translateText('Hello', 'de', 'en');
        $group = self::group($factory);

        $translate = $factory->translator->setTranslate($group->id, '0', 'de', 'Guten Tag');
        $this->assertSame('Guten Tag', $translate->pattern);
        $this->assertSame('Guten Tag', $factory->translator->translateText('Hello', 'de', 'en'));

        $again = $factory->translator->setTranslate($group->id, '0', 'de', 'Guten Tag');
        $this->assertSame($translate->id->value, $again->id->value, 'the same text is stored once');

        $factory->translator->deleteTranslateFromGroup($group->id, '1', 'de');
        $this->assertSame(['en', 'de'], self::linked($factory));
        $factory->translator->deleteTranslateFromGroup($group->id, '0', 'de');
        $this->assertSame(['en'], self::linked($factory));
    }

    #[Test]
    public function aTranslateOfSeveralVariantsIsRefused(): void
    {
        $factory = new TranslatorFactory([]);
        $factory->translator->translateText('Hello', 'de', 'en');

        $this->expectException(IncorrectTransferPatternException::class);

        $factory->translator->setTranslate(self::group($factory)->id, '0', 'de', self::PLURAL);
    }

    #[Test]
    public function filesAreMadeListedAndDeletedByHand(): void
    {
        $translator = (new TranslatorFactory([]))->translator;
        $root = $translator->createEmptyFile('messages');
        $translator->createEmptyFile('other');
        $section = $translator->addFilePath($root, 'section');
        $translator->addFilePath($section, 'deeper');

        $values = static fn (Path $path): string => $path->value;
        $this->assertSame($root->value, $translator->findFile('messages')?->id->value);
        $this->assertNull($translator->findFile('missing'));
        $this->assertSame(['messages'], array_map($values, $translator->getFiles(pageSize: 1)));
        $this->assertSame(['other'], array_map($values, $translator->getFiles(pageSize: 1, page: 2)));
        $this->assertSame(['section'], array_map($values, $translator->getFileBranch($root)));

        $translator->deleteFileBranch(new PathId('unknown'));
        $translator->deleteFileBranch($root);
        $this->assertNull($translator->findFile('messages'));
        $this->assertSame([], $translator->getFileBranch($section));
        $this->assertNotNull($translator->findFile('other'));
    }

    #[Test]
    public function addFileOfAnUnknownFormat(): void
    {
        $this->expectException(FormatNotFoundException::class);

        (new TranslatorFactory([]))->translator->addFile('xml', 'messages', '<root/>', 'en');
    }

    #[Test]
    public function getFileOfAnUnknownFormat(): void
    {
        $this->expectException(FormatNotFoundException::class);

        (new TranslatorFactory([]))->translator->getFile('xml', 'messages', 'en');
    }

    #[Test]
    public function getFileThatIsNotStored(): void
    {
        $this->expectException(FileNotFoundException::class);

        (new TranslatorFactory([]))->translator->getFile('json', 'messages', 'en');
    }

    #[Test]
    public function anEmptyFile(): void
    {
        $translator = (new TranslatorFactory([]))->translator;
        $translator->addFile('json', 'messages', '{}', 'en');

        $this->assertSame('{}', str_replace('[]', '{}', $translator->getFile('json', 'messages', 'de')));
    }
}
