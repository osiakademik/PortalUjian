<?php

namespace App\Services;

class GraphGeneratorService
{
    /**
     * Generate a Physics velocity-time graph PNG:
     * (0, 0) -> (4, 20) -> (8, 20). Area under curve = 40 + 80 = 120 m.
     */
    public function generateVelocityTimeGraph(): string
    {
        $w = 720;
        $h = 420;
        $img = imagecreatetruecolor($w, $h);
        imageantialias($img, true);

        $white = imagecolorallocate($img, 255, 255, 255);
        $surface = imagecolorallocate($img, 244, 247, 251);
        $grid = imagecolorallocate($img, 219, 229, 242);
        $navy = imagecolorallocate($img, 4, 30, 78);
        $blue = imagecolorallocate($img, 0, 119, 230);
        $cyan = imagecolorallocate($img, 0, 149, 246);
        $shade = imagecolorallocatealpha($img, 0, 119, 230, 102);
        $slate = imagecolorallocate($img, 71, 85, 105);

        imagefill($img, 0, 0, $white);
        imagefilledrectangle($img, 10, 10, $w - 11, $h - 11, $surface);
        imagerectangle($img, 10, 10, $w - 11, $h - 11, $grid);

        $left = 95;
        $right = 665;
        $top = 68;
        $bottom = 352;
        $plotW = $right - $left;
        $plotH = $bottom - $top;

        $tx = fn (float $t): int => (int) round($left + ($t / 8.0) * $plotW);
        $vy = fn (float $v): int => (int) round($bottom - ($v / 25.0) * $plotH);

        // Title
        imagestring($img, 5, 225, 24, 'Grafik Kecepatan terhadap Waktu v(t)', $navy);

        // Gridlines
        for ($t = 0; $t <= 8; $t += 1) {
            $x = $tx($t);
            imageline($img, $x, $top, $x, $bottom, $grid);
            imagestring($img, 3, $x - 4, $bottom + 10, (string) $t, $slate);
        }
        for ($v = 0; $v <= 25; $v += 5) {
            $y = $vy($v);
            imageline($img, $left, $y, $right, $y, $grid);
            $label = str_pad((string) $v, 2, ' ', STR_PAD_LEFT);
            imagestring($img, 3, $left - 32, $y - 7, $label, $slate);
        }

        // Shaded area under curve
        $poly = [
            $tx(0), $vy(0),
            $tx(4), $vy(20),
            $tx(8), $vy(20),
            $tx(8), $vy(0),
        ];
        imagefilledpolygon($img, $poly, $shade);

        // Dashed guides
        $dashed = [$cyan, $cyan, $cyan, $cyan, IMG_COLOR_TRANSPARENT, IMG_COLOR_TRANSPARENT, IMG_COLOR_TRANSPARENT];
        imagesetstyle($img, $dashed);
        imageline($img, $tx(4), $vy(20), $tx(4), $vy(0), IMG_COLOR_STYLED);
        imageline($img, $tx(4), $vy(20), $tx(0), $vy(20), IMG_COLOR_STYLED);
        imageline($img, $tx(8), $vy(20), $tx(8), $vy(0), IMG_COLOR_STYLED);

        // Axes
        imagesetthickness($img, 2);
        imageline($img, $left, $bottom, $right + 12, $bottom, $navy);
        imageline($img, $left, $bottom, $left, $top - 12, $navy);

        // Arrow heads
        imagefilledpolygon($img, [$right + 16, $bottom, $right + 6, $bottom - 5, $right + 6, $bottom + 5], $navy);
        imagefilledpolygon($img, [$left, $top - 16, $left - 5, $top - 6, $left + 5, $top - 6], $navy);

        // Plot line
        imagesetthickness($img, 4);
        imageline($img, $tx(0), $vy(0), $tx(4), $vy(20), $blue);
        imageline($img, $tx(4), $vy(20), $tx(8), $vy(20), $blue);
        imagesetthickness($img, 1);

        // Key points
        foreach ([[0, 0], [4, 20], [8, 20]] as [$t, $v]) {
            imagefilledellipse($img, $tx($t), $vy($v), 12, 12, $navy);
            imagefilledellipse($img, $tx($t), $vy($v), 6, 6, $white);
        }

        // Labels
        imagestring($img, 4, $tx(4) - 24, $vy(20) - 24, '(4, 20)', $navy);
        imagestring($img, 4, $tx(8) - 52, $vy(20) - 24, '(8, 20)', $navy);
        imagestring($img, 4, $right - 45, $bottom + 32, 't (detik)', $navy);
        imagestring($img, 4, 24, $top - 22, 'v (m/s)', $navy);

        return $this->toPng($img);
    }

