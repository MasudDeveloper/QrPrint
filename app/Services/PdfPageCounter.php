<?php

namespace App\Services;

/**
 * Counts the pages of a PDF by walking its page tree, including PDF 1.5+ files
 * that keep the tree inside compressed object streams.
 */
class PdfPageCounter
{
    private const MAX_INFLATED_BYTES = 64 * 1024 * 1024;
    private const MAX_TREE_NODES = 50000;

    /** Number of pages, or null when the file cannot be read reliably. */
    public function count(string $path): ?int
    {
        $pdf = @file_get_contents($path);
        if ($pdf === false || !str_contains(substr($pdf, 0, 1024), '%PDF-')) {
            return null;
        }

        [$objects, $outsideStreams] = $this->readObjects($pdf);

        if (!preg_match_all('/\/Root\s+(\d+)\s+\d+\s+R/', $outsideStreams, $roots)) {
            return null;
        }
        $catalog = $objects[(int) end($roots[1])] ?? '';
        if (!preg_match('/\/Pages\s+(\d+)\s+\d+\s+R/', $catalog, $match)) {
            return null;
        }

        $pages = $this->countLeaves($objects, (int) $match[1]);

        // A tree that contradicts its own /Count is damaged or doctored, so a person has to look.
        preg_match('/\/Count\s+(\d+)(?!\s+\d+\s+R)\b/', $objects[(int) $match[1]] ?? '', $declared);

        return $pages !== null && (int) ($declared[1] ?? 0) === $pages ? $pages : null;
    }

    /**
     * @return array{0: array<int, string>, 1: string} object bodies by number, and all text outside streams
     */
    private function readObjects(string $pdf): array
    {
        $objects = [];
        $outside = '';
        $offset = 0;
        $inflated = 0;

        while (preg_match('/(?<!\d)(\d{1,10})\s+\d{1,5}\s+obj\b/', $pdf, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $outside .= substr($pdf, $offset, $m[0][1] - $offset);
            $bodyStart = $m[0][1] + strlen($m[0][0]);

            if (!preg_match('/>>\s*stream\r?\n|endobj/', $pdf, $end, PREG_OFFSET_CAPTURE, $bodyStart)) {
                break;
            }
            $isStream = $end[0][0] !== 'endobj';
            $body = substr($pdf, $bodyStart, $end[0][1] - $bodyStart) . ($isStream ? '>>' : '');
            $objects[(int) $m[1][0]] = $body;
            $outside .= $body . "\n";
            $offset = $end[0][1] + strlen($end[0][0]);

            if (!$isStream) {
                continue;
            }

            $dataStart = $offset;
            $dataEnd = $this->streamEnd($pdf, $dataStart, $body);
            if ($dataEnd === null) {
                break;
            }
            $offset = $dataEnd;

            if (preg_match('/\/Type\s*\/ObjStm\b/', $body)) {
                $data = substr($pdf, $dataStart, $dataEnd - $dataStart);
                if (str_contains($body, '/FlateDecode')) {
                    $data = @gzuncompress($data, max(1, self::MAX_INFLATED_BYTES - $inflated));
                }
                if (is_string($data)) {
                    $inflated += strlen($data);
                    $objects = $this->unpackObjectStream($body, $data) + $objects;
                }
            }
        }

        return [$objects, $outside . substr($pdf, $offset)];
    }

    private function streamEnd(string $pdf, int $start, string $body): ?int
    {
        if (preg_match('/\/Length\s+(\d+)(?!\s+\d+\s+R)\b/', $body, $m)) {
            $end = $start + (int) $m[1];
            if ($end <= strlen($pdf) && preg_match('/\G\s*endstream/', $pdf, $ignored, 0, $end)) {
                return $end;
            }
        }
        $end = strpos($pdf, 'endstream', $start);

        return $end === false ? null : $end;
    }

    /** @return array<int, string> */
    private function unpackObjectStream(string $body, string $data): array
    {
        if (!preg_match('/\/First\s+(\d+)/', $body, $first)) {
            return [];
        }
        $first = (int) $first[1];
        $numbers = preg_split('/\s+/', trim(substr($data, 0, $first)));

        $entries = [];
        for ($i = 0; $i + 1 < count($numbers); $i += 2) {
            $entries[] = [(int) $numbers[$i], (int) $numbers[$i + 1]];
        }

        $objects = [];
        foreach ($entries as $i => [$number, $start]) {
            $length = isset($entries[$i + 1]) ? max(0, $entries[$i + 1][1] - $start) : null;
            $objects[$number] = substr($data, $first + $start, $length);
        }

        return $objects;
    }

    /** @param array<int, string> $objects */
    private function countLeaves(array $objects, int $root): ?int
    {
        $stack = [$root];
        $pages = 0;
        $visited = 0;

        while ($stack) {
            if (++$visited > self::MAX_TREE_NODES) {
                return null;
            }
            $body = $objects[array_pop($stack)] ?? null;
            if ($body === null) {
                return null;
            }

            if (preg_match('/\/Kids\s*\[([^\]]*)\]/', $body, $kids)) {
                $list = $kids[1];
            } elseif (preg_match('/\/Kids\s+(\d+)\s+\d+\s+R/', $body, $ref)) {
                $list = $objects[(int) $ref[1]] ?? null;
                if ($list === null) {
                    return null;
                }
            } else {
                $pages++;
                continue;
            }

            preg_match_all('/(\d+)\s+\d+\s+R/', $list, $refs);
            array_push($stack, ...array_map('intval', $refs[1]));
        }

        return $pages > 0 ? $pages : null;
    }
}
