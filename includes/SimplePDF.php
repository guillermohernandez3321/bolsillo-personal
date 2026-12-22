<?php
declare(strict_types=1);

/**
 * Generador de PDF mínimo (sin dependencias) para reportes tabulares.
 * Usa las fuentes estándar Helvetica / Helvetica-Bold con codificación WinAnsi (soporta acentos y ñ).
 */
final class SimplePDF
{
    private const W = 595.28;  // A4 en puntos
    private const H = 841.89;
    public float $margen = 40;
    private array $paginas = [];
    private string $actual = '';
    public float $y = 0;
    private int $numPag = 0;
    private string $pie = '';

    private const ANCHOS = [
        32=>278,33=>278,34=>355,35=>556,36=>556,37=>889,38=>667,39=>191,40=>333,41=>333,42=>389,43=>584,44=>278,45=>333,46=>278,47=>278,
        48=>556,49=>556,50=>556,51=>556,52=>556,53=>556,54=>556,55=>556,56=>556,57=>556,58=>278,59=>278,60=>584,61=>584,62=>584,63=>556,
        64=>1015,65=>667,66=>667,67=>722,68=>722,69=>667,70=>611,71=>778,72=>722,73=>278,74=>500,75=>667,76=>556,77=>833,78=>722,79=>778,
        80=>667,81=>778,82=>722,83=>667,84=>611,85=>722,86=>667,87=>944,88=>667,89=>667,90=>611,91=>278,92=>278,93=>278,94=>469,95=>556,
        96=>333,97=>556,98=>556,99=>500,100=>556,101=>556,102=>278,103=>556,104=>556,105=>222,106=>222,107=>500,108=>222,109=>833,110=>556,
        111=>556,112=>556,113=>556,114=>333,115=>500,116=>278,117=>556,118=>500,119=>722,120=>500,121=>500,122=>500,123=>334,124=>260,125=>334,126=>584,
    ];

    public function __construct(string $pie = '')
    {
        $this->pie = $pie;
        $this->nuevaPagina();
    }

    public function anchoUtil(): float
    {
        return self::W - 2 * $this->margen;
    }

    public function nuevaPagina(): void
    {
        if ($this->numPag > 0) {
            $this->cerrarPagina();
        }
        $this->numPag++;
        $this->actual = '';
        $this->y = $this->margen;
    }

    private function cerrarPagina(): void
    {
        if ($this->pie !== '') {
            $this->texto($this->margen, self::H - 22, $this->pie, 8, false, [120, 120, 120]);
            $txt = 'Página ' . $this->numPag;
            $this->texto(self::W - $this->margen - $this->ancho($txt, 8), self::H - 22, $txt, 8, false, [120, 120, 120]);
        }
        $this->paginas[] = $this->actual;
    }

    /** Asegura espacio vertical; si no lo hay, salta de página. */
    public function espacio(float $alto): bool
    {
        if ($this->y + $alto > self::H - $this->margen - 10) {
            $this->nuevaPagina();
            return true;
        }
        return false;
    }

    private static function win(string $s): string
    {
        $c = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        if ($c === false) {
            $c = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        }
        return $c;
    }

    public function ancho(string $s, float $size, bool $bold = false): float
    {
        $w = 0;
        foreach (str_split(self::win($s)) as $ch) {
            $w += self::ANCHOS[ord($ch)] ?? 556;
        }
        return $w * $size / 1000 * ($bold ? 1.06 : 1);
    }

    /** Recorta un texto para que quepa en un ancho dado. */
    public function ajustar(string $s, float $max, float $size, bool $bold = false): string
    {
        if ($this->ancho($s, $size, $bold) <= $max) {
            return $s;
        }
        while ($s !== '' && $this->ancho($s . '…', $size, $bold) > $max) {
            $s = mb_substr($s, 0, -1);
        }
        return $s . '…';
    }

    private static function color(array $rgb): string
    {
        return sprintf('%.3F %.3F %.3F', $rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255);
    }

