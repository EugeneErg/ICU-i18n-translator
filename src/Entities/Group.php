<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Entities;

use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;

final readonly class Group
{
    public function __construct(
        public GroupId $id,
        public string $originalPattern,
        public string $pattern,
        public string $locale,
        public string|null $context = null,
    ) {
    }
}
