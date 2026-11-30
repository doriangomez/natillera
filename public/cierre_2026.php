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
    $estados = [];
    if (in_array($modo,['pdf','boleta'],true)) {
        $q = $pdo->query('SELECT id_socio, MAX(CASE WHEN saldo_capital_actual IS NULL OR saldo_intereses_actual IS NULL THEN 2 WHEN saldo_capital_actual > 0 OR saldo_intereses_actual > 0 THEN 1 ELSE 0 END) AS pendiente FROM prestamos GROUP BY id_socio');
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $p) { $estados[(int)$p['id_socio']] = (int)$p['pendiente'] === 2 ? 'No verificado' : ((int)$p['pendiente'] === 1 ? 'Saldo pendiente' : 'Al día'); }
    }
    $detallesAhorro = [];
    $detallesPolla = [];
    $ganadores = [];
    $meses = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];
    if (in_array($modo,['pdf','boleta'],true)) {
        $idsDetalle = array_map('intval',array_column($filas,'id_socio'));
        $marcas = implode(',',array_fill(0,count($idsDetalle),'?'));
        $stmtDetalle = $pdo->prepare("SELECT id_socio,anio,mes,COALESCE(quincena,0) quincena,id_actividad,SUM(valor) valor
          FROM movimientos WHERE id_socio IN ($marcas) AND id_actividad IN (5,8)
          AND ((anio=2025 AND mes=12) OR (anio=2026 AND mes BETWEEN 1 AND 11))
          GROUP BY id_socio,anio,mes,COALESCE(quincena,0),id_actividad
          ORDER BY id_socio,anio,mes,quincena,id_actividad");
        $stmtDetalle->execute($idsDetalle);
        foreach ($stmtDetalle->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $sid=(int)$d['id_socio'];
            $clave=sprintf('%04d-%02d',(int)$d['anio'],(int)$d['mes']);
            $d['clave']=$clave;
            $d['periodo']=$meses[(int)$d['mes']].' '.$d['anio'].((int)$d['quincena']>0?' - Q'.(int)$d['quincena']:'');
            $d['valor']=cierre2026Importe($d['valor']);
            if ((int)$d['id_actividad']===8) { $detallesAhorro[$sid][]=$d; }
            else { $detallesPolla[$sid][$clave]=($detallesPolla[$sid][$clave]??0)+$d['valor']; }
        }
        foreach ($filas as $fila) {
            $sid=(int)$fila['id_socio'];
            if (array_sum(array_column($detallesAhorro[$sid]??[],'valor'))!==$fila['ahorro']
                || array_sum($detallesPolla[$sid]??[])!==$fila['pollas']) {
                throw new DomainException('Detalle no conciliado para socio '.$sid);
            }
        }
        try {
            $q=$pdo->query("SELECT anio,mes,numero_ganador FROM polla_resultados WHERE (anio=2025 AND mes=12) OR (anio=2026 AND mes BETWEEN 1 AND 11)");
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $g) {
                $ganadores[sprintf('%04d-%02d',(int)$g['anio'],(int)$g['mes'])]=$g['numero_ganador'];
            }
        } catch (Throwable $e) { error_log('Cierre 2026 resultados polla: '.$e->getMessage()); }
    }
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
            @page { margin: 1.5cm; }
            thead { display: table-header-group; } tr { page-break-inside: avoid; }
            :root { color-scheme: light; }
            @font-face {
                font-family: 'DejaVu Sans';
                font-style: normal;
                font-weight: normal;
                src: local('DejaVu Sans'), local('DejaVuSans');
            }
            @font-face {
                font-family: 'DejaVu Sans';
                font-style: normal;
                font-weight: bold;
                src: local('DejaVu Sans Bold'), local('DejaVuSans-Bold');
            }
            body {
                font-family: 'DejaVu Sans', sans-serif;
                color: #111827;
                font-size: 10.5pt;
                line-height: 1.35;
                margin: 0;
                padding: 0;
                background: #fff;
            }
            .document {
                width: 100%;
            }
            .header {
                display: flex;
                align-items: center;
                gap: 12px;
                padding: 0 0 8px;
                margin-bottom: 6px;
                border-bottom: 2px solid #003366;
            }
            .header img {
                width: 80px;
                height: 80px;
                object-fit: contain;
            }
            .header-title {
                font-size: 14pt;
                font-weight: 700;
                margin: 0;
                color: #0b1f33;
            }
            .meta {
                margin: 2px 0 0;
                font-size: 9.5pt;
                color: #4b5563;
            }
            .section {
                margin-bottom: 10px;
            }
            .section-title {
                font-size: 14pt;
                font-weight: 700;
                color: #003366;
                margin: 0 0 6px 0;
            }
            .table {
                width: 100%;
                border-collapse: collapse;
                font-size: 10pt;
            }
            .table th {
                background: #003366;
                color: #fff;
                padding: 5px;
                border: 1px solid #999;
                text-align: left;
            }
            .table td {
                padding: 4px;
                border: 1px solid #999;
            }
            .table tr:nth-child(even) td {
                background: #F4F4F4;
            }
            .text-right { text-align: right; }
            .text-center { text-align: center; }
            .nota {
                margin: 0;
                font-size: 10pt;
                color: #111827;
                background: #eef2ff;
                border: 1px solid #c7d2fe;
                padding: 6px 8px;
            }
            .footer {
                text-align: center;
                color: #4b5563;
                font-size: 9.5pt;
                margin-top: 10px;
            }
        </style>
