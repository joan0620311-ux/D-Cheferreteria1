<?php
require_once __DIR__ . '/fpdf/fpdf.php';

class PDF extends FPDF
{
    public $titulo = '';

    public function Header()
    {
        $anchoPagina = $this->GetPageWidth();
        $anchoContenido = $anchoPagina - 20;

        /* Encabezado rojo de la ferretería */
        $this->SetFillColor(210, 10, 18);
        $this->Rect(10, 10, $anchoContenido, 30, 'F');

        /* Imagen pequeña en la esquina izquierda */
        $rutaImagen = __DIR__ . '/imagen/anuncio-ferreteria.png';

        if (is_file($rutaImagen)) {
            $this->SetFillColor(255, 255, 255);
            $this->Rect(11.5, 11.5, 20, 27, 'F');
            $this->Image($rutaImagen, 12, 12, 19, 25.3);
        }

        /* Título a la derecha de la imagen */
        $this->SetXY(35, 14);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Arial', 'B', 15);
        $this->Cell(
            $anchoContenido - 30,
            8,
            iconv('UTF-8', 'ISO-8859-1//TRANSLIT', 'D’Ché Ferretería'),
            0,
            1,
            'C'
        );

        $this->SetX(35);
        $this->SetTextColor(255, 213, 26);
        $this->SetFont('Arial', 'B', 11);
        $this->Cell(
            $anchoContenido - 30,
            7,
            iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $this->titulo),
            0,
            1,
            'C'
        );

        $this->SetY(45);
    }

    public function Footer()
    {
        $anchoPagina = $this->GetPageWidth();
        $anchoContenido = $anchoPagina - 20;

        $this->SetY(-15);
        $this->SetDrawColor(210, 10, 18);
        $this->Line(10, $this->GetY(), $anchoPagina - 10, $this->GetY());

        $this->SetY(-12);
        $this->SetTextColor(90, 80, 70);
        $this->SetFont('Arial', 'I', 8);
        $this->Cell(
            $anchoContenido / 2,
            7,
            'D\'Che Ferreteria',
            0,
            0,
            'L'
        );
        $this->Cell(
            $anchoContenido / 2,
            7,
            'Pagina ' . $this->PageNo() . '/{nb}',
            0,
            0,
            'R'
        );
    }

    public function TableRow($datos, $anchos, $fondoAzulClaro, $encabezados)
    {
        $altoLinea = 5;
        $cantidadLineas = 1;

        foreach ($datos as $i => $texto) {
            $cantidadLineas = max(
                $cantidadLineas,
                $this->NbLines($anchos[$i], $texto)
            );
        }

        $alto = $altoLinea * $cantidadLineas;

        if ($this->GetY() + $alto > $this->PageBreakTrigger) {
            $this->AddPage('L');

            $this->SetFillColor(18, 59, 154);
            $this->SetTextColor(255, 255, 255);
            $this->SetFont('Arial', 'B', 8);

            foreach ($encabezados as $i => $encabezado) {
                $textoEncabezado = iconv(
                    'UTF-8',
                    'ISO-8859-1//TRANSLIT',
                    $encabezado
                );

                $this->Cell(
                    $anchos[$i],
                    8,
                    $textoEncabezado,
                    1,
                    0,
                    'C',
                    true
                );
            }

            $this->Ln();
            $this->SetTextColor(41, 41, 41);
            $this->SetFont('Arial', '', 8);
        }

        $x = $this->GetX();
        $y = $this->GetY();

        foreach ($datos as $i => $texto) {
            $ancho = $anchos[$i];

            if ($fondoAzulClaro) {
                $this->SetFillColor(255, 249, 235);
                $this->Rect($x, $y, $ancho, $alto, 'F');
            }

            $this->SetDrawColor(230, 205, 190);
            $this->Rect($x, $y, $ancho, $alto);
            $this->SetXY($x + 1, $y + 0.5);
            $this->MultiCell($ancho - 2, $altoLinea, $texto, 0, 'L');

            $x += $ancho;
            $this->SetXY($x, $y);
        }

        $this->SetY($y + $alto);
        $this->SetX(10);
    }

    private function NbLines($ancho, $texto)
    {
        $cw = &$this->CurrentFont['cw'];

        if ($ancho == 0) {
            $ancho = $this->w - $this->rMargin - $this->x;
        }

        $anchoMaximo = ($ancho - 2 * $this->cMargin) * 1000 / $this->FontSize;
        $texto = str_replace("\r", '', $texto);
        $longitud = strlen($texto);

        if ($longitud > 0 && $texto[$longitud - 1] === "\n") {
            $longitud--;
        }

        $separador = -1;
        $i = 0;
        $j = 0;
        $anchoActual = 0;
        $lineas = 1;

        while ($i < $longitud) {
            $caracter = $texto[$i];

            if ($caracter === "\n") {
                $i++;
                $separador = -1;
                $j = $i;
                $anchoActual = 0;
                $lineas++;
                continue;
            }

            if ($caracter === ' ') {
                $separador = $i;
            }

            $anchoActual += $cw[$caracter] ?? 0;

            if ($anchoActual > $anchoMaximo) {
                if ($separador === -1) {
                    if ($i === $j) {
                        $i++;
                    }
                } else {
                    $i = $separador + 1;
                }

                $separador = -1;
                $j = $i;
                $anchoActual = 0;
                $lineas++;
            } else {
                $i++;
            }
        }

        return $lineas;
    }
}
?>