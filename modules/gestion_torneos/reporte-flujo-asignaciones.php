<?php
/**
 * Reporte analítico: flujo de asignaciones por ronda.
 * Individual (1) y equipos (3): filas = jugadores. Parejas (2/4): filas = codigo_equipo.
 */
if (!isset($reporte_flujo) || !is_array($reporte_flujo)) {
    echo '<div class="alert alert-warning">No hay datos para el reporte.</div>';
    return;
}

$torneo = $reporte_flujo['torneo'] ?? [];
$jugadores = $reporte_flujo['jugadores'] ?? [];
$rondas = $reporte_flujo['rondas'] ?? [];
$celdas = $reporte_flujo['celdas'] ?? [];
$resumen = $reporte_flujo['resumen'] ?? [];
$es_parejas = !empty($reporte_flujo['es_parejas']);
$es_equipos = !empty($reporte_flujo['es_equipos']);
$es_interclub = !empty($reporte_flujo['es_interclub']);

$script_actual = basename($_SERVER['PHP_SELF'] ?? '');
$use_standalone = isset($use_standalone)
    ? (bool) $use_standalone
    : in_array($script_actual, ['admin_torneo.php', 'panel_torneo.php'], true);
$base_url = $base_url ?? ($use_standalone ? $script_actual : 'index.php?page=torneo_gestion');
$torneo_id = (int) ($torneo['id'] ?? ($_GET['torneo_id'] ?? 0));
$volver_url = $base_url . ($use_standalone ? '?' : '&') . 'action=panel&torneo_id=' . $torneo_id;
$url_xls = 'index.php?page=torneo_gestion&action=reporte_flujo_asignaciones_xls&torneo_id=' . $torneo_id;
$url_pdf = 'index.php?page=torneo_gestion&action=reporte_flujo_asignaciones_pdf&torneo_id=' . $torneo_id;

$claseCelda = static function (?array $cel): string {
    if ($cel === null) {
        return '';
    }
    $parejaUltima = !empty($cel['pareja_repetida_ultima_ronda']);
    $pareja = !empty($cel['pareja_repetida']);
    $enfr = !empty($cel['enfrentamiento_repetido']);
    if ($parejaUltima && $enfr) {
        return 'celda-ambos-ultima';
    }
    if ($parejaUltima) {
        return 'celda-repetida-ultima';
    }
    if ($pareja && $enfr) {
        return 'celda-ambos';
    }
    if ($pareja) {
        return 'celda-repetida';
    }
    if ($enfr) {
        return 'celda-enfrentamiento';
    }
    if (!empty($cel['enfrentamiento_mismo_club'])) {
        return 'celda-mismo-club';
    }
    if (!empty($cel['es_bye'])) {
        return 'celda-bye';
    }
    if (!empty($cel['sin_asignacion'])) {
        return 'celda-vacia';
    }

    return 'celda-normal';
};
?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">

<style>
.flujo-asig-report {
    --flujo-font: "DM Sans", "Segoe UI", system-ui, -apple-system, sans-serif;
    --flujo-mono: "JetBrains Mono", "Cascadia Mono", "Consolas", monospace;
    --flujo-text: #0f172a;
    --flujo-muted: #64748b;
    --flujo-border: #e2e8f0;
    --flujo-head: #0f172a;
    --flujo-row-head: #1e293b;
    font-family: var(--flujo-font);
    color: var(--flujo-text);
    -webkit-font-smoothing: antialiased;
    -moz-osx-font-smoothing: grayscale;
}
.flujo-asig-report .card-header h5 {
    font-family: var(--flujo-font);
    font-weight: 700;
    letter-spacing: -0.02em;
    font-size: 1.15rem;
}
.flujo-asig-report .card-header small {
    font-size: 0.875rem;
    font-weight: 500;
    opacity: 0.88;
    letter-spacing: 0.01em;
}
.flujo-asig-stat {
    font-size: 0.8125rem;
    line-height: 1.45;
    color: #334155;
}
.flujo-asig-stat strong {
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    color: var(--flujo-text);
}
.flujo-asig-stat small {
    font-size: 0.75rem;
    color: var(--flujo-muted);
}
.flujo-asig-wrap {
    overflow: auto;
    max-width: 100%;
    margin-top: 1rem;
    border: 1px solid var(--flujo-border);
    border-radius: 0.5rem;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
}
.flujo-asig-table {
    border-collapse: separate;
    border-spacing: 0;
    font-size: 1.21875rem;
    line-height: 1.35;
    min-width: max-content;
    width: 100%;
}
.flujo-asig-table th,
.flujo-asig-table td {
    border-bottom: 1px solid var(--flujo-border);
    border-right: 1px solid var(--flujo-border);
    padding: 0.5rem 0.625rem;
    text-align: center;
    vertical-align: middle;
}
.flujo-asig-table thead th {
    position: sticky;
    top: 0;
    z-index: 3;
    background: var(--flujo-head);
    color: #f8fafc;
    font-weight: 600;
    font-size: 0.6875rem;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}