    /** Texto con (x, y) desde la esquina superior izquierda; y = línea base. */
    public function texto(float $x, float $y, string $s, float $size = 10, bool $bold = false, array $rgb = [30, 30, 30]): void
    {
        $t = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], self::win($s));
        $this->actual .= sprintf("BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n",
            self::color($rgb), $bold ? 'F2' : 'F1', $size, $x, self::H - $y, $t);
    }

    public function rect(float $x, float $y, float $w, float $h, array $rgb): void
    {
        $this->actual .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", self::color($rgb), $x, self::H - $y - $h, $w, $h);
    }

    public function linea(float $x1, float $y1, float $x2, float $y2, array $rgb = [210, 210, 210], float $grosor = 0.6): void
    {
        $this->actual .= sprintf("%s RG %.2F w %.2F %.2F m %.2F %.2F l S\n", self::color($rgb), $grosor, $x1, self::H - $y1, $x2, self::H - $y2);
    }

    public function titulo(string $s, float $size = 13, array $rgb = [49, 46, 129]): void
    {
        $this->espacio($size + 30);
        $this->y += $size + 6;
        $this->texto($this->margen, $this->y, $s, $size, true, $rgb);
        $this->y += 8;
    }

    /**
     * Dibuja una tabla. $cols = [['titulo', anchoRelativo, 'L'|'R'], ...]; $filas = arrays de strings.
     * $resaltar: callback(fila, índice) => [r,g,b]|null para colorear el texto de una fila.
     */
    public function tabla(array $cols, array $filas, ?array $total = null, ?callable $resaltar = null): void
    {
        $size = 8.5;
        $alto = 16;
        $suma = array_sum(array_column($cols, 1));
        $anchos = array_map(fn($c) => $c[1] / $suma * $this->anchoUtil(), $cols);
        $cabecera = function () use ($cols, $anchos, $size, $alto): void {
            $this->rect($this->margen, $this->y, $this->anchoUtil(), $alto, [79, 70, 229]);
            $x = $this->margen;
            foreach ($cols as $i => $c) {
                $t = $this->ajustar($c[0], $anchos[$i] - 8, $size, true);
                $tx = ($c[2] ?? 'L') === 'R' ? $x + $anchos[$i] - 4 - $this->ancho($t, $size, true) : $x + 4;
                $this->texto($tx, $this->y + 11, $t, $size, true, [255, 255, 255]);
                $x += $anchos[$i];
            }
            $this->y += $alto;
        };
        $this->espacio($alto * 2);
        $cabecera();
        if (!$filas) {
            $this->texto($this->margen + 4, $this->y + 12, 'Sin registros.', $size, false, [120, 120, 120]);
            $this->y += $alto;
        }
        $dibujarFila = function (array $fila, bool $bold, ?array $rgb, ?array $fondo) use ($cols, $anchos, $size, $alto): void {
            if ($fondo) {
                $this->rect($this->margen, $this->y, $this->anchoUtil(), $alto, $fondo);
            }
            $x = $this->margen;
            foreach ($cols as $i => $c) {
                $t = $this->ajustar((string)($fila[$i] ?? ''), $anchos[$i] - 8, $size, $bold);
                $tx = ($c[2] ?? 'L') === 'R' ? $x + $anchos[$i] - 4 - $this->ancho($t, $size, $bold) : $x + 4;
                $this->texto($tx, $this->y + 11, $t, $size, $bold, $rgb ?? [30, 30, 30]);
                $x += $anchos[$i];
            }
            $this->y += $alto;
            $this->linea($this->margen, $this->y, $this->margen + $this->anchoUtil(), $this->y);
        };
        foreach ($filas as $k => $fila) {
            if ($this->espacio($alto)) {
                $cabecera();
            }
            $dibujarFila($fila, false, $resaltar ? $resaltar($fila, $k) : null, $k % 2 ? [246, 246, 250] : null);
        }
        if ($total) {
            if ($this->espacio($alto)) {
                $cabecera();
            }
            $dibujarFila($total, true, null, [232, 232, 245]);
        }
        $this->y += 6;
    }

    public function salida(): string
    {
        $this->cerrarPagina();
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $kids = [];
        $n = 5;
        foreach ($this->paginas as $contenido) {
            $pid = $n++;
            $cid = $n++;
            $kids[] = "$pid 0 R";
            $objs[$pid] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::W, self::H, $cid);
            $objs[$cid] = '<< /Length ' . strlen($contenido) . " >>\nstream\n" . $contenido . "\nendstream";
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objs);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $id => $o) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$o\nendobj\n";
        }
        $xref = strlen($pdf);
        $total = max(array_keys($objs)) + 1;
        $pdf .= "xref\n0 $total\n0000000000 65535 f \n";
        for ($i = 1; $i < $total; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size $total /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
        return $pdf;
    }
}
