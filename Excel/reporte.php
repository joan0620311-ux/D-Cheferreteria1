<?php
require_once __DIR__ . '/../seguridad.php';
require_once __DIR__ . '/../conexion.php';

$rutaPHPExcel = __DIR__ . '/Classes/PHPExcel/PHPExcel.php';
$rutaIOFactory = __DIR__ . '/Classes/PHPExcel/IOFactory.php';
$rutaImagen = __DIR__ . '/../pdf/imagen/anuncio-ferreteria.png';

if (!is_file($rutaPHPExcel) || !is_file($rutaIOFactory)) {
    die('No se encontró PHPExcel dentro de Excel/Classes/PHPExcel/.');
}

if (!is_file($rutaImagen)) {
    die('No se encontró la imagen en pdf/imagen/anuncio-ferreteria.png.');
}

require_once $rutaPHPExcel;
require_once $rutaIOFactory;

function textoExcel($valor)
{
    return (string)($valor ?? '');
}

function agregarLogo($hoja, $rutaImagen)
{
    $logo = new PHPExcel_Worksheet_Drawing();
    $logo->setName('D’Ché Ferretería');
    $logo->setDescription('Imagen de D’Ché Ferretería');
    $logo->setPath($rutaImagen);
    $logo->setHeight(95);
    $logo->setCoordinates('A1');
    $logo->setWorksheet($hoja);
}

function aplicarEncabezado($hoja, $titulo)
{
    $hoja->mergeCells('A1:D1');
    $hoja->mergeCells('B2:D2');
    $hoja->setCellValue('B2', 'D’CHÉ FERRETERÍA');
    $hoja->mergeCells('B3:D3');
    $hoja->setCellValue('B3', $titulo);
    $hoja->mergeCells('B4:D4');
    $hoja->setCellValue('B4', 'Reporte de nóminas');

    $hoja->getStyle('B2:D2')->applyFromArray([
        'font' => [
            'bold' => true,
            'size' => 20,
            'color' => ['rgb' => 'FFFFFF']
        ],
        'fill' => [
            'type' => PHPExcel_Style_Fill::FILL_SOLID,
            'color' => ['rgb' => 'D20A12']
        ],
        'alignment' => [
            'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER,
            'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER
        ]
    ]);

    $hoja->getStyle('B3:D3')->applyFromArray([
        'font' => [
            'bold' => true,
            'size' => 15,
            'color' => ['rgb' => 'FFD51A']
        ],
        'fill' => [
            'type' => PHPExcel_Style_Fill::FILL_SOLID,
            'color' => ['rgb' => '123B9A']
        ],
        'alignment' => [
            'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER,
            'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER
        ]
    ]);

    $hoja->getStyle('B4:D4')->applyFromArray([
        'font' => [
            'italic' => true,
            'size' => 11,
            'color' => ['rgb' => 'FFFFFF']
        ],
        'fill' => [
            'type' => PHPExcel_Style_Fill::FILL_SOLID,
            'color' => ['rgb' => '123B9A']
        ],
        'alignment' => [
            'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER
        ]
    ]);

    $hoja->getRowDimension(1)->setRowHeight(24);
    $hoja->getRowDimension(2)->setRowHeight(30);
    $hoja->getRowDimension(3)->setRowHeight(25);
    $hoja->getRowDimension(4)->setRowHeight(22);
    $hoja->getColumnDimension('A')->setWidth(28);
    $hoja->getColumnDimension('B')->setWidth(20);
    $hoja->getColumnDimension('C')->setWidth(20);
    $hoja->getColumnDimension('D')->setWidth(24);
}