<style>.boleta{page-break-after:always}.boleta:last-child{page-break-after:auto}.print-tools{padding:12px;background:#eef1fb;margin-bottom:16px}@media print{.print-tools{display:none}}</style></head><body><div class="print-tools"><button onclick="window.print()">Imprimir / guardar como PDF</button></div>
<?php foreach($filas as $f): ?>
<section class="boleta document">
<div class="header" style="display:block">
<?php if($logo): ?><img src="<?=c26h($logo)?>" alt="Logo" data-role="logo"><?php endif; ?>
<div class="header-title">Creciendo Juntos – Liquidación anual del socio</div>
<p class="meta">Generado: <?=c26h(date('Y-m-d H:i'))?> · Socio #<?=(int)$f['id_socio']?></p>
<p class="meta">Diciembre 2025 – noviembre 2026</p></div>
<div class="section"><h2 class="section-title">Datos del socio</h2>
<table class="table"><thead><tr><th>Campo</th><th>Valor</th></tr></thead><tbody>
<tr><td>Nombre</td><td><?=c26h($f['nombre_completo'])?></td></tr>
<tr><td>Estado de préstamos (consulta actual)</td><td><?=c26h($estados[(int)$f['id_socio']] ?? 'Al día')?></td></tr>
</tbody></table></div>
<div class="section"><h2 class="section-title">Pagos de cuota — Ahorro acumulado</h2>
<table class="table"><thead><tr><th>Período</th><th class="text-right">Valor aportado</th><th class="text-right">Acumulado</th></tr></thead><tbody>
<?php $acumulado=0; $sid=(int)$f['id_socio']; foreach($detallesAhorro[$sid]??[] as $d): $acumulado+=$d['valor']; ?>
<tr><td><?=c26h($d['periodo'])?></td><td class="text-right"><?=c26m($d['valor'])?></td><td class="text-right"><?=c26m($acumulado)?></td></tr>
<?php endforeach; ?>
<tr><td><strong>Total aportado</strong></td><td class="text-right"><strong><?=c26m($f['ahorro'])?></strong></td><td class="text-right"><strong><?=c26m($acumulado)?></strong></td></tr>
</tbody></table></div>
<div class="section"><h2 class="section-title">Pollas — Números ganadores</h2>
<?php $abreviaturas=[1=>'Ene',2=>'Feb',3=>'Mar',4=>'Abr',5=>'May',6=>'Jun',7=>'Jul',8=>'Ago',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dic']; ?>
<table class="table" style="table-layout:fixed;text-align:center;font-size:9pt"><thead><tr>
<?php for($i=0;$i<12;$i++): $m=$i===0?12:$i; ?>
<th style="text-align:center;padding:4px"><?=c26h($abreviaturas[$m])?></th>
<?php endfor; ?></tr></thead><tbody><tr>
<?php for($i=0;$i<12;$i++): $y=$i===0?2025:2026; $m=$i===0?12:$i; $clave=sprintf('%04d-%02d',$y,$m); ?>
<td style="text-align:center;padding:4px;font-weight:bold"><?=c26h($ganadores[$clave]??'—')?></td>
<?php endfor; ?></tr></tbody></table>
<p class="meta">Diciembre 2025 a noviembre 2026.</p></div>
<div class="section"><h2 class="section-title">Liquidación definitiva 2026</h2>
<table class="table"><thead><tr><th>Concepto</th><th class="text-right">Valor</th></tr></thead><tbody>
<tr><td>Ahorro acumulado</td><td class="text-right"><?=c26m($f['ahorro'])?></td></tr>
<tr><td>Ganancia bruta</td><td class="text-right"><?=c26m(390000)?></td></tr>
<tr><td>Cuota de administración</td><td class="text-right">-<?=c26m(40000)?></td></tr>
<tr><td>Ganancia neta</td><td class="text-right"><?=c26m(350000)?></td></tr>
<?php if($f['compensacion']): ?><tr><td>Compensación de préstamo ya aplicada</td><td class="text-right">-<?=c26m($f['compensacion'])?></td></tr><?php endif; ?>
<tr><td style="background:#003366;color:white;font-weight:bold">TOTAL A RECIBIR</td><td class="text-right" style="background:#003366;color:white;font-weight:bold"><?=c26m($f['total'])?></td></tr>
</tbody></table></div>
<div class="section"><h2 class="section-title">Observaciones</h2><p class="nota">Gracias por tu disciplina, participación y confianza. ¡Seguimos creciendo juntos!</p></div>
<div class="footer">Documento generado electrónicamente — no acredita pago.</div>
</section>
<?php endforeach; ?></body></html>
<?php
        $html=ob_get_clean();
        if ($modo==='boleta') { header('Content-Type: text/html; charset=UTF-8'); echo $html; exit; }
        try {
            $autoload = null;
            foreach ([__DIR__.'/../vendor/autoload.php',__DIR__.'/../actions/vendor/autoload.php'] as $candidate) { if (is_readable($candidate)) { $autoload = $candidate; break; } }
            if ($autoload === null) { throw new RuntimeException('Autoload no disponible'); }
            require_once $autoload;
            if (!class_exists(\Dompdf\Dompdf::class)) { throw new RuntimeException('Dompdf no disponible'); }
            $options=new \Dompdf\Options();
            $options->set('isRemoteEnabled',false);
            $pdf=new \Dompdf\Dompdf($options);
            $pdf->loadHtml(preg_replace('~<div class="print-tools">.*?</div>~s','',$html),'UTF-8');
            $pdf->setPaper('A4','portrait');
            $pdf->render();
            $bytes=$pdf->output();
            if (substr($bytes,0,5)!=='%PDF-') { throw new RuntimeException('PDF inválido'); }
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="liquidacion_2026_'.($id===null?$grupo:'socio_'.$id).'.pdf"');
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
