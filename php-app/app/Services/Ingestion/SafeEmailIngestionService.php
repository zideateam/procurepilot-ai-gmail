<?php

namespace App\Services\Ingestion;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetFactory;
use PhpOffice\PhpWord\IOFactory as WordFactory;
use Smalot\PdfParser\Parser as PdfParser;
use ZBateson\MailMimeParser\Message;
use ZipArchive;

class SafeEmailIngestionService
{
    private const MAX_EMAIL_BYTES = 5_000_000;

    private const MAX_ATTACHMENT_BYTES = 10_000_000;

    private const MAX_TOTAL_ATTACHMENT_BYTES = 20_000_000;

    private const MAX_MIME_PARTS = 60;

    private const MAX_TEXT_BYTES = 100_000;

    private const MAX_ZIP_ENTRIES = 200;

    private const MAX_ZIP_UNCOMPRESSED_BYTES = 30_000_000;

    private const MAX_ZIP_RATIO = 50;

    private const MAX_PDF_PAGES = 40;

    private const MAX_SHEETS = 10;

    private const MAX_ROWS = 1_000;

    private const MAX_COLUMNS = 50;

    public function __construct(private EvidenceBundleValidator $validator) {}

    /** @return array<string, mixed> */
    public function parseEml(string $rawEml, string $gmailMessageId): array
    {
        return $this->parseForStorage($rawEml, $gmailMessageId)['bundle'];
    }

    /** @return array{bundle:array<string, mixed>,attachments:array<int, array{content:string,source:array<string, string>}>} */
    public function parseForStorage(string $rawEml, string $gmailMessageId): array
    {
        if (strlen($rawEml) > self::MAX_EMAIL_BYTES) {
            throw new ParseRejected('email_too_large');
        }
        $message = Message::from($rawEml, false);
        $parts = $message->getAllParts();
        if (count($parts) > self::MAX_MIME_PARTS) {
            throw new ParseRejected('too_many_mime_parts');
        }

        $bundle = [
            'schema_version' => '1.0',
            'source' => ['gmail_message_id' => $gmailMessageId, 'mime_message_sha256' => hash('sha256', $rawEml)],
            'body' => [], 'evidence' => [], 'rejections' => [], 'warnings' => [],
        ];
        $plain = $this->cleanText((string) ($message->getTextContent() ?? ''));
        $html = $this->cleanText(strip_tags((string) ($message->getHtmlContent() ?? '')));
        if ($plain !== '') {
            $bundle['body'][] = ['format' => 'text/plain', 'text' => $plain, 'source' => ['gmail_message_id' => $gmailMessageId, 'mime_part' => 'body/plain']];
            $bundle['evidence'][] = ['kind' => 'email_body', 'text' => $plain, 'source' => ['gmail_message_id' => $gmailMessageId, 'mime_part' => 'body/plain']];
        }
        if ($html !== '' && $html !== $plain) {
            $bundle['body'][] = ['format' => 'text/html', 'text' => $html, 'source' => ['gmail_message_id' => $gmailMessageId, 'mime_part' => 'body/html']];
            $bundle['evidence'][] = ['kind' => 'email_body', 'text' => $html, 'source' => ['gmail_message_id' => $gmailMessageId, 'mime_part' => 'body/html']];
        }

        $totalBytes = 0;
        $acceptedAttachments = [];
        foreach ($message->getAllAttachmentParts() as $index => $part) {
            $content = (string) $part->getContent();
            $totalBytes += strlen($content);
            $declaredMime = method_exists($part, 'getContentType') ? (string) $part->getContentType() : 'application/octet-stream';
            $source = [
                'gmail_message_id' => $gmailMessageId,
                'mime_part' => 'attachment/'.($index + 1),
                'filename' => $this->safeFilename($part->getFilename() ?? 'attachment.bin'),
                'sha256' => hash('sha256', $content),
                'byte_size' => (string) strlen($content),
                'mime_type' => $declaredMime,
            ];
            try {
                if (strlen($content) === 0) {
                    throw new ParseRejected('empty_attachment');
                }
                if (strlen($content) > self::MAX_ATTACHMENT_BYTES || $totalBytes > self::MAX_TOTAL_ATTACHMENT_BYTES) {
                    throw new ParseRejected('attachment_size_limit');
                }
                $attachmentEvidence = $this->parseAttachment($content, $source);
                foreach ($attachmentEvidence as $evidence) {
                    $bundle['evidence'][] = $evidence;
                }
                if ($attachmentEvidence !== []) {
                    $acceptedAttachments[] = ['content' => $content, 'source' => $source];
                }
            } catch (ParseRejected $exception) {
                $bundle['rejections'][] = ['code' => $exception->getMessage(), 'source' => $source];
            }
        }

        return ['bundle' => $this->validator->validate($bundle), 'attachments' => $acceptedAttachments];
    }

