<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\LostPlaceholderException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslationFailedException;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Exception;

/**
 * Asks the translation providers in order. A provider that fails or changes the
 * argument placeholders is skipped and the next one able to translate is tried.
 *
 * @internal
 */
final readonly class ProviderChain
{
    /**
     * @param TranslatorInterface[] $providers
     */
    public function __construct(private array $providers)
    {
    }

    /**
     * Every placeholder must come back, and no unknown one may appear.
     *
     * @param array<string|Variable> $source
     * @param array<string|Variable> $translated
     */
    private static function assertPlaceholders(array $source, array $translated): void
    {
        $expected = self::placeholders($source);
        $actual = self::placeholders($translated);

        if (array_values(array_unique($actual)) !== $expected) {
            throw new LostPlaceholderException($expected, $actual);
        }
    }

    /**
     * @param array<string|Variable> $pattern
     *
     * @return list<int>
     */
    private static function placeholders(array $pattern): array
    {
        $result = [];

        foreach ($pattern as $item) {
            if ($item instanceof Variable) {
                $result[] = $item->value;
            }
        }

        sort($result);

        return $result;
    }

    /**
     * @param list<string|Variable> $pattern
     *
     * @return list<string|Variable>
     *
     * @throws TranslationFailedException|UnexpectedTranslateDirectionException
     */
    public function translate(array $pattern, string $fromLocale, string $toLocale, string|null $context): array
    {
        $translated = $this->attempt(
            $pattern,
            static fn (TranslatorInterface $provider): bool => $provider->canTranslate($toLocale, $fromLocale),
            static fn (TranslatorInterface $provider): Translated => new Translated(
                $fromLocale,
                $provider->translate($pattern, $fromLocale, $toLocale, $context),
            ),
        )->pattern;

        return array_values($translated);
    }

    /**
     * @param list<string|Variable> $pattern
     *
     * @throws TranslationFailedException|UnexpectedTranslateDirectionException
     */
    public function translateWithDetect(array $pattern, string $toLocale, string|null $context): Translated
    {
        return $this->attempt(
            $pattern,
            static fn (TranslatorInterface $provider): bool => $provider->canTranslate($toLocale),
            static function (TranslatorInterface $provider) use ($pattern, $toLocale, $context): Translated {
                $result = $provider->translateWithDetect($pattern, $toLocale, $context);

                if ($result->locale === '') {
                    throw new TranslationFailedException('The provider could not detect the language.');
                }

                return $result;
            },
        );
    }

    /**
     * @param list<string|Variable> $pattern
     * @param callable(TranslatorInterface): bool $supports
     * @param callable(TranslatorInterface): Translated $call
     */
    private function attempt(array $pattern, callable $supports, callable $call): Translated
    {
        $failure = null;

        foreach ($this->providers as $provider) {
            if (!$supports($provider)) {
                continue;
            }

            try {
                $result = $call($provider);
                self::assertPlaceholders($pattern, $result->pattern);

                return new Translated($result->locale, array_values($result->pattern));
            } catch (Exception $exception) {
                $failure = $exception;
            }
        }

        if ($failure !== null) {
            throw new TranslationFailedException('All translation providers failed: ' . $failure->getMessage(), 0, $failure);
        }

        throw new UnexpectedTranslateDirectionException();
    }
}
