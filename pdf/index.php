<?php
require_once __DIR__ . '/plantilla.php';
require_once __DIR__ . '/../conexion.php';

function textoPDF($valor)
{
    return iconv(
        'UTF-8',
        'ISO-8859-1//TRANSLIT',
        (string)($valor ?? '')
    );
}

function dineroPDF($valor)
{
    return 'RD$ ' . number_format((float)$valor, 0, '.', ',');
}

$rutaImagen = __DIR__ . '/imagen/anuncio-ferreteria.png';

if (!is_file($rutaImagen)) {
    die('No se encontró la imagen en pdf/imagen/anuncio-ferreteria.png');
}

$query = "
    SELECT
        v.id,
        v.fecha,
        COALESCE(c.nombre, 'Consumidor final') AS cliente,
        GROUP_CONCAT(
            CONCAT(
                p.nombre,
                IF(COALESCE(p.medida, '') = '', '', CONCAT(' ', p.medida)),
                ' (x',
                vd.cantidad,
                ')'
            )
            ORDER BY p.nombre
            SEPARATOR ', '
        ) AS productos,
        v.total
    FROM ventas v
    LEFT JOIN clientes c ON c.id = v.cliente_id
    INNER JOIN venta_detalles vd ON vd.venta_id = v.id
    INNER JOIN productos p ON p.id = vd.producto_id
    GROUP BY v.id, v.fecha, c.nombre, v.total
    ORDER BY v.fecha DESC, v.id DESC
";

$resultado = $mysqli->query($query);

if (!$resultado) {
    die(
        'Error al consultar el reporte de ventas: ' .
        htmlspecialchars($mysqli->error, ENT_QUOTES, 'UTF-8')
    );
}

$ventas = [];
$totalVentas = 0;

while ($fila = $resultado->fetch_assoc()) {
    $ventas[] = $fila;
    $totalVentas += (float)$fila['total'];
}

$resultado->free();
$mysqli->close();

$pdf = new PDF();
$pdf->AliasNbPages();
$pdf->titulo = 'REPORTE DE VENTAS';
$pdf->AddPage('L');

$pdf->SetTextColor(41, 41, 41);
$pdf->SetFont('Arial', '', 10);
$pdf->SetXY(10, 48);
$pdf->Cell(
    277,
    7,
    textoPDF(
        'Fecha de generación: ' . date('d/m/Y') .
        '     |     Ventas: ' . count($ventas) .
        '     |     Total vendido: ' . dineroPDF($totalVentas)
    ),
    0,
    1,
    'L'
);

$anchos = [38, 58, 145, 36];

$encabezados = [
    'FECHA',
    'CLIENTE',
    'PRODUCTOS',
    'TOTAL'
];

$pdf->SetFillColor(18, 59, 154);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetDrawColor(210, 10, 18);
$pdf->SetFont('Arial', 'B', 9);

foreach ($encabezados as $i => $encabezado) {
    $pdf->Cell($anchos[$i], 8, textoPDF($encabezado), 1, 0, 'C', true);
}
$pdf->Ln();

$pdf->SetTextColor(41, 41, 41);
$pdf->SetFont('Arial', '', 8);

if (!$ventas) {
    $pdf->Cell(
        array_sum($anchos),
        10,
        textoPDF('No hay ventas registradas.'),
        1,
        1,
        'C'
    );
} else {
    foreach ($ventas as $i => $venta) {
        $datos = [
            (string)$venta['fecha'],
            (string)$venta['cliente'],
            (string)$venta['productos'],
            dineroPDF($venta['total'])
        ];

        $datos = array_map('textoPDF', $datos);

        $pdf->TableRow(
            $datos,
            $anchos,
            $i % 2 === 0,
            $encabezados
        );
    }
}

$pdf->Output('I', 'Reporte_de_ventas_DChe_Ferreteria.pdf');
?>