    /** @param array<string, string> $source @return array<int, array<string, mixed>> */
    private function parseAttachment(string $content, array $source): array
    {
        $extension = strtolower(pathinfo($source['filename'], PATHINFO_EXTENSION));
        $this->assertDeclaredAndSignature($content, $extension);

        return match ($extension) {
            'txt' => [$this->evidence('attachment_text', $this->cleanText($this->decodeText($content)), $source)],
            'pdf' => $this->parsePdf($content, $source),
            'xlsx', 'xls' => $this->parseSpreadsheet($content, $source, $extension),
            'docx' => [$this->evidence('document_text', $this->parseDocx($content), $source)],
            default => throw new ParseRejected('unsupported_attachment_type'),
        };
    }

    private function assertDeclaredAndSignature(string $content, string $extension): void
    {
        if (in_array($extension, ['xlsm', 'docm'], true)) {
            throw new ParseRejected('macro_enabled_office_document');
        }
        $signature = substr($content, 0, 8);
        $valid = match ($extension) {
            'pdf' => str_starts_with($content, '%PDF-'),
            'xlsx', 'docx' => str_starts_with($signature, "PK\x03\x04"),
            'xls' => $signature === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1",
            'txt' => ! str_starts_with($signature, "PK\x03\x04") && ! str_starts_with($content, '%PDF-'),
            default => false,
        };
        if (! $valid) {
            throw new ParseRejected('signature_extension_mismatch');
        }
    }

    /** @param array<string, string> $source @return array<int, array<string, mixed>> */
    private function parsePdf(string $content, array $source): array
    {
        if (str_contains($content, '/Encrypt')) {
            throw new ParseRejected('encrypted_pdf');
        }
        $path = $this->temporaryFile($content, 'pdf');
        try {
            $document = (new PdfParser)->parseFile($path);
            $pages = $document->getPages();
            if (count($pages) === 0 || count($pages) > self::MAX_PDF_PAGES) {
                throw new ParseRejected('pdf_page_limit');
            }
            $evidence = [];
            foreach ($pages as $number => $page) {
                $text = $this->cleanText($page->getText());
                if ($text !== '') {
                    $evidence[] = $this->evidence('pdf_text', $text, $source + ['pdf_page' => (string) ($number + 1)]);
                }
            }
            if ($evidence === []) {
                throw new ParseRejected('scanned_or_no_extractable_pdf_text');
            }

            return $evidence;
        } catch (ParseRejected $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw new ParseRejected('malformed_pdf');
        } finally {
            @unlink($path);
        }
    }

    /** @param array<string, string> $source @return array<int, array<string, mixed>> */
    private function parseSpreadsheet(string $content, array $source, string $extension): array
    {
        if ($extension === 'xlsx') {
            $this->inspectZip($content, ['[Content_Types].xml', 'xl/workbook.xml'], 'macro_enabled_office_document');
        }
        $path = $this->temporaryFile($content, $extension);
        try {
            $reader = SpreadsheetFactory::createReader($extension === 'xls' ? 'Xls' : 'Xlsx');
            $reader->setReadDataOnly(true)->setReadEmptyCells(false);
            $spreadsheet = $reader->load($path);
            if ($spreadsheet->getSheetCount() > self::MAX_SHEETS) {
                throw new ParseRejected('spreadsheet_sheet_limit');
            }
            $evidence = [];
            foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
                $rows = min($sheet->getHighestRow(), self::MAX_ROWS);
                $columns = min(Coordinate::columnIndexFromString($sheet->getHighestColumn()), self::MAX_COLUMNS);
                for ($row = 1; $row <= $rows; $row++) {
                    for ($column = 1; $column <= $columns; $column++) {
                        $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($column).$row);
                        $value = $cell->getValue();
                        if (is_string($value) && str_starts_with($value, '=')) {
                            continue;
                        }
                        $text = $this->cleanText(is_scalar($value) ? (string) $value : '');
                        if ($text !== '') {
                            $evidence[] = $this->evidence('spreadsheet_cell', $text, $source + ['excel_sheet' => $sheet->getTitle(), 'excel_cell' => Coordinate::stringFromColumnIndex($column).$row]);
                        }
                    }
                }
            }
            $spreadsheet->disconnectWorksheets();