function aplicarTabla($hoja, $filaEncabezado, $filaFinal)
{
    $hoja->getStyle("A{$filaEncabezado}:D{$filaEncabezado}")
        ->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF']
            ],
            'fill' => [
                'type' => PHPExcel_Style_Fill::FILL_SOLID,
                'color' => ['rgb' => '123B9A']
            ],
            'alignment' => [
                'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER,
                'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER
            ],
            'borders' => [
                'allborders' => [
                    'style' => PHPExcel_Style_Border::BORDER_THIN,
                    'color' => ['rgb' => 'D20A12']
                ]
            ]
        ]);

    if ($filaFinal >= $filaEncabezado + 1) {
        $hoja->getStyle('A' . ($filaEncabezado + 1) . ":D{$filaFinal}")
            ->applyFromArray([
                'borders' => [
                    'allborders' => [
                        'style' => PHPExcel_Style_Border::BORDER_THIN,
                        'color' => ['rgb' => 'EAD9CE']
                    ]
                ],
                'alignment' => [
                    'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER
                ]
            ]);

        for ($fila = $filaEncabezado + 1; $fila <= $filaFinal; $fila++) {
            if (($fila - $filaEncabezado) % 2 === 0) {
                $hoja->getStyle("A{$fila}:D{$fila}")
                    ->getFill()
                    ->setFillType(PHPExcel_Style_Fill::FILL_SOLID);
                $hoja->getStyle("A{$fila}:D{$fila}")
                    ->getFill()
                    ->getStartColor()
                    ->setRGB('FFF9EB');
            }
        }
    }

    $hoja->getStyle('B' . ($filaEncabezado + 1) . ":B{$filaFinal}")
        ->getNumberFormat()
        ->setFormatCode('"RD$" #,##0.00');

    $hoja->getStyle('C' . ($filaEncabezado + 1) . ":C{$filaFinal}")
        ->getNumberFormat()
        ->setFormatCode('dd/mm/yyyy');

    $hoja->setAutoFilter("A{$filaEncabezado}:D{$filaFinal}");
    $hoja->freezePane('A' . ($filaEncabezado + 1));
}

$query = "
    SELECT
        n.id,
        n.periodo,
        n.fecha_pago,
        e.nombre AS empleado,
        n.total
    FROM nomina n
    INNER JOIN empleados e ON e.id = n.empleado_id
    ORDER BY n.periodo DESC, n.fecha_pago DESC, e.nombre ASC, n.id DESC
";

$resultado = $mysqli->query($query);

if (!$resultado) {
    die(
        'Error al consultar las nóminas: ' .
        htmlspecialchars($mysqli->error, ENT_QUOTES, 'UTF-8')
    );
}

$nominasPorMes = [];

while ($fila = $resultado->fetch_assoc()) {
    $periodo = textoExcel($fila['periodo']);

    if (!isset($nominasPorMes[$periodo])) {
        $nominasPorMes[$periodo] = [];
    }

    $nominasPorMes[$periodo][] = $fila;
}

$resultado->free();
$mysqli->close();

$libro = new PHPExcel();
$libro->getProperties()
    ->setCreator('D’Ché Ferretería')
    ->setTitle('Nóminas de D’Ché Ferretería')
    ->setSubject('Reporte mensual de nóminas')
    ->setDescription('Nóminas registradas por empleado, monto y fecha.');

$hojaResumen = $libro->setActiveSheetIndex(0);
$hojaResumen->setTitle('Resumen');
aplicarEncabezado($hojaResumen, 'RESUMEN MENSUAL');
agregarLogo($hojaResumen, $rutaImagen);

$hojaResumen->setCellValue('A6', 'MES');
$hojaResumen->setCellValue('B6', 'CANTIDAD DE NÓMINAS');
$hojaResumen->setCellValue('C6', 'TOTAL PAGADO');
$hojaResumen->mergeCells('C6:D6');

$filaResumen = 7;
$totalGeneral = 0;

