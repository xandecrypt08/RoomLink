<?php

namespace App\Support\SubjectImport;

use GdImage;
use RuntimeException;

/**
 * Cleans a photo or scan of a subject table before OCR. Tesseract reads the
 * borders of a table as letters ("|", "f", "[") and garbles the text that
 * touches them, so the image is:
 *
 *  1. scaled so text is large enough to read (small screenshots are enlarged);
 *  2. turned black and white with an adaptive threshold: each pixel is compared
 *     with the average brightness around it, which copes with shadows and
 *     uneven light;
 *  3. stripped of long horizontal and vertical lines. Letters are short, table
 *     borders are long; a little tolerance keeps slightly tilted photos working.
 *
 * Pixels are kept in byte strings (one byte each) so a phone photo fits in memory.
 */
class OcrImage
{
    /** Width the image is scaled to before cleaning (pixels). */
    private const TARGET_WIDTH = 2400;

    /** Largest enlargement for small images. */
    private const MAX_UPSCALE = 2.5;

    /** A pixel is ink if darker than its surroundings by this fraction. */
    private const THRESHOLD = 0.15;

    /**
     * Clean the image at $path and save it as a PNG. Returns the new path.
     */
    public function clean(string $path): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($path));

        if (! $source instanceof GdImage) {
            throw new RuntimeException("This image couldn't be opened. Upload a JPG, PNG or WEBP photo.");
        }

        $image = $this->scaled($source);
        $width = imagesx($image);
        $height = imagesy($image);
        $ink = $this->withoutLines($this->blackAndWhite($image, $width, $height), $width, $height);

        // Measure the tilt on the text alone (table borders, page edges and a
        // dark desk would mislead it), then level the photo and clean it again.
        $angle = $this->tiltAngle($ink, $width, $height);

        if (abs($angle) >= 0.25) {
            $rotated = imagerotate($image, $angle, imagecolorallocate($image, 255, 255, 255));

            if ($rotated instanceof GdImage) {
                $image = $rotated;
                $width = imagesx($image);
                $height = imagesy($image);
                $ink = $this->withoutLines($this->blackAndWhite($image, $width, $height), $width, $height);
            }
        }

        // A plain greyscale bitmap (PGM), which Tesseract reads directly:
        // white paper, black ink, one byte a pixel.
        $cleaned = tempnam(sys_get_temp_dir(), 'ocr').'.pgm';
        file_put_contents($cleaned, "P5\n{$width} {$height}\n255\n".strtr($ink, ["\0" => "\xFF", "\1" => "\0"]));

        return $cleaned;
    }

    private function scaled(GdImage $source): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(self::MAX_UPSCALE, self::TARGET_WIDTH / $width);

        $image = imagecreatetruecolor((int) round($width * $scale), (int) round($height * $scale));
        imagecopyresampled($image, $source, 0, 0, 0, 0, imagesx($image), imagesy($image), $width, $height);
        imagefilter($image, IMG_FILTER_GRAYSCALE);

        // Light sharpening helps OCR tell thin letters apart in soft phone
        // photos (which are shrunk). Enlarged screenshots are already crisp,
        // and sharpening them adds artefacts.
        if ($scale < 1) {
            imageconvolution($image, [[0, -1, 0], [-1, 5, -1], [0, -1, 0]], 1, 0);
        }

        return $image;
    }

    /**
     * The tilt of the text lines in degrees, as GD's imagerotate() expects to
     * level them (Even 2 degrees moves the right end of a wide table by more
     * than a row, so OCR would pair titles with the wrong units.)
     *
     * Each candidate angle from -5 to 5 degrees is scored by how sharply the
     * ink piles up into rows when projected along it; level text gives tall,
     * narrow peaks (projection-profile method). Every third pixel is sampled.
     */
    private function tiltAngle(string $ink, int $width, int $height): float
    {
        $step = 3;
        $points = [];

        for ($y = 0; $y < $height; $y += $step) {
            $row = $y * $width;

            for ($x = 0; $x < $width; $x += $step) {
                if ($ink[$row + $x] === "\1") {
                    $points[] = [$x, $y];
                }
            }
        }

        $bestAngle = 0.0;
        $bestScore = -1;

        for ($angle = -5.0; $angle <= 5.0; $angle += 0.25) {
            $slope = tan(deg2rad($angle));
            $rows = [];

            foreach ($points as [$x, $y]) {
                // Bins as wide as the sampling step, so no angle is favoured
                // just because sampled rows land in every third bin.
                $row = (int) round(($y - $x * $slope) / $step);
                $rows[$row] = ($rows[$row] ?? 0) + 1;
            }

            $score = 0;

            foreach ($rows as $count) {
                $score += $count * $count;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestAngle = $angle;
            }
        }

        return $bestAngle;
    }

    /**
     * Each pixel against the local average brightness. The average comes from
     * shrinking the image to a coarse grid and enlarging it again, which GD
     * does quickly.
     *
     * @return string one byte per pixel, "\1" for ink
     */
    private function blackAndWhite(GdImage $image, int $width, int $height): string
    {
        $cell = max(16, intdiv($width, 40));
        $small = imagecreatetruecolor(max(1, intdiv($width, $cell)), max(1, intdiv($height, $cell)));
        imagecopyresampled($small, $image, 0, 0, 0, 0, imagesx($small), imagesy($small), $width, $height);

        $average = imagecreatetruecolor($width, $height);
        imagecopyresampled($average, $small, 0, 0, 0, 0, $width, $height, imagesx($small), imagesy($small));

        $ink = str_repeat("\0", $width * $height);
        $limit = 1 - self::THRESHOLD;

        for ($y = 0; $y < $height; $y++) {
            $row = $y * $width;

            for ($x = 0; $x < $width; $x++) {
                if ((imagecolorat($image, $x, $y) & 0xFF) < (imagecolorat($average, $x, $y) & 0xFF) * $limit) {
                    $ink[$row + $x] = "\1";
                }
            }
        }

        return $ink;
    }

    /**
     * Erase runs of ink much longer than a letter. Neighbouring rows (and
     * columns) are merged first, so a border tilted a degree or two still
     * forms one long run.
     *
     * The pixel work is done by PHP's string functions (bitwise OR to merge
     * rows, a regular expression to find long runs) rather than a loop over
     * every pixel, which took over ten seconds a page.
     */
    private function withoutLines(string $ink, int $width, int $height): string
    {
        // Horizontal borders, row by row.
        $erase = implode('', $this->longRuns(str_split($ink, $width), intdiv($width, 18)));

        // Vertical borders: the same on the image turned on its side. A short
        // screenshot of a few rows would otherwise count the strokes of tall
        // letters as lines, so the width sets a floor.
        $columns = $this->longRuns(str_split($this->transposed($ink, $width, $height), $height), max(intdiv($height, 30), intdiv($width, 25)));
        $erase |= $this->transposed(implode('', $columns), $height, $width);

        // Keep ink that isn't part of a line: ink AND NOT erase, byte by byte.
        return $ink & ($erase ^ str_repeat("\1", $width * $height));
    }

    /**
     * For each line of pixels, merged with the two on either side, a mask of
     * the runs of ink at least $minRun long.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function longRuns(array $lines, int $minRun): array
    {
        $spread = 2;
        $count = count($lines);
        $blank = str_repeat("\0", strlen($lines[0]));
        $masks = [];

        for ($i = 0; $i < $count; $i++) {
            $merged = $lines[$i];

            for ($d = 1; $d <= $spread; $d++) {
                if ($i - $d >= 0) {
                    $merged |= $lines[$i - $d];
                }

                if ($i + $d < $count) {
                    $merged |= $lines[$i + $d];
                }
            }

            $mask = $blank;

            if ($minRun > 0 && preg_match_all('/\x01{'.$minRun.',}/', $merged, $runs, PREG_OFFSET_CAPTURE)) {
                foreach ($runs[0] as [$run, $offset]) {
                    $mask = substr_replace($mask, str_repeat("\1", strlen($run)), $offset, strlen($run));
                }
            }

            $masks[] = $mask;
        }

        return $masks;
    }

    /**
     * The pixels turned on their side, so columns become rows. Only ink is
     * moved; most of a page is blank.
     */
    private function transposed(string $pixels, int $width, int $height): string
    {
        $out = str_repeat("\0", $width * $height);

        for ($offset = strpos($pixels, "\1"); $offset !== false; $offset = strpos($pixels, "\1", $offset + 1)) {
            $y = intdiv($offset, $width);
            $out[($offset - $y * $width) * $height + $y] = "\1";
        }

        return $out;
    }
}