            return $evidence;
        } catch (ParseRejected $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw new ParseRejected('malformed_spreadsheet');
        } finally {
            @unlink($path);
        }
    }

    private function parseDocx(string $content): string
    {
        $this->inspectZip($content, ['[Content_Types].xml', 'word/document.xml'], 'macro_enabled_office_document');
        $path = $this->temporaryFile($content, 'docx');
        try {
            $word = WordFactory::load($path, 'Word2007');
            $text = $this->cleanText($this->collectWordText($word->getSections()));
            if ($text === '') {
                throw new ParseRejected('empty_docx');
            }

            return $text;
        } catch (ParseRejected $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw new ParseRejected('malformed_docx');
        } finally {
            @unlink($path);
        }
    }

    private function inspectZip(string $content, array $requiredEntries, string $macroError): void
    {
        $path = $this->temporaryFile($content, 'zip');
        $zip = new ZipArchive;
        try {
            if ($zip->open($path) !== true || $zip->numFiles > self::MAX_ZIP_ENTRIES) {
                throw new ParseRejected('unsafe_zip_container');
            }
            $uncompressed = 0;
            $names = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                $names[] = $stat['name'];
                $uncompressed += (int) $stat['size'];
                $compressed = max(1, (int) $stat['comp_size']);
                if ($uncompressed > self::MAX_ZIP_UNCOMPRESSED_BYTES || ((int) $stat['size'] / $compressed) > self::MAX_ZIP_RATIO) {
                    throw new ParseRejected('zip_bomb_limit');
                }
            }
            if (array_diff($requiredEntries, $names) !== []) {
                throw new ParseRejected('invalid_office_container');
            }
            if (collect($names)->contains(fn ($name) => str_contains(strtolower($name), 'vbaproject.bin'))) {
                throw new ParseRejected($macroError);
            }
        } finally {
            $zip->close();
            @unlink($path);
        }
    }

    private function collectWordText(iterable $elements): string
    {
        $text = '';
        foreach ($elements as $element) {
            if (method_exists($element, 'getText')) {
                $value = $element->getText();
                $text .= is_scalar($value) ? ' '.$value : '';
            }
            if (method_exists($element, 'getElements')) {
                $text .= ' '.$this->collectWordText($element->getElements());
            }
            if (method_exists($element, 'getTextObject') && $element->getTextObject()) {
                $text .= ' '.$this->collectWordText([$element->getTextObject()]);
            }
        }

        return $text;
    }

    /** @param array<string, string> $source @return array<string, mixed> */
    private function evidence(string $kind, string $text, array $source): array
    {
        return ['kind' => $kind, 'text' => $text, 'source' => $source];
    }

    private function temporaryFile(string $content, string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'procurepilot_');
        if ($path === false) {
            throw new ParseRejected('temporary_storage_failure');
        }
        $target = $path.'.'.$extension;
        if (! rename($path, $target) || file_put_contents($target, $content, LOCK_EX) === false) {
            @unlink($path);
            @unlink($target);
            throw new ParseRejected('temporary_storage_failure');
        }

        return $target;
    }

    private function decodeText(string $content): string
    {
        $encoding = mb_detect_encoding($content, ['UTF-8', 'Windows-1252', 'ISO-8859-1'], true) ?: 'UTF-8';

        return mb_convert_encoding($content, 'UTF-8', $encoding);
    }

    private function cleanText(string $text): string
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', ' ', $text) ?? '';

        return trim(mb_strcut($text, 0, self::MAX_TEXT_BYTES, 'UTF-8'));
    }

    private function safeFilename(string $filename): string
    {
        return mb_substr(basename(str_replace('\\', '/', $filename)), 0, 255);
    }
}
