<?php

namespace App\Import;

use ZipArchive;

/** Looks at the .xlsx as an untrusted zip before any spreadsheet library opens it (RULES 7). */
final class PackageCheck
{
    public const int MAX_FILE = 10 * 1024 * 1024;
    public const int MAX_UNPACKED = 100 * 1024 * 1024;
    public const int MAX_PARTS = 2000;

    /** Tags and attributes in all parts. Each costs the spreadsheet library a few hundred bytes that PHP's memory limit does not see. */
    public const int MAX_MARKUP = 2_500_000;

    /** @return array{pictures:int, charts:int, textBoxes:list<string>, externalLinks:int} things the reader would not show */
    public static function inspect(string $path): array
    {
        if (! is_file($path) || filesize($path) > self::MAX_FILE) {
            throw new RefusedFile('The file is larger than 10 MB.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RefusedFile('This is not an .xlsx workbook, or it is protected with a password.');
        }
        try {
            return self::walk($zip);
        } finally {
            $zip->close();
        }
    }

    private static function walk(ZipArchive $zip): array
    {
        if ($zip->numFiles > self::MAX_PARTS) {
            throw new RefusedFile('The workbook has too many parts inside.');
        }
        if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName('xl/workbook.xml') === false) {
            throw new RefusedFile('This is not an .xlsx workbook.');
        }
        $found = ['pictures' => 0, 'charts' => 0, 'textBoxes' => [], 'externalLinks' => 0];
        $unpacked = $markup = $filled = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('~vbaProject|macrosheets/~i', $name)) {
                throw new RefusedFile('The workbook contains macros. Save it as a plain .xlsx and try again.');
            }
            $found['pictures'] += (int) str_starts_with($name, 'xl/media/');
            $found['charts'] += (int) preg_match('~^xl/charts/chart\d*\.xml$~', $name);
            $found['externalLinks'] += (int) preg_match('~^xl/externalLinks/[^/]+\.xml$~', $name);

            // Sizes written in a zip can lie, so the real bytes are counted while reading.
            $isXml = (bool) preg_match('~\.(xml|rels|vml)$~i', $name);
            $isChart = str_starts_with($name, 'xl/charts/');
            $isDrawing = (bool) preg_match('~^xl/drawings/[^/]+\.xml$~', $name);
            $stream = $zip->getStreamIndex($i);
            if ($stream === false) {
                throw new RefusedFile('The workbook is protected with a password or damaged.');
            }
            $tail = '';
            $drawing = '';
            while (! feof($stream)) {
                $chunk = fread($stream, 65536);
                if ($chunk === false) {
                    throw new RefusedFile('The workbook is damaged.');
                }
                $unpacked += strlen($chunk);
                if ($unpacked > self::MAX_UNPACKED) {
                    throw new RefusedFile('The workbook unpacks to more than 100 MB.');
                }
                // XML can also be written in UTF-16, so zero bytes are dropped before looking.
                if ($isXml && preg_match('~<!(DOCTYPE|ENTITY)~i', str_replace("\0", '', $tail.$chunk))) {
                    throw new RefusedFile('The workbook contains XML with a document type, which Excel never writes.');
                }
                // Any part can be named as a sheet, whatever its file name says, so these are counted in all of them.
                $plain = str_replace("\0", '', $chunk);
                $markup += substr_count($plain, '<') - substr_count($plain, '</') + substr_count($plain, '="') + substr_count($plain, "='");
                if ($markup > self::MAX_MARKUP) {
                    throw new RefusedFile('The workbook has too many empty cells or too much formatting inside.');
                }
                $filled += $isChart ? 0 : preg_match_all('~<(?:\w+:)?(?:v|is)[\s>]~', $plain);
                if ($filled > WorkbookReader::MAX_CELLS) {
                    throw new RefusedFile('The workbook has more than 200,000 filled cells.');
                }
                $tail = substr($chunk, -32);
                if ($isDrawing) {
                    $drawing .= $chunk;
                }
            }
            fclose($stream);
            foreach (self::textBoxes($drawing) as $text) {
                $found['textBoxes'][] = $text;
            }
        }

        return $found;
    }

    /** @return list<string> */
    private static function textBoxes(string $xml): array
    {
        $texts = [];
        preg_match_all('~<(?:\w+:)?txBody>(.*?)</(?:\w+:)?txBody>~s', $xml, $bodies);
        foreach ($bodies[1] as $body) {
            preg_match_all('~<a:t(?:\s[^>]*)?>(.*?)</a:t>~s', $body, $runs);
            $text = trim(html_entity_decode(implode(' ', $runs[1]), ENT_QUOTES | ENT_XML1, 'UTF-8'));
            if ($text !== '') {
                $texts[] = $text;
            }
        }

        return $texts;
    }
}
