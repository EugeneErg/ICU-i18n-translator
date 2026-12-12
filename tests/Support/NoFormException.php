<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use RuntimeException;

/**
 * What a formatter throws for a message that has no form in its format.
 */
final class NoFormException extends RuntimeException implements TranslatorExceptionInterface
{
}
