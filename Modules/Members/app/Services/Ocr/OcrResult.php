<?php

namespace Modules\Members\Services\Ocr;

final readonly class OcrResult
{
    public function __construct(
        public string $rawText,
        public string $engine,
        public ?float $confidence = null,
    ) {}
}
