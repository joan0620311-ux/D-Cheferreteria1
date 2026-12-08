<?php
require_once __DIR__ . '/plantilla.php';
require_once __DIR__ . '/../conexion.php';

$mysqli->set_charset('utf8mb4');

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
    return 'RD$ ' . number_format((float)$valor, 2, '.', ',');
}

$fecha = trim($_GET['fecha'] ?? date('Y-m-d'));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
    $fecha = date('Y-m-d');
}

$sql = "
    SELECT
        v.id,
        v.fecha,
        COALESCE(c.nombre, 'Consumidor final') AS cliente,
        u.nombre AS vendedor,
        v.total,
        GROUP_CONCAT(
            CONCAT(
                p.nombre,
                IF(COALESCE(p.medida, '') = '', '', CONCAT(' ', p.medida)),
                ' x',
                vd.cantidad
            )
            ORDER BY p.nombre
            SEPARATOR ', '
        ) AS productos
    FROM ventas v
    LEFT JOIN clientes c ON c.id = v.cliente_id
    INNER JOIN usuarios u ON u.id = v.vendedor_id
    LEFT JOIN venta_detalles vd ON vd.venta_id = v.id
    LEFT JOIN productos p ON p.id = vd.producto_id
    WHERE DATE(v.fecha) = ?
    GROUP BY v.id, v.fecha, c.nombre, u.nombre, v.total
    ORDER BY v.fecha ASC, v.id ASC
";

$stmt = $mysqli->prepare($sql);

if (!$stmt) {
    die('No se pudo preparar el reporte PDF de ventas.');
}

$stmt->bind_param('s', $fecha);
$stmt->execute();
$resultado = $stmt->get_result();

$ventas = [];
$totalDia = 0;

while ($fila = $resultado->fetch_assoc()) {
    $ventas[] = $fila;
    $totalDia += (float)$fila['total'];
}

$stmt->close();
$mysqli->close();

$fechaBonita = date('d/m/Y', strtotime($fecha));

$pdf = new PDF();
$pdf->AliasNbPages();
$pdf->titulo = 'REPORTE DE VENTAS DEL DÍA';
$pdf->AddPage('L');

$pdf->SetTextColor(41, 41, 41);
$pdf->SetFont('Arial', '', 10);
$pdf->SetXY(10, 47);
$pdf->Cell(
    277,
    7,
    textoPDF(
        'Fecha: ' . $fechaBonita .
        '     |     Ventas: ' . count($ventas) .
        '     |     Total del día: ' . dineroPDF($totalDia)
    ),
    0,
    1,
    'L'
);

$anchos = [18, 24, 43, 36, 116, 40];

$encabezados = [
    'N.º VENTA',
    'HORA',
    'CLIENTE',
    'VENDEDOR',
    'PRODUCTOS',
    'TOTAL'
];

$pdf->SetFillColor(18, 59, 154);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetDrawColor(210, 10, 18);
$pdf->SetFont('Arial', 'B', 8);

foreach ($encabezados as $i => $encabezado) {
    $pdf->Cell(
        $anchos[$i],
        8,
        textoPDF($encabezado),
        1,
        0,
        'C',
        true
    );
}
$pdf->Ln();

$pdf->SetTextColor(41, 41, 41);
$pdf->SetFont('Arial', '', 8);

if (!$ventas) {
    $pdf->Cell(
        array_sum($anchos),
        10,
        textoPDF('No hay ventas registradas para esta fecha.'),
        1,
        1,
        'C'
    );
} else {
    foreach ($ventas as $i => $venta) {
        $datos = [
            '#' . (string)$venta['id'],
            date('h:i A', strtotime($venta['fecha'])),
            (string)$venta['cliente'],
            (string)$venta['vendedor'],
            (string)($venta['productos'] ?? 'Sin detalle de productos'),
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

    $pdf->SetFont('Arial', 'B', 9);
    $pdf->SetFillColor(255, 246, 213);
    $pdf->SetTextColor(18, 59, 154);
    $pdf->Cell(
        array_sum(array_slice($anchos, 0, 5)),
        9,
        textoPDF('TOTAL DEL DÍA'),
        1,
        0,
        'R',
        true
    );
    $pdf->Cell(
        $anchos[5],
        9,
        textoPDF(dineroPDF($totalDia)),
        1,
        1,
        'C',
        true
    );
}

$nombreArchivo = 'Reporte_Ventas_' . $fecha . '_DChe.pdf';
$pdf->Output('I', $nombreArchivo);
?>