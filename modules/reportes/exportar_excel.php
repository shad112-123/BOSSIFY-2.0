<?php
/**
 * CA05 / RF05: exporta el seguimiento a .xlsx (PhpSpreadsheet).
 * Usa los MISMOS filtros y la MISMA consulta que el listado de requerimientos (RNF03):
 * lo que se ve en pantalla es lo que sale en la hoja "Seguimiento".
 * Hojas: Seguimiento · Avances · Evidencias · Riesgos (vínculo requerimiento → avance → evidencias).
 */
require __DIR__ . '/../../core/bootstrap.php';
require ROOT_PATH . '/modules/requerimientos/RequerimientoRepo.php';
require __DIR__ . '/ReporteRepo.php';
require_permiso('reporte.exportar');

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

if (!class_exists(Spreadsheet::class)) {
    http_response_code(500);
    exit('Falta PhpSpreadsheet. Ejecuta "composer install" en la carpeta del proyecto.');
}

$pid          = proyecto_id();
$reqRepo      = new RequerimientoRepo($pid);
$repRepo      = new ReporteRepo($pid);
$responsables = $reqRepo->responsables();
$f            = RequerimientoRepo::filtrosDesdeRequest($responsables);
$reqs         = $reqRepo->listar($f);                       // misma consulta que la pantalla
$ids          = array_map('intval', array_column($reqs, 'id'));
$resumen      = $repRepo->resumenPorRequerimiento($ids);
$proy         = proyecto_actual();
$filtrosTxt   = ReporteRepo::describirFiltros($f, $responsables);
$ahora        = new DateTime();

// ----------------------------------------------------------------- estilos
$BRAND = '6446F0';
$colorEstado = ['pendiente' => 'E2E8F0', 'en_progreso' => 'DBEAFE', 'en_revision' => 'FEF3C7', 'bloqueado' => 'FEE2E2', 'completado' => 'DCFCE7', 'cerrado' => 'EDE9FE'];
$colorPrio   = ['baja' => 'E2E8F0', 'media' => 'E0F2FE', 'alta' => 'FFEDD5', 'critica' => 'FEE2E2'];

/** Escribe título, subtítulo, encabezados y filas; devuelve la fila del encabezado. */
$tabla = function (Worksheet $ws, string $titulo, array $encabezados, array $filas, array $anchos) use ($BRAND, $proy, $filtrosTxt, $ahora): int {
    $ultima = chr(ord('A') + count($encabezados) - 1);
    $ws->setCellValue('A1', $titulo);
    $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB($BRAND);
    $ws->setCellValue('A2', 'Proyecto ' . ($proy['codigo'] ?? '') . ' · ' . ($proy['cliente'] ?? '') . ' · Generado el ' . $ahora->format('d/m/Y H:i') . ' por ' . (user()['nombre'] ?? ''));
    $ws->setCellValue('A3', 'Filtros: ' . $filtrosTxt);
    $ws->getStyle('A2:A3')->getFont()->setSize(9)->getColor()->setRGB('5A5E75');

    $h = 5;
    $ws->fromArray($encabezados, null, "A$h");
    $ws->getStyle("A$h:$ultima$h")->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $BRAND]],
        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
    ]);
    $ws->getRowDimension($h)->setRowHeight(22);
    if ($filas) {
        $ws->fromArray($filas, null, 'A' . ($h + 1), true);
        $fin = $h + count($filas);
        $ws->getStyle("A$h:$ultima$fin")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('E5E7EB');
        $ws->getStyle('A' . ($h + 1) . ":$ultima$fin")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
        $ws->setAutoFilter("A$h:$ultima$fin");
    } else {
        $ws->setCellValue('A' . ($h + 1), 'Sin registros con estos filtros.');
        $ws->getStyle('A' . ($h + 1))->getFont()->setItalic(true)->getColor()->setRGB('8A8EA6');
    }
    foreach ($anchos as $i => $w) {
        $ws->getColumnDimension(chr(ord('A') + $i))->setWidth($w);
    }
    $ws->freezePane('A' . ($h + 1));
    return $h;
};
$fecha = fn(?string $s) => $s ? XlDate::PHPToExcel(new DateTime($s)) : null;

$book = new Spreadsheet();
$book->getProperties()->setCreator('BOSSIFY')->setTitle('Seguimiento ' . ($proy['codigo'] ?? ''))->setCompany('Waytech Perú');

// ----------------------------------------------------------------- 1. Seguimiento (lo mismo que la pantalla)
$ws = $book->getActiveSheet()->setTitle('Seguimiento');
$filas = [];
foreach ($reqs as $r) {
    $x = $resumen[(int)$r['id']] ?? [];
    $filas[] = [
        $r['codigo'], $r['titulo'], label(PRIORIDADES, $r['prioridad']), label(ESTADOS_REQ, $r['estado']),
        (float)$r['porcentaje_avance'] / 100, $r['responsable'] ?: 'Sin asignar', $fecha($r['fecha_objetivo']),
        $r['vencido'] ? 'Sí' : 'No', (int)($x['avances'] ?? 0), $fecha($x['ultimo_avance'] ?? null),
        (int)($x['evidencias'] ?? 0), (int)($x['riesgos_abiertos'] ?? 0),
    ];
}
$h = $tabla($ws, 'Seguimiento de requerimientos', ['Código', 'Título', 'Prioridad', 'Estado', '% Avance', 'Responsable', 'Fecha objetivo', 'Vencido', 'Avances', 'Último avance', 'Evidencias', 'Riesgos abiertos'], $filas, [11, 48, 11, 13, 10, 20, 14, 9, 9, 16, 11, 14]);
foreach ($reqs as $i => $r) {
    $row = $h + 1 + $i;
    $ws->getStyle("E$row")->getNumberFormat()->setFormatCode(fmod((float)$r['porcentaje_avance'], 1.0) == 0.0 ? '0%' : '0.00%');
    $ws->getStyle("G$row")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
    $ws->getStyle("J$row")->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm');
    $ws->getStyle("C$row")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($colorPrio[$r['prioridad']] ?? 'FFFFFF');
    $ws->getStyle("D$row")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($colorEstado[$r['estado']] ?? 'FFFFFF');
    if ($r['vencido']) $ws->getStyle("H$row")->getFont()->setBold(true)->getColor()->setRGB('DC2626');
    $ws->getStyle("B$row")->getAlignment()->setWrapText(true);
}
if ($reqs) {
    $t = $h + count($reqs) + 2;
    $ws->setCellValue("A$t", 'Total: ' . count($reqs) . ' requerimiento(s) · Avance promedio');
    $ws->setCellValue("E$t", '=AVERAGE(E' . ($h + 1) . ':E' . ($h + count($reqs)) . ')');
    $ws->getStyle("E$t")->getNumberFormat()->setFormatCode('0.0%');
    $ws->getStyle("A$t:E$t")->getFont()->setBold(true);
}

