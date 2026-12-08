<?php
require_once __DIR__ . '/../seguridad.php';
require_once __DIR__ . '/../conexion.php';

/*
 * En tu proyecto PHPExcel está dentro de:
 * Excel/Classes/PHPExcel/
 */
$rutaClases = __DIR__ . '/Classes/';

if (!defined('PHPEXCEL_ROOT')) {
    define('PHPEXCEL_ROOT', $rutaClases);
}

/*
 * Carga automática de las clases de PHPExcel.
 */
spl_autoload_register(function ($nombreClase) {
    if (strpos($nombreClase, 'PHPExcel') !== 0) {
        return;
    }

    $archivoClase = PHPEXCEL_ROOT
        . str_replace('_', DIRECTORY_SEPARATOR, $nombreClase)
        . '.php';

    if (is_file($archivoClase)) {
        require_once $archivoClase;
    }
});

$rutaPHPExcel = $rutaClases . 'PHPExcel/PHPExcel.php';

if (!is_file($rutaPHPExcel)) {
    die('No se encontró PHPExcel en Excel/Classes/PHPExcel/.');
}

require_once $rutaPHPExcel;

$mysqli->set_charset('utf8mb4');

$fecha = trim((string)($_GET['fecha'] ?? date('Y-m-d')));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
    $fecha = date('Y-m-d');
}

$partesFecha = explode('-', $fecha);

if (!checkdate((int)$partesFecha[1], (int)$partesFecha[2], (int)$partesFecha[0])) {
    $fecha = date('Y-m-d');
}

/* Consultar las ventas completadas del día y agruparlas por hora. */
$sql = "
    SELECT
        HOUR(fecha) AS hora,
        COUNT(*) AS facturas,
        SUM(total) AS total
    FROM ventas
    WHERE DATE(fecha) = ?
      AND LOWER(estado) = 'completada'
    GROUP BY HOUR(fecha)
";

$stmt = $mysqli->prepare($sql);

if (!$stmt) {
    die('No se pudo preparar la consulta de ventas.');
}

$stmt->bind_param('s', $fecha);

if (!$stmt->execute()) {
    die('No se pudieron consultar las ventas del día.');
}

$resultado = $stmt->get_result();
$ventasPorHora = [];

while ($fila = $resultado->fetch_assoc()) {
    $hora = (int)$fila['hora'];

    $ventasPorHora[$hora] = [
        'facturas' => (int)$fila['facturas'],
        'total' => (float)$fila['total']
    ];
}

$stmt->close();
$mysqli->close();

/* Crear el libro y la hoja. */
$libro = new PHPExcel();
$hoja = $libro->getActiveSheet();
$nombreHoja = 'Ventas';
$hoja->setTitle($nombreHoja);

$nombreFecha = date('d/m/Y', strtotime($fecha));

$totalDia = 0;
$totalFacturas = 0;
$montoMayor = 0;
$horaMayor = 'Sin ventas';

$hoja->mergeCells('A1:N1');
$hoja->setCellValue('A1', 'D’CHÉ FERRETERÍA');

$hoja->mergeCells('A2:N2');
$hoja->setCellValue(
    'A2',
    'REPORTE GRÁFICO DE VENTAS DEL DÍA · ' . $nombreFecha
);

$hoja->setCellValue('A4', 'Total vendido');
$hoja->setCellValue('B4', 0);
$hoja->setCellValue('D4', 'Facturas completadas');
$hoja->setCellValue('E4', 0);
$hoja->setCellValue('G4', 'Promedio por hora');
$hoja->setCellValue('H4', 0);
$hoja->setCellValue('J4', 'Hora con mayor venta');
$hoja->setCellValue('K4', 'Sin ventas');

$hoja->mergeCells('A6:N6');
$hoja->setCellValue(
    'A6',
    'Las barras muestran las ventas por hora. Compáralas con el promedio para identificar las horas de mayor y menor venta.'
);

$hoja->setCellValue('A8', 'Hora');
$hoja->setCellValue('B8', 'Ventas RD$');
$hoja->setCellValue('C8', 'Facturas');
$hoja->setCellValue('D8', 'Promedio por hora RD$');

/* Agregar las 24 horas del día, incluyendo horas sin ventas. */
$filaExcel = 9;

for ($hora = 0; $hora < 24; $hora++) {
    $horaTexto = sprintf('%02d:00', $hora);
    $totalHora = $ventasPorHora[$hora]['total'] ?? 0;
    $facturasHora = $ventasPorHora[$hora]['facturas'] ?? 0;

    $totalDia += $totalHora;
    $totalFacturas += $facturasHora;

    if ($totalHora > $montoMayor) {
        $montoMayor = $totalHora;
        $horaMayor = $horaTexto;
    }

    $hoja->setCellValue('A' . $filaExcel, $horaTexto);
    $hoja->setCellValue('B' . $filaExcel, $totalHora);
    $hoja->setCellValue('C' . $filaExcel, $facturasHora);

    $filaExcel++;
}

$promedioPorHora = $totalDia / 24;

for ($filaPromedio = 9; $filaPromedio <= 32; $filaPromedio++) {
    $hoja->setCellValue('D' . $filaPromedio, $promedioPorHora);
}

$hoja->setCellValue('B4', $totalDia);
$hoja->setCellValue('E4', $totalFacturas);
$hoja->setCellValue('H4', $promedioPorHora);
$hoja->setCellValue('K4', $horaMayor);

