<?php

namespace Modules\Members\Services\Ocr;

class FakeOcrEngine implements OcrEngineInterface
{
    /** @var array<string, string>|string|null */
    private array|string|null $response = null;

    private bool $unavailable = false;

    public function __construct(array|string|null $response = null)
    {
        $this->response = $response;
    }

    public function name(): string
    {
        return 'fake';
    }

    public function setText(string $text): self
    {
        $this->response = $text;
        $this->unavailable = false;

        return $this;
    }

    public function setUnavailable(bool $unavailable = true): self
    {
        $this->unavailable = $unavailable;

        return $this;
    }

    public function extractText(string $absolutePath): OcrResult
    {
        if ($this->unavailable) {
            throw new OcrUnavailableException('Le service de vérification OCR est actuellement indisponible.');
        }

        if (is_array($this->response)) {
            $text = $this->response[basename($absolutePath)] ?? implode("\n", $this->response);
        } else {
            $text = (string) ($this->response ?? '');
        }

        return new OcrResult(
            rawText: $text,
            engine: $this->name(),
            confidence: $text === '' ? 0.0 : 95.0,
        );
    }
}