// ----------------------------------------------------------------- 2. Avances
$ws2 = $book->createSheet()->setTitle('Avances');
$av = $repRepo->avances($ids);
$h2 = $tabla($ws2, 'Avances de los requerimientos exportados', ['Requerimiento', 'Fecha', 'Registrado por', '% anterior', '% nuevo', 'Descripción', 'Evidencias'],
    array_map(fn($a) => [$a['codigo'], $fecha($a['fecha_registro']), $a['usuario'], (float)$a['porcentaje_anterior'] / 100, (float)$a['porcentaje_nuevo'] / 100, $a['descripcion'], (int)$a['evidencias']], $av),
    [14, 17, 20, 11, 10, 70, 11]);
if ($av) {
    $fin = $h2 + count($av);
    $ws2->getStyle('B' . ($h2 + 1) . ":B$fin")->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm');
    $ws2->getStyle('D' . ($h2 + 1) . ":E$fin")->getNumberFormat()->setFormatCode('0%');
    $ws2->getStyle('F' . ($h2 + 1) . ":F$fin")->getAlignment()->setWrapText(true);
}

// ----------------------------------------------------------------- 3. Evidencias
$ws3 = $book->createSheet()->setTitle('Evidencias');
$ev = $repRepo->evidencias($ids);
$h3 = $tabla($ws3, 'Evidencias (imágenes, videos y documentos)', ['Requerimiento', 'Avance del', 'Archivo', 'Tipo', 'Tamaño', 'Validación', 'Subida', 'Subida por'],
    array_map(fn($e) => [$e['codigo'], $e['fecha_avance'] ? $fecha($e['fecha_avance']) : 'Del requerimiento', $e['nombre_archivo'], ucfirst($e['tipo_archivo']), fmt_bytes((int)$e['tamano_bytes']), label(ESTADOS_EVIDENCIA, $e['estado_validacion']), $fecha($e['creado_en']), $e['usuario']], $ev),
    [14, 17, 40, 11, 11, 13, 17, 20]);
if ($ev) {
    $fin = $h3 + count($ev);
    $ws3->getStyle('B' . ($h3 + 1) . ":B$fin")->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm');
    $ws3->getStyle('G' . ($h3 + 1) . ":G$fin")->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm');
}

// ----------------------------------------------------------------- 4. Riesgos
$ws4 = $book->createSheet()->setTitle('Riesgos');
$ri = $repRepo->riesgos($ids);
$h4 = $tabla($ws4, 'Riesgos (manuales y automáticos, también los cerrados)', ['Requerimiento', 'Riesgo', 'Nivel', 'Probabilidad', 'Origen', 'Regla detectada', 'Estado', 'Identificado', 'Cierre', 'Mitigación'],
    array_map(fn($x) => [$x['codigo'], $x['titulo'], label(NIVELES_RIESGO, $x['nivel']), ucfirst($x['probabilidad']), $x['origen'] === 'automatico' ? 'Automático' : 'Manual', $x['regla_detectada'] ?? '', label(ESTADOS_RIESGO, $x['estado']), $fecha($x['fecha_identificacion']), $fecha($x['fecha_cierre']), $x['medida_mitigacion'] ?? ''], $ri),
    [14, 42, 10, 12, 12, 18, 15, 16, 16, 50]);
if ($ri) {
    $fin = $h4 + count($ri);
    $ws4->getStyle('H' . ($h4 + 1) . ":I$fin")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
    $ws4->getStyle('B' . ($h4 + 1) . ":B$fin")->getAlignment()->setWrapText(true);
    $ws4->getStyle('J' . ($h4 + 1) . ":J$fin")->getAlignment()->setWrapText(true);
}

$book->setActiveSheetIndex(0);

// ----------------------------------------------------------------- registro y descarga
$archivo = 'BOSSIFY_seguimiento_' . ($proy['codigo'] ?? 'proyecto') . '_' . $ahora->format('Ymd_His') . '.xlsx';
$repRepo->registrar('Seguimiento de requerimientos (' . count($reqs) . ')', array_filter($f, fn($v) => $v !== '' && $v !== null && $v !== false), $archivo, (int)user_id());
historial('exportar_excel', null, null, null, $archivo, 'Exportó ' . count($reqs) . ' requerimiento(s) a Excel. ' . $filtrosTxt);

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $archivo . '"');
header('Cache-Control: max-age=0');
header('X-Content-Type-Options: nosniff');
(new Xlsx($book))->save('php://output');
exit;
