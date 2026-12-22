<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceMessage;
use EugeneErg\IcuI18nTranslator\Exceptions\InvalidLocaleException;
use EugeneErg\IcuI18nTranslator\Glossary;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\CallbackMessageTranslator;
use Tests\Support\IcuJsonFormatter;
use Tests\Support\MarkupJsonFormatter;
use Tests\Support\RecordingTranslator;

/**
 * @internal
 */
final class GlossaryTest extends TestCase
{
    /**
     * @param list<string> $names
     */
    #[DataProvider('provideNamesAreWholeWordsAsWrittenCases')]
    #[Test]
    public function namesAreWholeWordsAsWritten(string $text, array $names): void
    {
        $this->assertSame($names, (new Glossary(['Acme', 'GitHub', 'Acme Pay', 'C++']))->namesIn($text));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideNamesAreWholeWordsAsWrittenCases(): iterable
    {
        yield 'the longest wins' => ['Acme Pay by Acme, Acme Pay', ['Acme Pay', 'Acme']];

        yield 'part of a word' => ['Acmeology, GitHubs, MyAcme', []];

        yield 'another case' => ['the acme of comfort', []];

        yield 'punctuation' => ["GitHub's (Acme), C++.", ['GitHub', 'Acme', 'C++']];

        yield 'no spaces between words' => ['使用GitHub登录', ['GitHub']];

        yield 'a Korean particle' => ['GitHub에서', ['GitHub']];

        yield 'not UTF-8' => ["\xff GitHub", []];
    }

    #[Test]
    public function termsAreFoundInAnyCase(): void
    {
        $glossary = new Glossary(terms: [
            'checkout' => ['ru' => 'оформление заказа', 'pt' => 'finalizar compra', 'pt-br' => 'finalização'],
            'cart' => ['de' => 'Warenkorb'],
            '404' => ['ru' => 'не найдено'],
        ]);

        $this->assertSame(['checkout' => 'оформление заказа'], $glossary->termsIn('Checkout: your cart', 'ru'));
        $this->assertSame(['checkout' => 'finalização'], $glossary->termsIn('Checkout', 'pt_BR'));
        $this->assertSame(['checkout' => 'finalizar compra'], $glossary->termsIn('Checkout', 'pt_PT'));
        $this->assertSame([404 => 'не найдено'], $glossary->termsIn('Error 404', 'ru'));
        $this->assertSame([], $glossary->termsIn('Checkouts', 'ru'));
    }

    /**
     * @param list<string> $keep
     * @param array<string, array<string, string>> $terms
     */
    #[DataProvider('provideRefusesWhatCannotBeMeantCases')]
    #[Test]
    public function refusesWhatCannotBeMeant(array $keep, array $terms, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new Glossary($keep, $terms);
    }

    /**
     * @return iterable<string, array{list<string>, array<string, array<string, string>>, string}>
     */
    public static function provideRefusesWhatCannotBeMeantCases(): iterable
    {
        yield 'name' => [[' '], [], 'A word of a glossary cannot be empty.'];

        yield 'term' => [[], ['' => ['ru' => 'x']], 'A word of a glossary cannot be empty.'];

        yield 'translation' => [[], ['cart' => ['ru' => '']], 'The translation of "cart" into ru is empty.'];
    }

    #[Test]
    public function refusesALanguageThatIsNone(): void
    {
        $this->expectException(InvalidLocaleException::class);

        new Glossary(terms: ['cart' => ['?' => 'x']]);
    }

    #[Test]
    public function aProviderGetsNamesAsPlaceholdersAndTheTermsOfEachText(): void
    {
        $provider = new RecordingTranslator(['Pay with ' => 'Оплатить через ', ' at checkout, ' => ' при оформлении заказа, ', 'Hello' => 'Привет']);
        $memory = new InMemoryTranslator(['json' => new IcuJsonFormatter()], providers: [$provider], glossary: $this->glossary());
        $memory->translator->addFile('json', 'm', '{"pay":"Pay with Acme Pay at checkout, {name}","hello":"Hello"}', 'en');

        $this->assertSame(
            '{"pay":"Оплатить через Acme Pay при оформлении заказа, {name}","hello":"Привет"}',
            $memory->translator->getFile('json', 'm', 'ru'),
        );
        $this->assertCount(2, $provider->texts);
        $this->assertCount(4, $provider->texts[0]->pattern, 'words, the name, words, the argument');
        $this->assertSame(['checkout' => 'оформление заказа'], $provider->texts[0]->terms);
        $this->assertSame([], $provider->texts[1]->terms);
    }

    #[Test]
    public function aNameIsWrittenAsTheFormatNeedsIt(): void
    {
        $memory = new InMemoryTranslator(
            ['xml' => new MarkupJsonFormatter(), 'json' => new IcuJsonFormatter()],
            ['Call' => 'Звоните', 'Use' => 'Возьмите'],
            glossary: new Glossary(['AT&T', "O'{x}"]),
        );
        $memory->translator->addFile('xml', 'm', '{"a":"Call <b>AT&amp;T</b>"}', 'en');
        $memory->translator->addFile('json', 'n', '{"a":"Use O\'\'\'{x}\'"}', 'en');

        $this->assertSame('{"a":"Звоните <b>AT&amp;T</b>"}', stripslashes($memory->translator->getFile('xml', 'm', 'ru')));
        $this->assertSame("Возьмите O'{x}", $memory->translator->translateMessage("Use O'''{x}'", [], 'ru', 'en'));
    }

    #[Test]
    public function aWholeMessageComesWithItsNamesAndTerms(): void
    {
        $model = new CallbackMessageTranslator(static fn (SourceMessage $message): string => 'Acme Pay: {n, plural, one {# заказ} few {# заказа} other {# заказов}}');
        $memory = new InMemoryTranslator(['json' => new IcuJsonFormatter()], providers: [$model], glossary: $this->glossary());
        $memory->translator->addFile('json', 'm', '{"a":"Acme Pay: {n, plural, one {# checkout} other {# checkouts}}"}', 'en');

        $this->assertStringContainsString('few {# заказа}', $memory->translator->getFile('json', 'm', 'ru'));
        $message = $model->requests[0]['messages']['m1'];
        $this->assertSame(['Acme Pay'], $message->names);
        $this->assertSame(['checkout' => 'оформление заказа'], $message->terms);
    }

    #[Test]
    public function aWholeMessageWithoutItsNameIsNotTaken(): void
    {
        $model = new CallbackMessageTranslator(static fn (SourceMessage $message): string => 'Оплата Акме');
        $memory = new InMemoryTranslator(['json' => new IcuJsonFormatter()], ['Open' => 'Откройте'], [$model], glossary: $this->glossary());
        $memory->translator->addFile('json', 'm', '{"a":"Open Acme Pay"}', 'en');

        $this->assertSame('{"a":"Откройте Acme Pay"}', $memory->translator->getFile('json', 'm', 'ru'));
    }

    #[Test]
    public function theMessagesOfAChangedWordAreTranslatedAgain(): void
    {
        $memory = new InMemoryTranslator(['json' => new IcuJsonFormatter()], ['Checkout' => 'Касса', 'Cart' => 'Корзина', 'To checkout' => 'К кассе']);
        $translator = $memory->translator;
        $translator->addFile('json', 'm', '{"a":"Checkout","b":"Cart","c":"To checkout"}', 'en');
        $translator->getFile('json', 'm', 'ru');
        $translator->importTranslations('json', 'm', '{"c":"В кассу"}', 'ru');

        $this->assertSame(0, $translator->deleteMachineTranslationsOfFile('m', 'ru', ['order']));
        $this->assertSame(1, $translator->deleteMachineTranslationsOfFile('m', 'ru', ['order', 'checkout']), 'what a person wrote stays');
        $this->assertSame(['b'], $translator->getMachineKeys('m', 'ru'));
        $this->assertSame('{"a":"Касса","b":"Корзина","c":"В кассу"}', $translator->getFile('json', 'm', 'ru'));
        $this->assertSame(['Checkout', 'Cart', 'To checkout', 'Checkout'], $memory->machine->requests);

        $this->assertSame(0, $translator->deleteMachineTranslationsOfFile('m', 'en'), 'the messages themselves');
        $this->assertSame(2, $translator->deleteMachineTranslationsOfFile('m', 'ru'));
    }

    private function glossary(): Glossary
    {
        return new Glossary(['Acme Pay'], ['checkout' => ['ru' => 'оформление заказа']]);
    }
}
