<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/auth.php';
checkAdmin();
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/cierre_2026.php';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
function c26h($v): string { return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function c26m($v): string { return '$'.number_format((int)$v,0,',','.'); }
function c26url(array $p): string { return c26h('?'.http_build_query(['anio'=>2026]+$p)); }
$anio = filter_var($_GET['anio'] ?? 2026, FILTER_VALIDATE_INT);
if ($anio === false || $anio < 2025 || $anio > 2100) { http_response_code(400); exit('Año inválido.'); }
if ($anio !== 2026) {
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Liquidación anual</title><body><h1>Liquidación anual '.c26h($anio).'</h1><p>Este período todavía no tiene parámetros ni beneficiarios certificados. No se calcularán importes utilizando datos de otro año.</p><a href="cierre_2026.php?anio=2026">Volver a 2026</a> | <a href="liquidaciones.php">Volver al módulo</a></body></html>';
    exit;
}
try {
    $todas = cierre2026Consultar($pdo);
    $modo = $_GET['modo'] ?? 'lista';
    $grupo = $_GET['grupo'] ?? 'todos';
    if (!in_array($modo,['lista','pdf','excel'],true) || !in_array($grupo,['todos','alex','dora','otros'],true)) { throw new DomainException('Filtro inválido.'); }
    $id = isset($_GET['id']) ? filter_var($_GET['id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) : null;
    if ($id === false) { throw new DomainException('ID inválido.'); }
    $filas = array_values(array_filter($todas,static fn($f)=>($grupo==='todos'||$grupo===$f['grupo'])&&($id===null||$id===(int)$f['id_socio'])));
    if (!$filas) { throw new DomainException('Sin beneficiarios.'); }
    $logo = null;
    if ($modo==='pdf') {
        try { $archivo = $pdo->query('SELECT logo_archivo FROM configuracion_general WHERE id_config=1')->fetchColumn(); } catch (Throwable $e) { $archivo = null; error_log('Cierre 2026 logo: '.$e->getMessage()); }
        if ($archivo) {
            $ruta = __DIR__.'/assets/logo/'.basename((string)$archivo);
            if (is_readable($ruta) && is_file($ruta)) {
                $mime = function_exists('mime_content_type') ? mime_content_type($ruta) : false;
                if (in_array($mime,['image/png','image/jpeg','image/gif'],true)) { $logo='data:'.$mime.';base64,'.base64_encode(file_get_contents($ruta)); }
            }
        }
    }
    if ($modo==='excel') {
        require_once __DIR__.'/../vendor/autoload.php';
        $libro = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Liquidación 2026');
        $hoja->fromArray(['ID','Socio','Grupo','Ahorro','Ganancia bruta','Administración','Ganancia neta','Compensación','Total a recibir','Estado'],null,'A1');
        $n=2;
        foreach ($filas as $f) {
            $hoja->setCellValue('A'.$n,(int)$f['id_socio']);
            $hoja->setCellValueExplicit('B'.$n,$f['nombre_completo'],\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $hoja->fromArray([$f['grupo'],$f['ahorro'],390000,40000,350000,$f['compensacion'],$f['total'],'No verificado'],null,'C'.$n);
            $n++;
        }
        $hoja->setCellValue('B'.$n,'TOTAL');
        foreach (range('D','I') as $col) { $hoja->setCellValue($col.$n,'=SUM('.$col.'2:'.$col.($n-1).')'); }
        $hoja->getStyle('A1:J1')->getFont()->setBold(true);
        $hoja->getStyle('A'.$n.':J'.$n)->getFont()->setBold(true);
        $hoja->getStyle('D2:I'.$n)->getNumberFormat()->setFormatCode('"$"#,##0');
        $hoja->freezePane('D2');
        foreach(range('A','J') as $col) { $hoja->getColumnDimension($col)->setAutoSize(true); }
        $tmp=tmpfile();
        if (!$tmp) { throw new RuntimeException('Archivo temporal no disponible.'); }
        try {
            $path=stream_get_meta_data($tmp)['uri'];
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($libro))->save($path);
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="liquidacion_2026.xlsx"');
            readfile($path);
        } finally { fclose($tmp); }
        exit;
    }
    if ($modo==='pdf') {
        ob_start();
        ?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><style>
        @page { size: letter; margin: 2cm; }
        body { background: #fff; color: #333; font-family: DejaVu Sans, Arial, sans-serif; font-size: 12px; }
        .header { background: #1a237e; color: #fff; padding: 16px; border-radius: 8px; margin-bottom: 18px; }
        .brand { display: table; width: 100%; }
        .brand-left, .brand-right { display: table-cell; vertical-align: middle; }
        .brand-left { width: 95px; }
        .logo { width: 76px; height: 76px; object-fit: contain; background: #fff; border-radius: 6px; padding: 6px; }
        .logo-fallback { width: 88px; height: 64px; background: #3949ab; border: 2px solid #fff; border-radius: 6px; text-align: center; padding-top: 22px; font-weight: bold; }
        h1 { margin: 0 0 5px; font-size: 24px; }
        h2 { color: #1a237e; font-size: 15px; border-bottom: 2px solid #1a237e; padding-bottom: 5px; margin: 18px 0 8px; }
        .meta { color: #e8eaf6; line-height: 1.7; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        th, td { border: 1px solid #ddd; padding: 7px; }
        th { background: #eef1fb; color: #1a237e; text-align: left; }
        .label { font-weight: bold; color: #444; width: 42%; }
        .text-end { text-align: right; }
        .destacado { background: #f5f7ff; font-weight: bold; }
        .positivo { color: #2e7d32; font-weight: bold; }
        .negativo { color: #c62828; font-weight: bold; }
        .footer { margin-top: 24px; color: #555; font-size: 11px; }
        .firma { margin-top: 40px; width: 250px; border-top: 1px solid #333; text-align: center; padding-top: 6px; }
        .muted { color: #666; }
    </style>
<style>.boleta{page-break-after:always}.boleta:last-child{page-break-after:auto}.print-tools{padding:12px;background:#eef1fb;margin-bottom:16px}@media print{.print-tools{display:none}}</style></head><body><div class="print-tools"><button onclick="window.print()">Imprimir / guardar como PDF</button></div>
<?php foreach($filas as $f): ?>
<section class="boleta">
<div class="header"><div class="brand"><div class="brand-left">
<?php if($logo): ?><img class="logo" src="<?=c26h($logo)?>" alt="Logo"><?php else: ?><div class="logo-fallback">Creciendo<br>Juntos</div><?php endif; ?>
</div><div class="brand-right"><h1>Creciendo Juntos</h1><div style="font-size:18px;font-weight:bold">Liquidación anual 2026</div><div class="meta">Diciembre 2025 – noviembre 2026<br>Preliquidación informativa — no acredita pago</div></div></div></div>
<h2>Sección 1 — Datos del socio</h2><table>
<tr><td class="label">Nombre completo</td><td><?=c26h($f['nombre_completo'])?></td></tr>
<tr><td class="label">ID socio</td><td><?=(int)$f['id_socio']?></td></tr>
<tr><td class="label">Estado de pago</td><td>No verificado</td></tr>
</table>
<h2>Sección 2 — Resumen financiero</h2><table>
<tr><td class="label">Ahorro acumulado</td><td class="text-end positivo"><?=c26m($f['ahorro'])?></td></tr>
<tr><td class="label">Ganancia bruta 2026</td><td class="text-end positivo"><?=c26m(390000)?></td></tr>
<tr><td class="label">Cuota de administración</td><td class="text-end negativo">-<?=c26m(40000)?></td></tr>
<tr class="destacado"><td class="label">Ganancia neta</td><td class="text-end positivo"><?=c26m(350000)?></td></tr>
<?php if($f['compensacion']): ?><tr><td class="label">Préstamo previamente compensado</td><td class="text-end negativo">-<?=c26m($f['compensacion'])?></td></tr><?php endif; ?>
<tr class="destacado"><td class="label">Total a recibir</td><td class="text-end positivo"><?=c26m($f['total'])?></td></tr>
</table><div class="footer">Gracias por tu disciplina, participación y confianza. ¡Seguimos creciendo juntos!<div class="firma">Administrador</div></div>
</section>
<?php endforeach; ?></body></html>
<?php
        $html=ob_get_clean();
        try {
            $autoload = __DIR__.'/../vendor/autoload.php';
            if (!is_readable($autoload)) { throw new RuntimeException('Autoload no disponible'); }
            require_once $autoload;
            if (!class_exists(\Dompdf\Dompdf::class)) { throw new RuntimeException('Dompdf no disponible'); }
            $options=new \Dompdf\Options();
            $options->set('isRemoteEnabled',false);
            $pdf=new \Dompdf\Dompdf($options);
            $pdf->loadHtml(preg_replace('~<div class="print-tools">.*?</div>~s','',$html),'UTF-8');
            $pdf->setPaper('letter','portrait');
            $pdf->render();
            $bytes=$pdf->output();
            if (substr($bytes,0,5)!=='%PDF-') { throw new RuntimeException('PDF inválido'); }
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="preliquidacion_2026.pdf"');
            echo $bytes;
        } catch (Throwable $e) {
            error_log('Cierre 2026 PDF: '.$e->getMessage());
            header('Content-Type: text/html; charset=UTF-8');
            echo $html;
        }
        exit;
    }
} catch (Throwable $e) {
    error_log('Cierre 2026: '.$e->getMessage());
    http_response_code(422);
    exit('No se generó la preliquidación. Verifique la conciliación y dependencias. No se registraron pagos.');
}
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Cierre 2026</title><style>
body{font:15px Arial,sans-serif;margin:0;padding:28px;background:#f6f7fb;color:#1f2937}h1{color:#1a237e}table{border-collapse:collapse;width:100%;background:white}td,th{padding:11px;border-bottom:1px solid #e2e8f0;text-align:left;white-space:nowrap}th{background:#1a237e;color:white}a{color:#1a237e}nav{display:flex;gap:10px;flex-wrap:wrap;margin:16px 0}nav a,button{background:#1a237e;color:white;padding:9px 13px;border-radius:6px;text-decoration:none;border:0;cursor:pointer}select{padding:8px;border:1px solid #cbd5e1;border-radius:6px}.scroll{overflow:auto;border:1px solid #e2e8f0;border-radius:8px}tbody tr:hover{background:#eef1fb}
</style></head><body>
<h1>Creciendo Juntos — Liquidación anual</h1><form method="get"><label for="anio">Año de liquidación: </label><select id="anio" name="anio"><?php for($a=2025;$a<=max(2027,(int)date('Y')+1);$a++): ?><option value="<?=$a?>" <?=$a===2026?'selected':''?>><?=$a?></option><?php endfor; ?></select> <button type="submit">Consultar año</button></form><p>Consulta de solo lectura. Estado de pago no verificado.</p>
<nav><a href="liquidaciones.php">Volver al módulo</a><?php foreach(['todos'=>'Todos','alex'=>'Don Alex','dora'=>'Dora','otros'=>'Otros'] as $g=>$label): ?><a href="<?=c26url(['grupo'=>$g])?>"><?=c26h($label)?></a><?php endforeach; ?></nav>
<nav><a href="<?=c26url(['modo'=>'pdf','grupo'=>$grupo,'id'=>$id])?>">PDF de la selección</a><a href="<?=c26url(['modo'=>'excel','grupo'=>$grupo,'id'=>$id])?>">Excel de la selección</a></nav>
<p><?=count($filas)?> socios — Total: <strong><?=c26m(array_sum(array_column($filas,'total')))?></strong></p>
<div class="scroll"><table><thead><tr><th>ID</th><th>Socio</th><th>Ahorro</th><th>Bruta</th><th>Administración</th><th>Neta</th><th>Compensación</th><th>Total</th><th>PDF</th></tr></thead><tbody>
<?php foreach($filas as $f): ?><tr><td><?=(int)$f['id_socio']?></td><td><?=c26h($f['nombre_completo'])?></td><td><?=c26m($f['ahorro'])?></td><td><?=c26m(390000)?></td><td>-<?=c26m(40000)?></td><td><?=c26m(350000)?></td><td><?=c26m($f['compensacion'])?></td><td><strong><?=c26m($f['total'])?></strong></td><td><a href="<?=c26url(['modo'=>'pdf','id'=>$f['id_socio']])?>">Ver</a></td></tr><?php endforeach; ?>
</tbody></table></div></body></html>