    /**
     * Generate a series-parallel DC circuit diagram PNG:
     * R1 = 6 Ohm || R2 = 6 Ohm, in series with R3 = 3 Ohm, V = 12 Volt.
     * Req = 3 + 3 = 6 Ohm, I = 12 / 6 = 2 A.
     */
    public function generateCircuitDiagram(): string
    {
        $w = 720;
        $h = 380;
        $img = imagecreatetruecolor($w, $h);
        imageantialias($img, true);

        $white = imagecolorallocate($img, 255, 255, 255);
        $surface = imagecolorallocate($img, 244, 247, 251);
        $border = imagecolorallocate($img, 219, 229, 242);
        $navy = imagecolorallocate($img, 4, 30, 78);
        $blue = imagecolorallocate($img, 0, 119, 230);
        $rose = imagecolorallocate($img, 225, 29, 72);

        imagefill($img, 0, 0, $white);
        imagefilledrectangle($img, 10, 10, $w - 11, $h - 11, $surface);
        imagerectangle($img, 10, 10, $w - 11, $h - 11, $border);

        imagestring($img, 5, 195, 24, 'Rangkaian Listrik Seri - Paralel', $navy);

        imagesetthickness($img, 3);

        // Outer loop wires
        imageline($img, 110, 115, 110, 305, $navy); // Left wire (with battery)
        imageline($img, 110, 305, 610, 305, $navy); // Bottom return wire
        imageline($img, 610, 115, 610, 305, $navy); // Right wire
        imageline($img, 110, 115, 185, 115, $navy); // To parallel split
        imageline($img, 395, 115, 455, 115, $navy); // Parallel join to R3
        imageline($img, 565, 115, 610, 115, $navy); // R3 to right wire

        // Parallel branches
        imageline($img, 185, 80, 185, 155, $navy);
        imageline($img, 395, 80, 395, 155, $navy);
        imageline($img, 185, 80, 235, 80, $navy);
        imageline($img, 345, 80, 395, 80, $navy);
        imageline($img, 185, 155, 235, 155, $navy);
        imageline($img, 345, 155, 395, 155, $navy);

        // Resistors (clean box style IEC)
        $drawResistor = function (int $x1, int $y, int $x2, string $label) use ($img, $white, $blue, $navy): void {
            imagefilledrectangle($img, $x1, $y - 16, $x2, $y + 16, $white);
            imagerectangle($img, $x1, $y - 16, $x2, $y + 16, $blue);
            imagestring($img, 4, $x1 + 14, $y - 8, $label, $navy);
        };

        $drawResistor(235, 80, 345, 'R1 = 6 Ohm');
        $drawResistor(235, 155, 345, 'R2 = 6 Ohm');
        $drawResistor(455, 115, 565, 'R3 = 3 Ohm');

        // Battery symbol on bottom wire
        imagefilledrectangle($img, 325, 278, 375, 332, $surface);
        imageline($img, 110, 305, 336, 305, $navy);
        imageline($img, 364, 305, 610, 305, $navy);
        imagesetthickness($img, 5);
        imageline($img, 336, 282, 336, 328, $navy); // Positive (long)
        imageline($img, 364, 293, 364, 317, $navy); // Negative (short)
        imagesetthickness($img, 1);

        imagestring($img, 5, 316, 282, '+', $rose);
        imagestring($img, 5, 372, 282, '-', $navy);
        imagestring($img, 5, 315, 334, 'V = 12 V', $navy);

        // Junction dots
        foreach ([[185, 115], [395, 115]] as [$jx, $jy]) {
            imagefilledellipse($img, $jx, $jy, 10, 10, $navy);
        }

        // Current arrow I
        imagefilledpolygon($img, [160, 115, 146, 108, 146, 122], $rose);
        imagestring($img, 5, 138, 86, 'I = ?', $rose);

        return $this->toPng($img);
    }