/* Colores de la ferretería. */
$hoja->getStyle('A1:N1')->applyFromArray([
    'font' => [
        'bold' => true,
        'size' => 20,
        'color' => ['rgb' => 'FFFFFF']
    ],
    'fill' => [
        'type' => PHPExcel_Style_Fill::FILL_SOLID,
        'startcolor' => ['rgb' => 'B90E19']
    ],
    'alignment' => [
        'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER,
        'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER
    ]
]);

$hoja->getStyle('A2:N2')->applyFromArray([
    'font' => [
        'bold' => true,
        'size' => 13,
        'color' => ['rgb' => 'FFD329']
    ],
    'fill' => [
        'type' => PHPExcel_Style_Fill::FILL_SOLID,
        'startcolor' => ['rgb' => '182334']
    ],
    'alignment' => [
        'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER
    ]
]);

$hoja->getStyle('A4:K4')->applyFromArray([
    'font' => [
        'bold' => true,
        'color' => ['rgb' => 'FFFFFF']
    ],
    'fill' => [
        'type' => PHPExcel_Style_Fill::FILL_SOLID,
        'startcolor' => ['rgb' => '244C9A']
    ]
]);

$hoja->getStyle('A8:D8')->applyFromArray([
    'font' => [
        'bold' => true,
        'color' => ['rgb' => 'FFFFFF']
    ],
    'fill' => [
        'type' => PHPExcel_Style_Fill::FILL_SOLID,
        'startcolor' => ['rgb' => 'B90E19']
    ],
    'alignment' => [
        'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER
    ]
]);

$hoja->getStyle('A8:D32')->applyFromArray([
    'borders' => [
        'allborders' => [
            'style' => PHPExcel_Style_Border::BORDER_THIN,
            'color' => ['rgb' => 'D5DCE5']
        ]
    ]
]);

$hoja->getStyle('B4')->getNumberFormat()
    ->setFormatCode('"RD$" #,##0.00');

$hoja->getStyle('H4')->getNumberFormat()
    ->setFormatCode('"RD$" #,##0.00');

$hoja->getStyle('B9:B32')->getNumberFormat()
    ->setFormatCode('"RD$" #,##0.00');

$hoja->getStyle('D9:D32')->getNumberFormat()
    ->setFormatCode('"RD$" #,##0.00');

$hoja->getStyle('A6:N6')->getAlignment()->setWrapText(true);

$hoja->getRowDimension(1)->setRowHeight(32);
$hoja->getRowDimension(2)->setRowHeight(25);
$hoja->getRowDimension(6)->setRowHeight(32);

foreach (['A', 'B', 'C', 'D', 'E', 'G', 'H', 'J', 'K'] as $columna) {
    $hoja->getColumnDimension($columna)->setAutoSize(true);
}

$hoja->freezePane('A9');
$hoja->setAutoFilter('A8:D32');

/* Datos que usará el gráfico. */
$etiquetas = [
    new PHPExcel_Chart_DataSeriesValues(
        'String',
        "'" . $nombreHoja . "'!\$B\$8",
        null,
        1
    ),
    new PHPExcel_Chart_DataSeriesValues(
        'String',
        "'" . $nombreHoja . "'!\$D\$8",
        null,
        1
    )
];

$categorias = [
    new PHPExcel_Chart_DataSeriesValues(
        'String',
        "'" . $nombreHoja . "'!\$A\$9:\$A\$32",
        null,
        24
    )
];

$valores = [
    new PHPExcel_Chart_DataSeriesValues(
        'Number',
        "'" . $nombreHoja . "'!\$B\$9:\$B\$32",
        null,
        24
    ),
    new PHPExcel_Chart_DataSeriesValues(
        'Number',
        "'" . $nombreHoja . "'!\$D\$9:\$D\$32",
        null,
        24
    )
];

$serie = new PHPExcel_Chart_DataSeries(
    PHPExcel_Chart_DataSeries::TYPE_BARCHART,
    PHPExcel_Chart_DataSeries::GROUPING_CLUSTERED,
    [0, 1],
    $etiquetas,
    $categorias,
    $valores
);

$serie->setPlotDirection(PHPExcel_Chart_DataSeries::DIRECTION_COL);

$areaGrafico = new PHPExcel_Chart_PlotArea(null, [$serie]);

$leyenda = new PHPExcel_Chart_Legend(
    PHPExcel_Chart_Legend::POSITION_BOTTOM,
    null,
    false
);

$grafico = new PHPExcel_Chart(
    'grafico_ventas_dia',
    new PHPExcel_Chart_Title('Ventas por hora'),
    $leyenda,
    $areaGrafico,
    true,
    0,
    new PHPExcel_Chart_Title('Hora del día'),
    new PHPExcel_Chart_Title('Monto en RD$')
);

$grafico->setTopLeftPosition('F8');
$grafico->setBottomRightPosition('N25');
$hoja->addChart($grafico);

/* Descargar el Excel con el gráfico incluido. */
$nombreArchivo = 'Reporte_ventas_' . $fecha . '.xlsx';

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
header('Cache-Control: max-age=0');

/*
 * Se crea el escritor directamente y se activa la inclusión de gráficos.
 */
$escritor = new PHPExcel_Writer_Excel2007($libro);
$escritor->setIncludeCharts(true);
$escritor->save('php://output');
exit;