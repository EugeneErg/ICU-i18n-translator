<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use InvalidArgumentException;

final class InvalidPaginationException extends InvalidArgumentException implements TranslatorExceptionInterface
{
    public function __construct(int $pageSize, int $page)
    {
        parent::__construct('Page size and page must be positive, got page size ' . $pageSize . ' and page ' . $page . '.');
    }
}