    /**
     * Generate a Math parabola graph PNG: y = x^2 - 4x + 3.
     * Roots: (1, 0) and (3, 0); Vertex: (2, -1); y-intercept: (0, 3).
     */
    public function generateParabolaGraph(): string
    {
        $w = 720;
        $h = 440;
        $img = imagecreatetruecolor($w, $h);
        imageantialias($img, true);

        $white = imagecolorallocate($img, 255, 255, 255);
        $surface = imagecolorallocate($img, 244, 247, 251);
        $grid = imagecolorallocate($img, 219, 229, 242);
        $navy = imagecolorallocate($img, 4, 30, 78);
        $blue = imagecolorallocate($img, 0, 119, 230);
        $slate = imagecolorallocate($img, 71, 85, 105);
        $amber = imagecolorallocate($img, 217, 119, 6);

        imagefill($img, 0, 0, $white);
        imagefilledrectangle($img, 10, 10, $w - 11, $h - 11, $surface);
        imagerectangle($img, 10, 10, $w - 11, $h - 11, $grid);

        imagestring($img, 5, 248, 24, 'Grafik Fungsi Kuadrat f(x)', $navy);

        $left = 90;
        $right = 650;
        $top = 66;
        $bottom = 390;

        $xMin = -1.0;
        $xMax = 5.0;
        $yMin = -2.0;
        $yMax = 5.0;

        $px = fn (float $x): int => (int) round($left + (($x - $xMin) / ($xMax - $xMin)) * ($right - $left));
        $py = fn (float $y): int => (int) round($bottom - (($y - $yMin) / ($yMax - $yMin)) * ($bottom - $top));

        // Grid
        for ($x = -1; $x <= 5; $x++) {
            imageline($img, $px($x), $top, $px($x), $bottom, $grid);
            if ($x !== 0) {
                imagestring($img, 3, $px($x) - 4, $py(0) + 8, (string) $x, $slate);
            }
        }
        for ($y = -2; $y <= 5; $y++) {
            imageline($img, $left, $py($y), $right, $py($y), $grid);
            if ($y !== 0) {
                $label = str_pad((string) $y, 2, ' ', STR_PAD_LEFT);
                imagestring($img, 3, $px(0) - 24, $py($y) - 7, $label, $slate);
            }
        }

        // Axes
        imagesetthickness($img, 2);
        imageline($img, $left, $py(0), $right + 10, $py(0), $navy);
        imageline($img, $px(0), $bottom, $px(0), $top - 10, $navy);
        imagefilledpolygon($img, [$right + 14, $py(0), $right + 4, $py(0) - 5, $right + 4, $py(0) + 5], $navy);
        imagefilledpolygon($img, [$px(0), $top - 14, $px(0) - 5, $top - 4, $px(0) + 5, $top - 4], $navy);
        imagestring($img, 4, $right + 16, $py(0) - 8, 'x', $navy);
        imagestring($img, 4, $px(0) + 10, $top - 14, 'y', $navy);

        // Plot parabola y = x^2 - 4x + 3
        imagesetthickness($img, 4);
        $prevX = null;
        $prevY = null;
        for ($x = -0.35; $x <= 4.35; $x += 0.05) {
            $y = ($x * $x) - (4 * $x) + 3;
            if ($y >= -2.1 && $y <= 5.0) {
                $cx = $px($x);
                $cy = $py($y);
                if ($prevX !== null && $prevY !== null) {
                    imageline($img, $prevX, $prevY, $cx, $cy, $blue);
                }
                $prevX = $cx;
                $prevY = $cy;
            }
        }
        imagesetthickness($img, 1);

        // Important points
        $points = [
            [0, 3, '(0, 3)', 12, -8, $navy],
            [1, 0, '(1, 0)', -44, -22, $navy],
            [3, 0, '(3, 0)', 8, -22, $navy],
            [2, -1, 'Puncak (2, -1)', -44, 14, $amber],
        ];
        foreach ($points as [$x, $y, $label, $dx, $dy, $color]) {
            imagefilledellipse($img, $px($x), $py($y), 12, 12, $color);
            imagefilledellipse($img, $px($x), $py($y), 6, 6, $white);
            imagestring($img, 4, $px($x) + $dx, $py($y) + $dy, $label, $color);
        }

        return $this->toPng($img);
    }

    private function toPng(\GdImage $img): string
    {
        ob_start();
        imagepng($img);
        $binary = (string) ob_get_clean();
        imagedestroy($img);

        return $binary;
    }
}
