<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

final class LegalActPdfImport
{
    /** @return array<string, string> */
    public function extract(string $file): array
    {
        $process = new Process([config('legal_import.pdftotext'), '-layout', '-enc', 'UTF-8', $file, '-'], timeout: 25);
        try {
            $process->mustRun();
        } catch (RuntimeException) {
            throw new RuntimeException('PDF extraction failed. Verify that Poppler is installed and the PDF is readable and unlocked.');
        }

        return $this->sections($process->getOutput());
    }

    /** @return array<string, string> */
    public function sections(string $text): array
    {
        $text = str_replace(["\r\n", "\r", "\f"], "\n", $text);
        $text = preg_replace('/^\h*\d+\h*$/m', '', $text);
        preg_match_all('/^\h*(?:Section\h+)?([1-9]\d{0,3}[A-Z]?)\.\h+(?=\S)/mi', $text, $matches, PREG_OFFSET_CAPTURE);

        $sections = [];
        foreach ($matches[0] as $index => [$marker, $offset]) {
            $end = $matches[0][$index + 1][1] ?? strlen($text);
            $number = strtoupper($matches[1][$index][0]);
            // Acts commonly repeat section numbers in an arrangement of sections.
            // The final occurrence normally begins the substantive provision.
            $sections[$number] = trim(substr($text, $offset + strlen($marker), $end - $offset - strlen($marker)));
        }

        return array_filter($sections, static fn (string $body): bool => $body !== '');
    }
}
