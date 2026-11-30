<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\BatchTranslatorInterface;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\LostPlaceholderException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslationFailedException;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Exception;

use function count;

/**
 * Asks the translation providers in order. A provider that fails or changes the
 * argument placeholders is skipped and the next one able to translate is tried —
 * for every text separately, so one bad text of a batch does not discard the rest.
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

    private static function failed(Exception|null $failure): TranslationFailedException
    {
        return new TranslationFailedException(
            $failure === null ? 'All translation providers failed.' : 'All translation providers failed: ' . $failure->getMessage(),
            0,
            $failure,
        );
    }

    /**
     * @param callable(): list<string|Variable> $translate
     *
     * @return Exception|list<string|Variable>
     */
    private static function attempt(callable $translate): array|Exception
    {
        try {
            return $translate();
        } catch (Exception $exception) {
            return $exception;
        }
    }

    /**
     * Every placeholder must come back, and no unknown one may appear.
     *
     * @param array<string|Variable> $source
     * @param array<string|Variable> $translated
     *
     * @return list<string|Variable>
     *
     * @throws LostPlaceholderException
     */
    private static function checked(array $source, array $translated): array
    {
        $expected = self::placeholders($source);
        $actual = self::placeholders($translated);

        if (array_values(array_unique($actual)) !== $expected) {
            throw new LostPlaceholderException($expected, $actual);
        }

        return array_values($translated);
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
     * @param list<list<string|Variable>> $patterns
     *
     * @return list<list<string|Variable>> translations in the same order
     *
     * @throws TranslationFailedException|UnexpectedTranslateDirectionException
     */
    public function translateMany(array $patterns, string $fromLocale, string $toLocale, string|null $context): array
    {
        if ($patterns === []) {
            return [];
        }

        $pending = $patterns;
        $results = [];
        $failure = null;
        $attempted = false;

        foreach ($this->providers as $provider) {
            if (!$provider->canTranslate($toLocale, $fromLocale)) {
                continue;
            }

            $attempted = true;

            foreach ($this->ask($provider, $pending, $fromLocale, $toLocale, $context) as $index => $translated) {
                if ($translated instanceof Exception) {
                    $failure = $translated;

                    continue;
                }

                $results[$index] = $translated;
                unset($pending[$index]);
            }

            if ($pending === []) {
                ksort($results);

                return array_values($results);
            }
        }

        if (!$attempted) {
            throw new UnexpectedTranslateDirectionException();
        }

        throw self::failed($failure);
    }

    /**
     * @param list<string|Variable> $pattern
     *
     * @throws TranslationFailedException|UnexpectedTranslateDirectionException
     */
    public function translateWithDetect(array $pattern, string $toLocale, string|null $context): Translated
    {
        $failure = null;
        $attempted = false;

        foreach ($this->providers as $provider) {
            if (!$provider->canTranslate($toLocale)) {
                continue;
            }

            $attempted = true;

            try {
                $result = $provider->translateWithDetect($pattern, $toLocale, $context);

                if ($result->locale === '') {
                    throw new TranslationFailedException('The provider could not detect the language.');
                }

                return new Translated($result->locale, self::checked($pattern, $result->pattern));
            } catch (Exception $exception) {
                $failure = $exception;
            }
        }

        if (!$attempted) {
            throw new UnexpectedTranslateDirectionException();
        }

        throw self::failed($failure);
    }

    /**
     * Translations of the pending texts by one provider; a failed text maps to its exception.
     *
     * @param array<int, list<string|Variable>> $pending
     *
     * @return array<int, Exception|list<string|Variable>>
     */
    private function ask(TranslatorInterface $provider, array $pending, string $fromLocale, string $toLocale, string|null $context): array
    {
        $result = [];

        if ($provider instanceof BatchTranslatorInterface && count($pending) > 1) {
            try {
                $translated = $provider->translateBatch(array_values($pending), $fromLocale, $toLocale, $context);
            } catch (Exception $exception) {
                return array_map(static fn (): Exception => $exception, $pending);
            }

            if (count($translated) !== count($pending)) {
                $mismatch = new TranslationFailedException(
                    'The provider returned ' . count($translated) . ' translations for ' . count($pending) . ' texts.',
                );

                return array_map(static fn (): Exception => $mismatch, $pending);
            }

            foreach (array_keys($pending) as $position => $index) {
                $result[$index] = self::attempt(static fn (): array => self::checked($pending[$index], $translated[$position] ?? []));
            }

            return $result;
        }

        foreach ($pending as $index => $pattern) {
            $result[$index] = self::attempt(static fn (): array => self::checked(
                $pattern,
                $provider->translate($pattern, $fromLocale, $toLocale, $context),
            ));
        }

        return $result;
    }
}
