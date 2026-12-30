<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use Closure;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\LostPlaceholderException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslationFailedException;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Exception;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

use function count;

/**
 * Asks the translation providers in order. A text that a provider fails, whose argument placeholders it changes or
 * that the caller does not accept goes to the next provider able to translate; the others are kept.
 *
 * @internal
 */
final readonly class ProviderChain
{
    /**
     * @param TranslatorInterface[] $providers
     * @param LoggerInterface $logger told of a provider that fails a whole request: the next one hides it
     */
    public function __construct(private array $providers, private LoggerInterface $logger = new NullLogger())
    {
    }

    /**
     * Every placeholder must come back, and no unknown one may appear.
     *
     * @throws LostPlaceholderException
     */
    private static function check(SourceText $source, Translated $translated): void
    {
        $expected = self::placeholders($source->pattern);
        $actual = self::placeholders($translated->pattern);

        if (array_values(array_unique($actual)) !== $expected) {
            throw new LostPlaceholderException($expected, $actual);
        }
    }

    /**
     * @param list<string|Variable> $pattern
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
     * The answer of a provider with what does not fit among the failures.
     *
     * @param array<int, SourceText> $texts
     * @param (Closure(int, Translated): void)|null $accept
     */
    private static function checked(TranslationResult $result, array $texts, bool $detect, Closure|null $accept): TranslationResult
    {
        $translated = [];
        $failures = [];

        foreach ($texts as $index => $text) {
            $answer = $result->translated[$index] ?? null;

            try {
                if ($answer === null) {
                    throw $result->failures[$index] ?? new TranslationFailedException('The provider gave no translation.');
                }

                if ($detect && ($answer->locale ?? '') === '') {
                    throw new TranslationFailedException('The provider could not detect the language.');
                }

                self::check($text, $answer);

                if ($accept !== null) {
                    $accept($index, $answer);
                }

                $translated[$index] = $answer;
            } catch (Exception $exception) {
                $failures[$index] = $exception;
            }
        }

        return new TranslationResult($translated, $failures);
    }

    /**
     * Whether a provider translates in this direction. One that cannot be asked now, a wrong key or a service that is
     * down, translates nothing.
     */
    public function canTranslate(string $toLocale, string|null $fromLocale): bool
    {
        foreach ($this->providers as $provider) {
            try {
                if ($provider->canTranslate($toLocale, $fromLocale)) {
                    return true;
                }
            } catch (Exception) {
                continue;
            }
        }

        return false;
    }

    /**
     * @param (Closure(int, Translated): void)|null $accept throws for a translation of the text at the index that does not fit
     *
     * @return TranslationResult every text of the request is in one of its lists, a failed one with the failure of the
     *                           last provider
     *
     * @throws TranslationFailedException every provider failed the whole request of several texts: they are down or out
     *                                    of their quota, and it is not the texts
     * @throws UnexpectedTranslateDirectionException no provider translates in this direction
     */
    public function translate(TranslationRequest $request, Closure|null $accept = null): TranslationResult
    {
        $pending = $request->texts;
        $translated = [];
        $failures = [];
        $attempted = $pending === [];
        $answered = false;

        foreach ($this->providers as $provider) {
            if ($pending === []) {
                break;
            }

            try {
                // providers ask the service for its languages here: a wrong key fails now, not in translate()
                if (!$provider->canTranslate($request->toLocale, $request->fromLocale)) {
                    continue;
                }

                $result = self::checked(
                    $provider->translate(new TranslationRequest($pending, $request->toLocale, $request->fromLocale)),
                    $pending,
                    $request->fromLocale === null,
                    $accept,
                );
                $answered = true;
            } catch (Exception $exception) {
                $this->logger->warning('Translation provider {provider} failed ({from} to {to}): {message}', [
                    'provider' => $provider::class,
                    'from' => $request->fromLocale ?? 'any language',
                    'to' => $request->toLocale,
                    'message' => $exception->getMessage(),
                    'exception' => $exception,
                ]);
                $result = new TranslationResult([], array_map(static fn (): Exception => $exception, $pending));
            }

            $attempted = true;
            $translated += $result->translated;
            $failures = $result->failures;
            $pending = array_diff_key($pending, $result->translated);
        }

        if (!$attempted) {
            throw UnexpectedTranslateDirectionException::noProvider($request->fromLocale, $request->toLocale);
        }

        if (!$answered && count($pending) > 1) {
            throw TranslationFailedException::ofProviders($failures[array_key_first($pending)]);
        }

        ksort($translated);

        return new TranslationResult($translated, $failures);
    }
}
