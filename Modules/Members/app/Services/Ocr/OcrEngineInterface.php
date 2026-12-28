<?php

namespace Modules\Members\Services\Ocr;

interface OcrEngineInterface
{
    /**
     * Extrait le texte brut d'une image ou d'un PDF stocké localement.
     *
     * @throws OcrUnavailableException
     */
    public function extractText(string $absolutePath): OcrResult;

    public function name(): string;
}
