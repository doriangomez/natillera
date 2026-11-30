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
    if (!in_array($modo,['lista','pdf','excel','boleta'],true) || !in_array($grupo,['todos','alex','dora','otros'],true)) { throw new DomainException('Filtro inválido.'); }
    $id = isset($_GET['id']) ? filter_var($_GET['id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) : null;
    if ($id === false) { throw new DomainException('ID inválido.'); }
    $filas = array_values(array_filter($todas,static fn($f)=>($grupo==='todos'||$grupo===$f['grupo'])&&($id===null||$id===(int)$f['id_socio'])));
    if (!$filas) { throw new DomainException('Sin beneficiarios.'); }
    $logo = null;
    if (in_array($modo,['pdf','boleta'],true)) {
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
    if (in_array($modo,['pdf','boleta'],true)) {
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
        if ($modo==='boleta') { header('Content-Type: text/html; charset=UTF-8'); echo $html; exit; }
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
require __DIR__.'/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
<div><h2 class="mb-1">Liquidación anual</h2><p class="text-muted mb-0">Diciembre 2025 – noviembre 2026 · Consulta de solo lectura</p></div>
<form method="get" class="d-flex align-items-center gap-2"><label for="anio" class="form-label mb-0">Año</label><select class="form-select" id="anio" name="anio"><?php for($a=2025;$a<=max(2027,(int)date('Y')+1);$a++): ?><option value="<?=$a?>" <?=$a===2026?'selected':''?>><?=$a?></option><?php endfor; ?></select><button class="btn btn-primary">Consultar</button></form>
</div>
<div class="row g-3 mb-4">
<?php foreach(['Beneficiarios'=>count($filas),'Ganancia neta individual'=>c26m(350000),'Total de la selección'=>c26m(array_sum(array_column($filas,'total')))] as $label=>$value): ?>
<div class="col-md-4"><div class="card h-100 shadow-sm"><div class="card-body"><div class="text-muted small"><?=c26h($label)?></div><div class="fs-4 fw-semibold"><?=c26h($value)?></div></div></div></div>
<?php endforeach; ?></div>
<div class="card mb-4"><div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2"><span class="fw-semibold"><i class="bi bi-people"></i> Beneficiarios</span><div class="d-flex flex-wrap gap-2">
<?php foreach(['todos'=>'Todos','alex'=>'Don Alex','dora'=>'Dora','otros'=>'Otros'] as $g=>$label): ?><a class="btn btn-sm <?=$grupo===$g?'btn-primary':'btn-outline-primary'?>" href="<?=c26url(['grupo'=>$g])?>"><?=c26h($label)?></a><?php endforeach; ?>
</div></div><div class="card-body">
<div class="d-flex flex-wrap gap-2 mb-3"><button class="btn btn-outline-primary" type="button" data-boleta="<?=c26url(['modo'=>'boleta','grupo'=>$grupo,'id'=>$id])?>"><i class="bi bi-printer"></i> Imprimir selección</button><a class="btn btn-outline-danger" target="_blank" rel="noopener" href="<?=c26url(['modo'=>'pdf','grupo'=>$grupo,'id'=>$id])?>"><i class="bi bi-file-earmark-pdf"></i> PDF</a><a class="btn btn-outline-success" href="<?=c26url(['modo'=>'excel','grupo'=>$grupo,'id'=>$id])?>"><i class="bi bi-file-earmark-excel"></i> Excel</a></div>
<div class="alert alert-info py-2">Administración y compensaciones descontadas una sola vez. Estado de pago no verificado.</div>
<div class="table-responsive"><table class="table table-sm table-striped align-middle"><thead><tr><th>ID</th><th>Socio</th><th class="text-end">Ahorro</th><th class="text-end">Bruta</th><th class="text-end">Administración</th><th class="text-end">Neta</th><th class="text-end">Compensación</th><th class="text-end">Total</th><th>Boleta</th></tr></thead><tbody>
<?php foreach($filas as $f): ?><tr><td><?=(int)$f['id_socio']?></td><td><?=c26h($f['nombre_completo'])?></td><td class="text-end"><?=c26m($f['ahorro'])?></td><td class="text-end"><?=c26m(390000)?></td><td class="text-end">-<?=c26m(40000)?></td><td class="text-end"><?=c26m(350000)?></td><td class="text-end"><?=c26m($f['compensacion'])?></td><td class="text-end fw-bold"><?=c26m($f['total'])?></td><td><button type="button" class="btn btn-sm btn-outline-primary" data-boleta="<?=c26url(['modo'=>'boleta','id'=>$f['id_socio']])?>">Ver</button></td></tr><?php endforeach; ?>
</tbody></table></div></div></div>
<div class="modal fade" id="c26Modal" tabindex="-1" aria-labelledby="c26ModalTitle" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="c26ModalTitle">Comprobante de liquidación anual</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div><div class="modal-body p-0"><iframe title="Vista previa del comprobante" id="c26Frame" style="width:100%;height:72vh;border:0" src="about:blank"></iframe></div><div class="modal-footer"><button class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button></div></div></div></div>
<script>
document.addEventListener('DOMContentLoaded',function(){
 const el=document.getElementById('c26Modal'), frame=document.getElementById('c26Frame');
 document.querySelectorAll('[data-boleta]').forEach(function(btn){btn.addEventListener('click',function(){frame.src=btn.dataset.boleta;bootstrap.Modal.getOrCreateInstance(el).show();});});
 el.addEventListener('hidden.bs.modal',function(){frame.src='about:blank';});
});
</script>
<?php require __DIR__.'/../includes/footer.php'; ?>
