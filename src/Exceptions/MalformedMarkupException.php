<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

/**
 * The text of a message is not well-formed markup of its format: a bare `&` or `<`,
 * a tag that is not closed or closed out of order.
 */
final class MalformedMarkupException extends IncorrectTransferPatternException
{
}
