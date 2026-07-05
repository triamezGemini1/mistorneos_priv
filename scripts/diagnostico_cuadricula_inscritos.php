<?php
/**
 * Diagnóstico: inscritos vs cuadrícula (sin Composer).
 * Uso: php scripts/diagnostico_cuadricula_inscritos.php [torneo_id] [ronda]
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib/Env.php';
require_once __DIR__ . '/../lib/InscritosHelper.php';
require_once __DIR__ . '/../lib/CuadriculaAsignacionesHelper.php';

Env::load(__DIR__ . '/../.env');

$host = Env::get('DB_HOST', 'localhost');
$port = Env::get('DB_PORT', '3306');
$name = Env::get('DB_DATABASE', 'mistorneos_priv');
$user = Env::get('DB_USERNAME', 'root');
$pass = Env::get('DB_PASSWORD', '');

$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
    $user,
    $pass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$torneoId = isset($argv[1]) ? (int) $argv[1] : 0;
$ronda = isset($argv[2]) ? (int) $argv[2] : 0;

if ($torneoId <= 0) {
    $st = $pdo->query("
        SELECT i.torneo_id, t.nombre, COUNT(*) AS total
        FROM inscritos i
        INNER JOIN tournaments t ON t.id = i.torneo_id
        GROUP BY i.torneo_id, t.nombre
        HAVING total > 30
        ORDER BY total DESC
        LIMIT 10
    ");
    echo "Torneos con más inscritos (pase torneo_id y ronda como argumentos):\n";
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $stR = $pdo->prepare('SELECT MAX(partida) FROM partiresul WHERE id_torneo = ?');
        $stR->execute([(int) $row['torneo_id']]);
        $maxR = (int) $stR->fetchColumn();
        echo sprintf(
            "  id=%d ronda_max=%d total_insc=%d — %s\n",
            (int) $row['torneo_id'],
            $maxR,
            (int) $row['total'],
            (string) $row['nombre']
        );
    }
    exit(0);
}

if ($ronda <= 0) {
    $stR = $pdo->prepare('SELECT MAX(partida) FROM partiresul WHERE id_torneo = ?');
    $stR->execute([$torneoId]);
    $ronda = (int) $stR->fetchColumn();
    if ($ronda <= 0) {
        fwrite(STDERR, "No hay rondas en partiresul para torneo $torneoId\n");
        exit(1);
    }
    echo "Usando ronda $ronda (última con datos)\n\n";
}

$whereEleg = InscritosHelper::sqlWhereElegibleParaMesaConAlias('i');
$whereNoRet = str_replace('estatus', 'i.estatus', InscritosHelper::SQL_WHERE_NO_RETIRADO);

echo "=== DIAGNÓSTICO CUADRÍCULA torneo=$torneoId ronda=$ronda ===\n\n";

$stT = $pdo->prepare('SELECT id, nombre, club_responsable, modalidad FROM tournaments WHERE id = ?');
$stT->execute([$torneoId]);
$torneo = $stT->fetch(PDO::FETCH_ASSOC);
echo 'Torneo: ' . ($torneo['nombre'] ?? '?') . "\n";
echo 'club_responsable=' . ($torneo['club_responsable'] ?? '') . ' modalidad=' . ($torneo['modalidad'] ?? '') . "\n\n";

$stAll = $pdo->prepare('SELECT COUNT(*) FROM inscritos WHERE torneo_id = ?');
$stAll->execute([$torneoId]);
$totalAll = (int) $stAll->fetchColumn();

$stEleg = $pdo->prepare("SELECT COUNT(*) FROM inscritos i WHERE i.torneo_id = ? AND {$whereEleg}");
$stEleg->execute([$torneoId]);
$totalEleg = (int) $stEleg->fetchColumn();

$stNoRet = $pdo->prepare("SELECT COUNT(*) FROM inscritos i WHERE i.torneo_id = ? AND {$whereNoRet}");
$stNoRet->execute([$torneoId]);
$totalNoRet = (int) $stNoRet->fetchColumn();

$lista = CuadriculaAsignacionesHelper::listarPorRonda($pdo, $torneoId, $ronda);
$contar = CuadriculaAsignacionesHelper::contarInscritosNoRetirados($pdo, $torneoId);

$stPr = $pdo->prepare('SELECT COUNT(*) FROM partiresul WHERE id_torneo = ? AND partida = ?');
$stPr->execute([$torneoId, $ronda]);
$totalPr = (int) $stPr->fetchColumn();

echo "Conteos:\n";
echo "  inscritos TOTAL (todos estatus):      $totalAll\n";
echo "  inscritos elegibles (cuadrícula):     $totalEleg  (= helper contar: $contar)\n";
echo "  inscritos NO_RETIRADO (sin fix NULL): $totalNoRet\n";
echo "  filas helper listarPorRonda:          " . count($lista) . "\n";
echo "  filas partiresul ronda:               $totalPr\n\n";

$stEstatus = $pdo->prepare("
    SELECT CAST(i.estatus AS CHAR) AS estatus_raw, COUNT(*) AS c
    FROM inscritos i
    WHERE i.torneo_id = ?
    GROUP BY CAST(i.estatus AS CHAR)
    ORDER BY c DESC
");
$stEstatus->execute([$torneoId]);
echo "Distribución estatus:\n";
foreach ($stEstatus->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $raw = $row['estatus_raw'] === null || $row['estatus_raw'] === '' ? '(NULL/vacío)' : $row['estatus_raw'];
    echo sprintf("  estatus=%-15s count=%d\n", $raw, (int) $row['c']);
}
echo "\n";

$stExcl = $pdo->prepare("
    SELECT i.id, i.id_usuario, CAST(i.estatus AS CHAR) AS estatus_raw, u.nombre, u.numfvd
    FROM inscritos i
    LEFT JOIN usuarios u ON u.id = i.id_usuario
    WHERE i.torneo_id = ?
      AND NOT ({$whereEleg})
    ORDER BY i.id_usuario
");
$stExcl->execute([$torneoId]);
$excluidos = $stExcl->fetchAll(PDO::FETCH_ASSOC);
echo 'Excluidos por filtro (retirados estatus 4/retirado): ' . count($excluidos) . "\n";
foreach ($excluidos as $ex) {
    echo sprintf(
        "  id_usuario=%s estatus=%s nombre=%s numfvd=%s\n",
        (string) ($ex['id_usuario'] ?? ''),
        (string) ($ex['estatus_raw'] ?? ''),
        (string) ($ex['nombre'] ?? '(sin usuario)'),
        (string) ($ex['numfvd'] ?? '')
    );
}
echo "\n";

$stSinUsuario = $pdo->prepare("
    SELECT i.id, i.id_usuario, CAST(i.estatus AS CHAR) AS estatus_raw
    FROM inscritos i
    LEFT JOIN usuarios u ON u.id = i.id_usuario
    WHERE i.torneo_id = ? AND ({$whereEleg}) AND u.id IS NULL
");
$stSinUsuario->execute([$torneoId]);
$sinUsuario = $stSinUsuario->fetchAll(PDO::FETCH_ASSOC);
echo 'Elegibles sin usuarios (INNER JOIN los omite): ' . count($sinUsuario) . "\n";
foreach ($sinUsuario as $su) {
    echo sprintf("  inscrito.id=%s id_usuario=%s estatus=%s\n", (string) $su['id'], (string) $su['id_usuario'], (string) $su['estatus_raw']);
}
echo "\n";

$stElegRows = $pdo->prepare("
    SELECT i.id_usuario, CAST(i.estatus AS CHAR) AS estatus_raw, u.nombre, u.numfvd
    FROM inscritos i
    INNER JOIN usuarios u ON u.id = i.id_usuario
    WHERE i.torneo_id = ? AND ({$whereEleg})
    ORDER BY i.id_usuario
");
$stElegRows->execute([$torneoId]);
$elegRows = $stElegRows->fetchAll(PDO::FETCH_ASSOC);
$idsLista = array_flip(array_map(static fn ($r) => (int) $r['id_usuario'], $lista));
$faltan = [];
foreach ($elegRows as $row) {
    if (!isset($idsLista[(int) $row['id_usuario']])) {
        $faltan[] = $row;
    }
}
echo 'Elegibles que NO están en listarPorRonda: ' . count($faltan) . "\n";
foreach ($faltan as $f) {
    echo sprintf("  id_usuario=%s estatus=%s nombre=%s\n", (string) $f['id_usuario'], (string) $f['estatus_raw'], (string) $f['nombre']);
}
echo "\n";

$stPrIds = $pdo->prepare('SELECT id_usuario, mesa FROM partiresul WHERE id_torneo = ? AND partida = ?');
$stPrIds->execute([$torneoId, $ronda]);
$prByUser = [];
foreach ($stPrIds->fetchAll(PDO::FETCH_ASSOC) as $pr) {
    $prByUser[(int) $pr['id_usuario']] = (int) $pr['mesa'];
}

$sinPr = [];
foreach ($elegRows as $row) {
    $uid = (int) $row['id_usuario'];
    if (!isset($prByUser[$uid])) {
        $sinPr[] = $row;
    }
}
echo 'Elegibles sin partiresul en ronda (BYE esperado): ' . count($sinPr) . "\n";
foreach (array_slice($sinPr, 0, 25) as $sp) {
    echo sprintf("  id_usuario=%s estatus=%s %s\n", (string) $sp['id_usuario'], (string) $sp['estatus_raw'], (string) $sp['nombre']);
}
if (count($sinPr) > 25) {
    echo '  ... y ' . (count($sinPr) - 25) . " más\n";
}

$bye = 0;
$mesa = 0;
foreach ($lista as $l) {
    if ((int) ($l['mesa'] ?? 0) === 0) {
        $bye++;
    } else {
        $mesa++;
    }
}
echo "\nResumen cuadrícula: en mesa=$mesa bye=$bye total=" . count($lista) . "\n";

// id_usuario=0 en inscritos
$stZero = $pdo->prepare("SELECT COUNT(*) FROM inscritos i WHERE i.torneo_id = ? AND ({$whereEleg}) AND (i.id_usuario IS NULL OR i.id_usuario <= 0)");
$stZero->execute([$torneoId]);
$zeroIds = (int) $stZero->fetchColumn();
if ($zeroIds > 0) {
    echo "\nATENCIÓN: $zeroIds inscritos elegibles con id_usuario NULL/0 (no aparecen en cuadrícula)\n";
}

// club_responsable=7: numfvd vacío
if ((int) ($torneo['club_responsable'] ?? 0) === 7) {
    $stNum = $pdo->prepare("
        SELECT i.id_usuario, u.nombre, COALESCE(u.numfvd, 0) AS numfvd
        FROM inscritos i
        INNER JOIN usuarios u ON u.id = i.id_usuario
        WHERE i.torneo_id = ? AND ({$whereEleg}) AND (u.numfvd IS NULL OR u.numfvd <= 0)
    ");
    $stNum->execute([$torneoId]);
    $sinNumfvd = $stNum->fetchAll(PDO::FETCH_ASSOC);
    echo "\nclub_responsable=7: elegibles sin numfvd (ID visible vacío en cuadrícula): " . count($sinNumfvd) . "\n";
    foreach ($sinNumfvd as $sn) {
        echo sprintf("  id_usuario=%s numfvd=%s %s\n", (string) $sn['id_usuario'], (string) $sn['numfvd'], (string) $sn['nombre']);
    }
}