if (!$nominasPorMes) {
    $hojaResumen->mergeCells('A7:D7');
    $hojaResumen->setCellValue('A7', 'Todavía no hay nóminas registradas.');
    $filaResumen = 7;
} else {
    foreach ($nominasPorMes as $periodo => $nominas) {
        $totalMes = 0;

        foreach ($nominas as $nomina) {
            $totalMes += (float)$nomina['total'];
        }

        $totalGeneral += $totalMes;

        $hojaResumen->setCellValueExplicit(
            'A' . $filaResumen,
            $periodo,
            PHPExcel_Cell_DataType::TYPE_STRING
        );
        $hojaResumen->setCellValue('B' . $filaResumen, count($nominas));
        $hojaResumen->setCellValue('C' . $filaResumen, $totalMes);
        $hojaResumen->mergeCells('C' . $filaResumen . ':D' . $filaResumen);
        $filaResumen++;
    }

    $hojaResumen->setCellValue('A' . $filaResumen, 'TOTAL GENERAL');
    $hojaResumen->setCellValue('B' . $filaResumen, '');
    $hojaResumen->setCellValue('C' . $filaResumen, $totalGeneral);
    $hojaResumen->mergeCells('C' . $filaResumen . ':D' . $filaResumen);

    $hojaResumen->getStyle("A{$filaResumen}:D{$filaResumen}")
        ->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF']
            ],
            'fill' => [
                'type' => PHPExcel_Style_Fill::FILL_SOLID,
                'color' => ['rgb' => 'D20A12']
            ]
        ]);
}

aplicarTabla($hojaResumen, 6, max(6, $filaResumen));
$hojaResumen->getStyle('C7:C' . max(7, $filaResumen))
    ->getNumberFormat()
    ->setFormatCode('"RD$" #,##0.00');

foreach ($nominasPorMes as $periodo => $nominas) {
    $hoja = $libro->createSheet();
    $hoja->setTitle(substr($periodo, 0, 31));
    aplicarEncabezado($hoja, 'NÓMINAS · ' . $periodo);
    agregarLogo($hoja, $rutaImagen);

    $hoja->setCellValue('A6', 'EMPLEADO');
    $hoja->setCellValue('B6', 'MONTO PAGADO');
    $hoja->setCellValue('C6', 'FECHA DE PAGO');
    $hoja->setCellValue('D6', 'PERÍODO');

    $fila = 7;
    $totalMes = 0;

    foreach ($nominas as $nomina) {
        $fecha = new DateTime($nomina['fecha_pago']);

        $hoja->setCellValueExplicit(
            'A' . $fila,
            textoExcel($nomina['empleado']),
            PHPExcel_Cell_DataType::TYPE_STRING
        );
        $hoja->setCellValue('B' . $fila, (float)$nomina['total']);
        $hoja->setCellValue('C' . $fila, PHPExcel_Shared_Date::PHPToExcel($fecha));
        $hoja->setCellValueExplicit(
            'D' . $fila,
            textoExcel($nomina['periodo']),
            PHPExcel_Cell_DataType::TYPE_STRING
        );

        $totalMes += (float)$nomina['total'];
        $fila++;
    }

    $hoja->setCellValue('A' . $fila, 'TOTAL PAGADO EN EL MES');
    $hoja->setCellValue('B' . $fila, $totalMes);
    $hoja->getStyle("A{$fila}:B{$fila}")
        ->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF']
            ],
            'fill' => [
                'type' => PHPExcel_Style_Fill::FILL_SOLID,
                'color' => ['rgb' => 'D20A12']
            ]
        ]);

    aplicarTabla($hoja, 6, $fila - 1);
    $hoja->getStyle('B' . $fila)
        ->getNumberFormat()
        ->setFormatCode('"RD$" #,##0.00');
    $hoja->getStyle('C7:C' . max(7, $fila - 1))
        ->getNumberFormat()
        ->setFormatCode('dd/mm/yyyy');

    $hoja->getPageSetup()->setOrientation(
        PHPExcel_Worksheet_PageSetup::ORIENTATION_LANDSCAPE
    );
    $hoja->getPageSetup()->setFitToWidth(1);
    $hoja->getPageSetup()->setFitToHeight(0);
}

$hojaResumen->getPageSetup()->setOrientation(
    PHPExcel_Worksheet_PageSetup::ORIENTATION_LANDSCAPE
);
$hojaResumen->getPageSetup()->setFitToWidth(1);
$hojaResumen->getPageSetup()->setFitToHeight(0);

$libro->setActiveSheetIndex(0);

$nombreArchivo = 'Nominas_DChe_' . date('Y-m-d') . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
header('Cache-Control: max-age=0');

$escritor = PHPExcel_IOFactory::createWriter($libro, 'Excel2007');
$escritor->save('php://output');
exit;
?>