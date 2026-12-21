<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use Closure;
use EugeneErg\IcuI18nTranslator\BatchTranslatorInterface;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\LostPlaceholderException;
use EugeneErg\IcuI18nTranslator\Exceptions\PartialBatchException;
use EugeneErg\IcuI18nTranslator\Exceptions\PartiallyTranslatedPatternsException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslationFailedException;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Exception;

use function count;

/**
 * Asks the translation providers in order. A provider that fails, changes the
 * argument placeholders or gives what the caller does not accept is skipped and the
 * next one able to translate is tried — for every text separately, so one bad text
 * of a batch does not discard the rest.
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
     * @param (Closure(int, list<string|Variable>): void)|null $accept throws for a translation of the pattern at the index that does not fit
     *
     * @return list<list<string|Variable>> translations in the same order
     *
     * @throws PartiallyTranslatedPatternsException some texts translated, no provider translated the others
     * @throws TranslationFailedException|UnexpectedTranslateDirectionException
     */
    public function translateMany(array $patterns, string $fromLocale, string $toLocale, string|null $context, Closure|null $accept = null): array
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

            foreach ($this->ask($provider, $pending, $fromLocale, $toLocale, $context, $accept) as $index => $translated) {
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

        // what was translated is kept: one text no provider translates must not cost the others
        throw $results === [] ? self::failed($failure) : new PartiallyTranslatedPatternsException($results, self::failed($failure));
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
     * @param (Closure(int, list<string|Variable>): void)|null $accept
     *
     * @return array<int, Exception|list<string|Variable>>
     */
    private function ask(TranslatorInterface $provider, array $pending, string $fromLocale, string $toLocale, string|null $context, Closure|null $accept): array
    {
        $result = [];
        $checked = static function (int $index, array $translated) use ($pending, $accept): array {
            $translated = self::checked($pending[$index], $translated);

            if ($accept !== null) {
                $accept($index, $translated);
            }

            return $translated;
        };

        if ($provider instanceof BatchTranslatorInterface && count($pending) > 1) {
            try {
                $translated = $provider->translateBatch(array_values($pending), $fromLocale, $toLocale, $context);
            } catch (PartialBatchException $partial) {
                // the texts it translated are kept; the others fail with its reason
                $reason = $partial->getPrevious() instanceof Exception ? $partial->getPrevious() : $partial;

                foreach (array_keys($pending) as $position => $index) {
                    $result[$index] = isset($partial->translated[$position])
                        ? self::attempt(static fn (): array => $checked($index, $partial->translated[$position]))
                        : $reason;
                }

                return $result;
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
                $result[$index] = self::attempt(static fn (): array => $checked($index, $translated[$position] ?? []));
            }

            return $result;
        }

        foreach ($pending as $index => $pattern) {
            $result[$index] = self::attempt(static fn (): array => $checked(
                $index,
                $provider->translate($pattern, $fromLocale, $toLocale, $context),
            ));
        }

        return $result;
    }
}
