<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

/**
 * Works out what an uploaded document really is and how many pages it has.
 */
class DocumentInspector
{
    public function __construct(private readonly PdfPageCounter $pdfPageCounter)
    {
    }

    /** File extension taken from the content of the file, not from the name the browser sent. */
    public function extension(UploadedFile $file): string
    {
        $extension = strtolower((string) $file->guessExtension());

        return $extension === 'jpeg' ? 'jpg' : $extension;
    }

    /**
     * Page count, or null when the server cannot establish it
     * (password-protected PDF, old .doc, .docx without page information).
     */
    public function pageCount(string $path, string $extension): ?int
    {
        return match ($extension) {
            'pdf' => $this->pdfPageCounter->count($path),
            'docx' => $this->docxPageCount($path),
            'doc', 'txt' => null,
            default => 1,
        };
    }

    private function docxPageCount(string $path): ?int
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return null;
        }
        $properties = $zip->getFromName('docProps/app.xml', 65536);
        $zip->close();

        if ($properties && preg_match('/<Pages>(\d{1,5})<\/Pages>/', $properties, $m) && (int) $m[1] > 0) {
            return (int) $m[1];
        }

        return null;
    }
}