.flujo-asig-table thead th:first-child {
    left: 0;
    z-index: 4;
}
.flujo-asig-table tbody th {
    position: sticky;
    left: 0;
    z-index: 2;
    background: var(--flujo-row-head);
    color: #f8fafc;
    font-weight: 600;
    min-width: 10rem;
    text-align: left;
}
.flujo-asig-table tbody tr:nth-child(even) td:not([class*="celda-"]) {
    background: #f8fafc;
}
.flujo-asig-table tbody tr:hover td:not([class*="celda-"]) {
    background: #f1f5f9;
}
.flujo-asig-table tbody th.col-jugador {
    min-width: 11rem;
    max-width: 16rem;
    white-space: normal;
    padding: 0.5rem 0.75rem;
    font-weight: 500;
    font-size: 0.8125rem;
    line-height: 1.3;
    letter-spacing: -0.01em;
}
.flujo-asig-jugador-nombre {
    display: block;
    font-weight: 600;
    color: #f8fafc;
}
.flujo-asig-jugador-id {
    display: inline-block;
    margin-top: 0.2rem;
    font-family: var(--flujo-mono);
    font-size: 0.6875rem;
    font-weight: 600;
    letter-spacing: 0.02em;
    color: #cbd5e1;
    background: rgba(255, 255, 255, 0.08);
    padding: 0.1rem 0.35rem;
    border-radius: 0.25rem;
}
.flujo-asig-jugador-codigo {
    display: block;
    font-family: var(--flujo-mono);
    font-size: 0.875rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    color: #f8fafc;
}
.flujo-asig-jugador-club {
    display: block;
    margin-top: 0.15rem;
    font-size: 0.6875rem;
    font-weight: 500;
    color: #94a3b8;
}
.flujo-asig-table thead th.col-ronda {
    min-width: 4.25rem;
    font-family: var(--flujo-mono);
    font-size: 0.75rem;
    font-weight: 600;
    letter-spacing: 0.04em;
}
.flujo-asig-table td {
    font-variant-numeric: tabular-nums;
    min-width: 4.5rem;
    font-weight: 700;
}
.flujo-asig-table .celda-stack {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.15rem;
    line-height: 1.25;
}
.flujo-asig-table .celda-pareja {
    font-family: var(--flujo-mono);
    font-size: 1.21875rem;
    font-weight: 700;
    letter-spacing: 0.02em;
}
.flujo-asig-table .celda-pareja .celda-lbl {
    font-family: var(--flujo-font);
    font-size: 0.9375rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    color: var(--flujo-muted);
    margin-right: 0.15rem;
}
.flujo-asig-table .celda-contrarios {
    font-family: var(--flujo-mono);
    font-size: 1.03125rem;
    font-weight: 700;
    color: var(--flujo-muted);
    letter-spacing: 0.01em;
}
.flujo-asig-table .celda-mesa {
    font-family: var(--flujo-mono);
    font-size: 1.03125rem;
    font-weight: 700;
    color: #475569;
    letter-spacing: 0.03em;
}
.flujo-asig-table td.celda-normal {
    background: #FFFFFF !important;
    color: #000000;
    font-weight: 700;
}
.flujo-asig-table td.celda-normal .celda-pareja,
.flujo-asig-table td.celda-normal .celda-contrarios,
.flujo-asig-table td.celda-normal .celda-mesa,
.flujo-asig-table td.celda-normal .celda-lbl { color: #000000; font-weight: 700; }
.flujo-asig-table td.celda-repetida {
    background: #FC0133 !important;
    color: #FFFFFF;
    font-weight: 700;
}
.flujo-asig-table td.celda-repetida .celda-pareja,
.flujo-asig-table td.celda-repetida .celda-contrarios,
.flujo-asig-table td.celda-repetida .celda-mesa,
.flujo-asig-table td.celda-repetida .celda-lbl { color: #FFFFFF; font-weight: 700; }
.flujo-asig-table td.celda-repetida-ultima {
    background: #238EF9 !important;
    color: #FFFFFF;
    font-weight: 700;
}
.flujo-asig-table td.celda-repetida-ultima .celda-pareja,
.flujo-asig-table td.celda-repetida-ultima .celda-contrarios,
.flujo-asig-table td.celda-repetida-ultima .celda-mesa,
.flujo-asig-table td.celda-repetida-ultima .celda-lbl { color: #FFFFFF; font-weight: 700; }
.flujo-asig-table td.celda-enfrentamiento {
    background: #E85355 !important;
    color: #000000;
    font-weight: 700;
}
.flujo-asig-table td.celda-enfrentamiento .celda-pareja,
.flujo-asig-table td.celda-enfrentamiento .celda-contrarios,
.flujo-asig-table td.celda-enfrentamiento .celda-mesa,
.flujo-asig-table td.celda-enfrentamiento .celda-lbl { color: #000000; font-weight: 700; }
.flujo-asig-table td.celda-ambos {
    background: #FC0133 !important;
    color: #FFFFFF;
    font-weight: 700;
}
.flujo-asig-table td.celda-ambos .celda-pareja,
.flujo-asig-table td.celda-ambos .celda-contrarios,
.flujo-asig-table td.celda-ambos .celda-mesa,
.flujo-asig-table td.celda-ambos .celda-lbl { color: #FFFFFF; font-weight: 700; }
.flujo-asig-table td.celda-ambos-ultima {
    background: #238EF9 !important;
    color: #FFFFFF;
    font-weight: 700;
}
.flujo-asig-table td.celda-ambos-ultima .celda-pareja,
.flujo-asig-table td.celda-ambos-ultima .celda-contrarios,
.flujo-asig-table td.celda-ambos-ultima .celda-mesa,
.flujo-asig-table td.celda-ambos-ultima .celda-lbl { color: #FFFFFF; font-weight: 700; }
.flujo-asig-table td.celda-bye {
    background: #B5D573 !important;
    color: #000000;
    font-weight: 700;
    font-size: 1.125rem;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}
.flujo-asig-table td.celda-mismo-club {
    background: #F59E0B !important;
    color: #000000;
    font-weight: 700;
}
.flujo-asig-table td.celda-mismo-club .celda-contrarios,
.flujo-asig-table td.celda-mismo-club .celda-mesa { color: #000000; font-weight: 700; }
.flujo-asig-table td.celda-vacia {
    background: #f8fafc;
    color: #cbd5e1;
    font-size: 1.3125rem;
    font-weight: 700;
}
.flujo-asig-leyenda {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem 1.25rem;
    margin: 1rem 0;
    padding: 0.75rem 1rem;
    background: #f8fafc;
    border: 1px solid var(--flujo-border);
    border-radius: 0.5rem;
    font-size: 0.8125rem;
    line-height: 1.4;
    color: #475569;
}
.flujo-asig-leyenda span { display: inline-flex; align-items: center; gap: 0.4rem; }
.flujo-asig-leyenda .swatch {
    width: 0.875rem;
    height: 0.875rem;
    border-radius: 0.2rem;
    border: 1px solid rgba(15, 23, 42, 0.12);
    flex-shrink: 0;
}
.flujo-asig-leyenda strong { font-weight: 600; color: var(--flujo-text); }
@media print {
    .no-print-flujo { display: none !important; }
    .flujo-asig-wrap { overflow: visible; box-shadow: none; border-color: #ccc; }
    .flujo-asig-table thead th,
    .flujo-asig-table tbody th { position: static; }
    .flujo-asig-table { font-size: 10.5pt; }
    .flujo-asig-table tbody td { font-weight: 700; }
}
</style>

<div class="card shadow-sm flujo-asig-report">
    <div class="card-header bg-dark text-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="mb-0"><i class="fas fa-project-diagram me-2"></i>Flujo de asignaciones por ronda</h5>
            <small><?= htmlspecialchars((string) ($torneo['nombre'] ?? 'Torneo')) ?>
                <?php if ($es_parejas): ?> · Modalidad parejas
                <?php elseif ($es_equipos): ?> · Modalidad equipos (asignación individual)
                <?php endif; ?>
            </small>
        </div>
        <div class="no-print-flujo d-flex flex-wrap gap-2">
            <?php if ($rondas !== [] && $jugadores !== []): ?>
                <a href="<?= htmlspecialchars($url_xls) ?>" class="btn btn-sm btn-success">
                    <i class="fas fa-file-excel me-1"></i> Excel
                </a>
                <a href="<?= htmlspecialchars($url_pdf) ?>" class="btn btn-sm btn-danger" target="_blank" rel="noopener">
                    <i class="fas fa-file-pdf me-1"></i> PDF
                </a>
            <?php endif; ?>
            <button type="button" class="btn btn-sm btn-light" onclick="window.print()">
                <i class="fas fa-print me-1"></i> Imprimir
            </button>
            <a href="<?= htmlspecialchars($volver_url) ?>" class="btn btn-sm btn-outline-light">
                <i class="fas fa-arrow-left me-1"></i> Volver
            </a>
        </div>
    </div>
    <div class="card-body">
        <?php if ($rondas === []): ?>
            <div class="alert alert-info mb-0">
                <i class="fas fa-info-circle me-2"></i>No hay rondas generadas para este torneo.
            </div>
        <?php elseif ($jugadores === []): ?>
            <div class="alert alert-warning mb-0">
                <i class="fas fa-exclamation-triangle me-2"></i>No hay inscritos activos para mostrar.
            </div>
        <?php else: ?>
            <div class="row mb-3 g-2">
                <div class="col-md-3">
                    <div class="border rounded p-2 bg-light h-100 flujo-asig-stat">
                        <strong><?= count($rondas) ?></strong> rondas ·
                        <strong><?= count($jugadores) ?></strong> <?= $es_parejas ? 'parejas' : 'jugadores' ?>
                    </div>
                </div>
                <?php if (!$es_parejas): ?>
                <div class="col-md-3">
                    <div class="border rounded p-2 h-100 flujo-asig-stat <?= (int) ($resumen['total_repeticiones_pareja'] ?? 0) > 0 ? 'bg-danger-subtle border-danger' : 'bg-success-subtle border-success' ?>">
                        Pareja repetida: <strong><?= (int) ($resumen['total_repeticiones_pareja'] ?? 0) ?></strong>
                        <small class="d-block"><?= (int) ($resumen['jugadores_con_repeticion_pareja'] ?? 0) ?> jugadores</small>
                    </div>
                </div>
                <?php endif; ?>
                <div class="col-md-3">
                    <div class="border rounded p-2 h-100 flujo-asig-stat <?= (int) ($resumen['total_repeticiones_enfrentamiento'] ?? 0) > 0 ? 'bg-warning-subtle border-warning' : 'bg-success-subtle border-success' ?>">
                        Enfrentamiento repetido<?= $es_parejas ? ' (cód. pareja)' : '' ?>: <strong><?= (int) ($resumen['total_repeticiones_enfrentamiento'] ?? 0) ?></strong>
                        <small class="d-block"><?= (int) ($resumen['jugadores_con_repeticion_enfrentamiento'] ?? 0) ?> <?= $es_parejas ? 'parejas' : 'jugadores' ?></small>
                    </div>
                </div>
                <?php if ($es_interclub): ?>
                <div class="col-md-3">
                    <div class="border rounded p-2 h-100 flujo-asig-stat <?= (int) ($resumen['total_enfrentamientos_mismo_club'] ?? 0) > 0 ? 'bg-warning-subtle border-warning' : 'bg-success-subtle border-success' ?>">
                        Mismo club enfrentado: <strong><?= (int) ($resumen['total_enfrentamientos_mismo_club'] ?? 0) ?></strong>
                        <small class="d-block"><?= (int) ($resumen['parejas_con_enfrentamiento_mismo_club'] ?? 0) ?> parejas</small>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <div class="flujo-asig-leyenda">
                <span><i class="swatch" style="background:#FFFFFF;border:1px solid #cbd5e1"></i> Sin incidencia</span>
                <?php if (!$es_parejas): ?>
                <span><i class="swatch" style="background:#FC0133"></i> Pareja repetida (mismo compañero)</span>
                <span><i class="swatch" style="background:#238EF9"></i> Pareja repetida en última ronda</span>
                <?php endif; ?>
                <span><i class="swatch" style="background:#E85355"></i> Enfrentamiento repetido<?= $es_parejas ? ' (mismo cód. pareja rival)' : ' (mismo rival)' ?></span>
                <?php if ($es_interclub): ?>
                <span><i class="swatch" style="background:#F59E0B"></i> Parejas del mismo club enfrentadas</span>
                <?php endif; ?>
                <span><i class="swatch" style="background:#B5D573"></i> BYE</span>
                <?php if ($es_parejas): ?>
                <span>Celda: <em>vs cód. pareja rival</em> · mesa <em>N - L</em></span>
                <?php else: ?>
                <span>Celda: <strong>P: ID pareja</strong> · <em>vs ID rivales</em> · mesa <em>N - L</em></span>
                <?php endif; ?>
            </div>

            <div class="flujo-asig-wrap">
                <table class="flujo-asig-table">
                    <thead>
                        <tr>
                            <th><?= $es_parejas ? 'Pareja' : 'Jugador' ?></th>
                            <?php foreach ($rondas as $ronda): ?>
                                <th class="col-ronda">R<?= (int) $ronda ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($jugadores as $jug):
                            $claveCelda = $es_parejas
                                ? (string) ($jug['clave'] ?? $jug['codigo_equipo'] ?? '')
                                : (string) (int) ($jug['id_usuario'] ?? 0);
                            ?>
                            <tr>
                                <th class="col-jugador" title="<?= htmlspecialchars((string) ($jug['nombre'] ?? '')) ?>">
                                    <?php if ($es_parejas): ?>
                                        <span class="flujo-asig-jugador-codigo"><?= htmlspecialchars((string) ($jug['codigo_equipo'] ?? '')) ?></span>
                                        <span class="flujo-asig-jugador-nombre"><?= htmlspecialchars(mb_strimwidth((string) ($jug['nombre'] ?? ''), 0, 40, '…', 'UTF-8')) ?></span>
                                        <?php if (!empty($jug['club_nombre'])): ?>
                                            <span class="flujo-asig-jugador-club"><?= htmlspecialchars((string) $jug['club_nombre']) ?></span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="flujo-asig-jugador-nombre"><?= htmlspecialchars(mb_strimwidth((string) ($jug['nombre'] ?? ''), 0, 36, '…', 'UTF-8')) ?></span>
                                        <span class="flujo-asig-jugador-id">#<?= (int) ($jug['id_mostrar'] ?? 0) ?></span>
                                    <?php endif; ?>
                                </th>
                                <?php foreach ($rondas as $ronda):
                                    $cel = $celdas[$ronda][$claveCelda] ?? null;
                                    ?>
                                    <td class="<?= htmlspecialchars($claseCelda($cel)) ?>">
                                        <?php if ($cel && !empty($cel['es_bye'])): ?>
                                            BYE
                                        <?php elseif ($cel && empty($cel['sin_asignacion'])): ?>
                                            <div class="celda-stack">
                                                <?php if (!$es_parejas && isset($cel['pareja_id']) && $cel['pareja_id'] !== null): ?>
                                                    <span class="celda-pareja"><span class="celda-lbl">P</span><?= (int) $cel['pareja_id'] ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($cel['contrarios_codigos'])): ?>
                                                    <span class="celda-contrarios">vs <?= htmlspecialchars(implode(', ', $cel['contrarios_codigos'])) ?></span>
                                                <?php elseif (!empty($cel['contrarios_ids'])): ?>
                                                    <span class="celda-contrarios">vs <?= htmlspecialchars(implode(', ', array_map('intval', $cel['contrarios_ids']))) ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($cel['mesa_texto'])): ?>
                                                    <span class="celda-mesa"><?= htmlspecialchars((string) $cel['mesa_texto']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
