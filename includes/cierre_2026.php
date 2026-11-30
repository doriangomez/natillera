<?php
declare(strict_types=1);

/** Consulta anual 2026: no crea liquidaciones ni registra pagos. */
function cierre2026Importe($valor): int {
    $s = (string)$valor;
    if (!preg_match('/^-?[0-9]{1,10}(?:\\.0{1,2})?$/D', $s)) {
        throw new DomainException('Importe no entero o inválido.');
    }
    return (int)$s;
}

function cierre2026Validar(array $filas): array {
    $ids = array_values(array_diff(range(1,51), [4,5,11,12,13,22,23]));
    if (count($filas) !== 44 || array_map('intval', array_column($filas,'id_socio')) !== $ids) {
        throw new DomainException('Beneficiarios distintos del cierre certificado.');
    }
    $sumas = array_fill_keys(['ahorro','administracion','compensacion','saldo','total'],0);
    $grupos = ['alex'=>[0,0],'dora'=>[0,0],'otros'=>[0,0]];
    $especiales = [9=>1050000,14=>930000,35=>1450000,10=>1790000];
    foreach ($filas as &$f) {
        $id = (int)$f['id_socio'];
        foreach (['ahorro','administracion','compensacion','saldo','pollas'] as $k) {
            $f[$k] = cierre2026Importe($f[$k]);
        }
        $comp = $id===9 ? 500000 : ($id===14 ? 220000 : 0);
        $f['total'] = $f['saldo'] + 390000;
        if ($f['administracion'] !== 40000 || $f['compensacion'] !== $comp
            || $f['total'] !== $f['ahorro'] + 350000 - $comp
            || $f['ahorro'] < 0 || $f['total'] < 0
            || (isset($especiales[$id]) && $f['total'] !== $especiales[$id])) {
            throw new DomainException('Diferencia individual en el socio '.$id);
        }
        $f['grupo'] = ($id===21 || ($id>=39 && $id<=50)) ? 'alex' : (in_array($id,[28,29,30,31],true) ? 'dora' : 'otros');
        $f['ganancia_bruta'] = 390000;
        $f['ganancia_neta'] = 350000;
        foreach ($sumas as $k=>$v) { $sumas[$k] += $f[$k]; }
        $grupos[$f['grupo']][0]++;
        $grupos[$f['grupo']][1] += $f['total'];
    }
    unset($f);
    if ($sumas !== ['ahorro'=>58190000,'administracion'=>1760000,'compensacion'=>720000,'saldo'=>55710000,'total'=>72870000]
        || $grupos !== ['alex'=>[13,20150000],'dora'=>[4,6200000],'otros'=>[27,46520000]]) {
        throw new DomainException('Totales distintos del cierre certificado.');
    }
    return $filas;
}

function cierre2026Consultar(PDO $pdo): array {
    if ($pdo->inTransaction()) { throw new DomainException('Transacción previa abierta.'); }
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
    try {
        $sql = "SELECT s.id_socio, TRIM(s.nombre_completo) nombre_completo,
          s.saldo_socio saldo,
          SUM(CASE WHEN m.id_actividad=8 THEN m.valor ELSE 0 END) ahorro,
          SUM(CASE WHEN m.id_actividad=5 THEN m.valor ELSE 0 END) pollas,
          SUM(CASE WHEN m.id_actividad=20 AND m.modulo='cierre_2026_administracion_v1' THEN m.valor ELSE 0 END) administracion,
          SUM(CASE WHEN m.id_actividad IN (16,28) AND m.modulo='cierre_2026_compensacion_v1' THEN m.valor ELSE 0 END) compensacion
          FROM socios s JOIN movimientos m ON m.id_socio=s.id_socio
          WHERE s.activo=1 AND s.id_socio NOT IN (11,12)
          AND ((m.anio=2025 AND m.mes=12) OR (m.anio=2026 AND m.mes BETWEEN 1 AND 11))
          GROUP BY s.id_socio,s.nombre_completo,s.saldo_socio ORDER BY s.id_socio";
        return cierre2026Validar($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC));
    } finally {
        $pdo->exec('ROLLBACK');
    }
}
