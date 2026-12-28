<?php

namespace Modules\Members\Services\Ocr;

use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class TesseractOcrEngine implements OcrEngineInterface
{
    public function name(): string
    {
        return 'tesseract';
    }

    public function extractText(string $absolutePath): OcrResult
    {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            throw new OcrUnavailableException('Le fichier documentaire est introuvable ou illisible.');
        }

        $binary = (string) config('ocr.tesseract_binary', 'tesseract');
        if (! $this->binaryAvailable($binary)) {
            throw new OcrUnavailableException(
                'Le service de vérification OCR est actuellement indisponible (Tesseract OCR non installé sur le serveur).'
            );
        }

        $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
        $imagesToScan = [$absolutePath];
        $tempImages = [];

        if ($extension === 'pdf') {
            $imagesToScan = $this->convertPdfToImages($absolutePath);
            $tempImages = $imagesToScan;
        }

        $languages = (string) config('ocr.languages', 'fra+eng');
        $timeout = (int) config('ocr.timeout_seconds', 30);
        $chunks = [];

        try {
            foreach ($imagesToScan as $imagePath) {
                // Première passe avec PSM 3 (segmentation automatique complète)
                $firstPass = $this->runTesseract($binary, $imagePath, $languages, '3', $timeout);

                // Seconde passe avec PSM 6 (bloc uniforme de texte) si le résultat
                // est trop court, signe d'une segmentation peu fiable. On garde
                // le texte le plus long sans jamais effectuer de substitution
                // de caractères (I→1, O→0, etc. interdites).
                if (strlen(trim($firstPass)) < 10) {
                    $secondPass = $this->runTesseract($binary, $imagePath, $languages, '6', $timeout);
                    $firstPass = strlen(trim($secondPass)) > strlen(trim($firstPass))
                        ? $secondPass
                        : $firstPass;
                }

                $chunks[] = $firstPass;
            }
        } finally {
            foreach ($tempImages as $tmp) {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }

        return new OcrResult(
            rawText: trim(implode("\n", $chunks)),
            engine: $this->name(),
        );
    }

    /**
     * Exécute Tesseract avec un mode de segmentation donné.
     *
     * @throws ProcessFailedException
     */
    private function runTesseract(string $binary, string $imagePath, string $languages, string $psm, int $timeout): string
    {
        $process = new Process([$binary, $imagePath, 'stdout', '-l', $languages, '--psm', $psm]);
        $process->setTimeout($timeout);

        $process->mustRun();

        return $process->getOutput();
    }

    private function binaryAvailable(string $binary): bool
    {
        if (is_file($binary) && is_executable($binary)) {
            return true;
        }

        $probe = new Process([$binary, '--version']);
        $probe->setTimeout(5);

        try {
            $probe->run();

            return $probe->isSuccessful();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return list<string>
     */
    private function convertPdfToImages(string $pdfPath): array
    {
        $pdftoppm = (string) config('ocr.pdftoppm_binary', 'pdftoppm');
        if (! $this->binaryAvailable($pdftoppm)) {
            throw new OcrUnavailableException(
                'La lecture OCR des fichiers PDF nécessite pdftoppm (Poppler). Veuillez fournir une image JPG ou PNG.'
            );
        }

        $prefix = sys_get_temp_dir().DIRECTORY_SEPARATOR.'gesttontine_ocr_'.uniqid('', true);
        $process = new Process([$pdftoppm, '-png', '-r', '200', '-f', '1', '-l', '2', $pdfPath, $prefix]);
        $process->setTimeout((int) config('ocr.timeout_seconds', 30));

        try {
            $process->mustRun();
        } catch (ProcessFailedException $e) {
            throw new OcrUnavailableException('Impossible de convertir le fichier PDF pour la lecture OCR.', 0, $e);
        }

        $files = glob($prefix.'-*.png') ?: [];
        sort($files);

        if (empty($files)) {
            throw new OcrUnavailableException('Aucune page exploitable n’a été extraite du PDF.');
        }

        return $files;
    }
}
