<?php

declare(strict_types=1);

require_once __DIR__ . '/CuadriculaAsignacionesHelper.php';
require_once __DIR__ . '/ResumenParticipacionHelper.php';
require_once __DIR__ . '/ResultadosReporteData.php';

/**
 * Matriz analítica por ronda.
 * Individual (1) y equipos (3): filas = jugadores; celda con pareja de mesa, rivales e incidencias por jugador.
 * Parejas (2/4): filas = codigo_equipo; repetición de enfrentamiento por código de pareja rival.
 * Interclubes (parejas): marca cuando dos parejas del mismo club se enfrentan.
 */
final class ReporteFlujoAsignacionesHelper
{
    private const LETRAS = [1 => 'A', 2 => 'C', 3 => 'B', 4 => 'D'];

    /**
     * @return array{
     *   torneo: array<string, mixed>,
     *   jugadores: list<array{id_usuario: int, id_mostrar: int, nombre: string}>,
     *   rondas: list<int>,
     *   celdas: array<int, array<int, array<string, mixed>>>,
     *   resumen: array{
     *     total_repeticiones_pareja: int,
     *     total_repeticiones_enfrentamiento: int,
     *     jugadores_con_repeticion_pareja: int,
     *     jugadores_con_repeticion_enfrentamiento: int
     *   },
     *   usar_numfvd: bool
     * }
     */
    public static function construir(PDO $pdo, int $torneoId): array
    {
        $stTorneo = $pdo->prepare('SELECT * FROM tournaments WHERE id = ? LIMIT 1');
        $stTorneo->execute([$torneoId]);
        $torneo = $stTorneo->fetch(PDO::FETCH_ASSOC) ?: [];
        $modalidad = (int) ($torneo['modalidad'] ?? 0);
        $esInterclub = (int) ($torneo['tipo_torneo'] ?? 0) === 1;
        $usarNumfvd = !ResultadosReporteData::esModalidadEquipos($modalidad)
            && (int) ($torneo['club_responsable'] ?? 0) === 7;

        // Solo parejas (2/4): agrupación por codigo_equipo. Equipos (3) = misma matriz que individual.
        if (ResultadosReporteData::esModalidadParejas($modalidad)) {
            return self::construirParejas($pdo, $torneoId, $torneo, $usarNumfvd, $esInterclub);
        }

        return self::construirIndividual(
            $pdo,
            $torneoId,
            $torneo,
            $modalidad,
            $usarNumfvd,
            $esInterclub
        );
    }

    /**
     * Individual (1) y equipos (3): una fila por jugador inscrito.
     *
     * @param array<string, mixed> $torneo
     * @return array<string, mixed>
     */
    private static function construirIndividual(
        PDO $pdo,
        int $torneoId,
        array $torneo,
        int $modalidad,
        bool $usarNumfvd,
        bool $esInterclub
    ): array {
        $esEquipos = ResultadosReporteData::esModalidadEquipos($modalidad);
        $jugadores = self::listarJugadores($pdo, $torneoId, $usarNumfvd, $esEquipos);
        $rondas = self::listarRondas($pdo, $torneoId);
        $porRondaMesa = self::cargarPartiresulPorRonda($pdo, $torneoId);

        $celdas = [];
        $historialPareja = [];
        $historialEnfrentamiento = [];
        $totalRepPareja = 0;
        $totalRepEnfrent = 0;
        $jugadoresRepPareja = [];
        $jugadoresRepEnfrent = [];
        $ultimaRonda = $rondas !== [] ? (int) end($rondas) : 0;

        foreach ($rondas as $ronda) {
            $mesasRonda = $porRondaMesa[$ronda] ?? [];
            $parejasRonda = [];
            $enfrentRonda = [];

            foreach ($jugadores as $jug) {
                $uid = (int) $jug['id_usuario'];
                $celdas[$ronda][$uid] = self::resolverCelda(
                    $uid,
                    $mesasRonda,
                    $jugadores,
                    $usarNumfvd
                );
            }

            foreach ($jugadores as $jug) {
                $uid = (int) $jug['id_usuario'];
                $cel = $celdas[$ronda][$uid] ?? null;
                if ($cel === null || !empty($cel['es_bye']) || !empty($cel['sin_asignacion'])) {
                    continue;
                }

                $parejaUid = (int) ($cel['pareja_uid'] ?? 0);
                if ($parejaUid > 0) {
                    $clave = min($uid, $parejaUid) . ':' . max($uid, $parejaUid);
                    if (!isset($parejasRonda[$clave])) {
                        $parejasRonda[$clave] = true;
                        if (isset($historialPareja[$uid][$parejaUid])) {
                            ++$totalRepPareja;
                            $jugadoresRepPareja[$uid] = true;
                            $jugadoresRepPareja[$parejaUid] = true;
                            $celdas[$ronda][$uid]['pareja_repetida'] = true;
                            $celdas[$ronda][$parejaUid]['pareja_repetida'] = true;
                            if ($ronda === $ultimaRonda) {
                                $celdas[$ronda][$uid]['pareja_repetida_ultima_ronda'] = true;
                                $celdas[$ronda][$parejaUid]['pareja_repetida_ultima_ronda'] = true;
                            }
                        }
                        $historialPareja[$uid][$parejaUid] = true;
                        $historialPareja[$parejaUid][$uid] = true;
                    }
                }

                foreach ($cel['contrarios_uids'] ?? [] as $cuid) {
                    $cuid = (int) $cuid;
                    if ($cuid <= 0) {
                        continue;
                    }
                    $claveE = min($uid, $cuid) . ':' . max($uid, $cuid);
                    if (isset($enfrentRonda[$claveE])) {
                        continue;
                    }
                    $enfrentRonda[$claveE] = true;

                    if (isset($historialEnfrentamiento[$uid][$cuid])) {
                        ++$totalRepEnfrent;
                        $jugadoresRepEnfrent[$uid] = true;
                        $jugadoresRepEnfrent[$cuid] = true;
                        $celdas[$ronda][$uid]['enfrentamiento_repetido'] = true;
                        $celdas[$ronda][$cuid]['enfrentamiento_repetido'] = true;
                    }
                    $historialEnfrentamiento[$uid][$cuid] = true;
                    $historialEnfrentamiento[$cuid][$uid] = true;
                }
            }
        }

        return [
            'torneo' => $torneo,
            'jugadores' => $jugadores,
            'rondas' => $rondas,
            'celdas' => $celdas,
            'resumen' => [
                'total_repeticiones_pareja' => $totalRepPareja,
                'total_repeticiones_enfrentamiento' => $totalRepEnfrent,
                'jugadores_con_repeticion_pareja' => count($jugadoresRepPareja),
                'jugadores_con_repeticion_enfrentamiento' => count($jugadoresRepEnfrent),
                'total_enfrentamientos_mismo_club' => 0,
                'parejas_con_enfrentamiento_mismo_club' => 0,
                // Compatibilidad con vista anterior
                'total_repeticiones' => $totalRepPareja,
                'jugadores_con_repeticion' => count($jugadoresRepPareja),
            ],
            'es_parejas' => false,
            'es_equipos' => $esEquipos,
            'es_interclub' => $esInterclub,
            'usar_numfvd' => $usarNumfvd,
        ];
    }

    /**
     * Parejas (2/4): una fila por codigo_equipo registrado.
     *
     * @param array<string, mixed> $torneo
     * @return array<string, mixed>
     */
    private static function construirParejas(
        PDO $pdo,
        int $torneoId,
        array $torneo,
        bool $usarNumfvd,
        bool $esInterclub
    ): array {
        $mapaInscritos = self::cargarMapaInscritosParejas($pdo, $torneoId, $usarNumfvd);
        $parejas = self::listarParejasRegistradas($mapaInscritos);
        $rondas = self::listarRondas($pdo, $torneoId);
        $porRondaMesa = self::cargarPartiresulPorRonda($pdo, $torneoId);

        $celdas = [];
        $historialEnfrentamientoCodigo = [];
        $totalRepEnfrent = 0;
        $parejasRepEnfrent = [];
        $totalMismoClub = 0;
        $parejasMismoClub = [];

        foreach ($rondas as $ronda) {
            $mesasRonda = $porRondaMesa[$ronda] ?? [];
            $enfrentRonda = [];

            foreach ($parejas as $par) {
                $clave = (string) $par['clave'];
                $celdas[$ronda][$clave] = self::resolverCeldaPareja(
                    $par,
                    $mesasRonda,
                    $mapaInscritos,
                    $usarNumfvd
                );
            }

            foreach ($mesasRonda['mesas'] ?? [] as $listaMesa) {
                $lados = self::codigosParejasEnMesa($listaMesa, $mapaInscritos);
                $codAc = $lados['ac'];
                $codBd = $lados['bd'];
                if ($codAc === '' || $codBd === '' || $codAc === $codBd) {
                    continue;
                }

                $claveE = min($codAc, $codBd) . '|' . max($codAc, $codBd);
                if (isset($enfrentRonda[$claveE])) {
                    continue;
                }
                $enfrentRonda[$claveE] = true;

                if (isset($historialEnfrentamientoCodigo[$claveE])) {
                    ++$totalRepEnfrent;
                    $parejasRepEnfrent[$codAc] = true;
                    $parejasRepEnfrent[$codBd] = true;
                    if (isset($celdas[$ronda][$codAc])) {
                        $celdas[$ronda][$codAc]['enfrentamiento_repetido'] = true;
                    }
                    if (isset($celdas[$ronda][$codBd])) {
                        $celdas[$ronda][$codBd]['enfrentamiento_repetido'] = true;
                    }
                }
                $historialEnfrentamientoCodigo[$claveE] = true;

                if ($esInterclub) {
                    $clubAc = (int) ($mapaInscritos['por_codigo'][$codAc]['id_club'] ?? 0);
                    $clubBd = (int) ($mapaInscritos['por_codigo'][$codBd]['id_club'] ?? 0);
                    if ($clubAc > 0 && $clubAc === $clubBd) {
                        ++$totalMismoClub;
                        $parejasMismoClub[$codAc] = true;
                        $parejasMismoClub[$codBd] = true;
                        if (isset($celdas[$ronda][$codAc])) {
                            $celdas[$ronda][$codAc]['enfrentamiento_mismo_club'] = true;
                        }
                        if (isset($celdas[$ronda][$codBd])) {
                            $celdas[$ronda][$codBd]['enfrentamiento_mismo_club'] = true;
                        }
                    }
                }
            }
        }

        return [
            'torneo' => $torneo,
            'jugadores' => $parejas,
            'rondas' => $rondas,
            'celdas' => $celdas,
            'resumen' => [
                'total_repeticiones_pareja' => 0,
                'total_repeticiones_enfrentamiento' => $totalRepEnfrent,
                'jugadores_con_repeticion_pareja' => 0,
                'jugadores_con_repeticion_enfrentamiento' => count($parejasRepEnfrent),
                'total_enfrentamientos_mismo_club' => $totalMismoClub,
                'parejas_con_enfrentamiento_mismo_club' => count($parejasMismoClub),
                'total_repeticiones' => 0,
                'jugadores_con_repeticion' => 0,
            ],
            'es_parejas' => true,
            'es_equipos' => false,
            'es_interclub' => $esInterclub,
            'usar_numfvd' => $usarNumfvd,
        ];
    }

    public static function enviarExcel(PDO $pdo, int $torneoId): void
    {
        $reporte = self::construir($pdo, $torneoId);
        $nombre = preg_replace('/[^\w\-]+/u', '_', (string) ($reporte['torneo']['nombre'] ?? 'torneo'));
        $filename = 'flujo_asignaciones_' . $nombre . '_' . $torneoId . '_' . date('Y-m-d_His') . '.xls';

        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');
        echo self::renderHtmlTabla($reporte, false);
        exit;
    }

    public static function enviarPdf(PDO $pdo, int $torneoId): void
    {
        $reporte = self::construir($pdo, $torneoId);
        $html = self::renderHtmlTabla($reporte, true);
        $filename = 'flujo_asignaciones_torneo_' . $torneoId . '_' . date('Ymd_His') . '.pdf';
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';

        if (is_file($autoload) && is_readable($autoload)) {
            try {
                require_once $autoload;
                if (class_exists(\Dompdf\Dompdf::class)) {
                    $opt = new \Dompdf\Options();
                    $opt->set('isRemoteEnabled', false);
                    $opt->set('defaultFont', 'DejaVu Sans');
                    $pdf = new \Dompdf\Dompdf($opt);
                    $pdf->loadHtml($html, 'UTF-8');
                    $pdf->setPaper('letter', 'landscape');
                    $pdf->render();
                    while (ob_get_level()) {
                        ob_end_clean();
                    }
                    $pdf->stream($filename, ['Attachment' => true]);
                    exit;
                }
            } catch (Throwable $e) {
                // fallback HTML
            }
        }

        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: text/html; charset=UTF-8');
        header('Content-Disposition: attachment; filename="flujo_asignaciones_' . $torneoId . '_imprimir.html"');
        echo $html;
        exit;
    }

    /**
     * @param array<string, mixed> $reporte
     */
    public static function renderHtmlTabla(array $reporte, bool $paraPdf): string
    {
        $torneo = $reporte['torneo'] ?? [];
        $jugadores = $reporte['jugadores'] ?? [];
        $rondas = $reporte['rondas'] ?? [];
        $celdas = $reporte['celdas'] ?? [];
        $resumen = $reporte['resumen'] ?? [];
        $esParejas = !empty($reporte['es_parejas']);
        $esEquipos = !empty($reporte['es_equipos']);
        $esInterclub = !empty($reporte['es_interclub']);
        $esc = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $etiquetaFila = $esParejas ? 'Pareja' : 'Jugador';
        $etiquetaUnidad = $esParejas ? 'parejas' : 'jugadores';

        $cssCeldas = '.ok{background:#FFFFFF;color:#000;font-weight:bold}'
            . '.rp{background:#FC0133;color:#fff;font-weight:bold}'
            . '.rpu{background:#238EF9;color:#fff;font-weight:bold}'
            . '.re{background:#E85355;color:#000;font-weight:bold}'
            . '.rb{background:#FC0133;color:#fff;font-weight:bold}'
            . '.rbu{background:#238EF9;color:#fff;font-weight:bold}'
            . '.mc{background:#F59E0B;color:#000;font-weight:bold}'
            . '.bye{background:#B5D573;color:#000;font-weight:bold;font-size:6.5pt;letter-spacing:0.04em}';

        $css = $paraPdf
            ? '@page{size:letter landscape;margin:8mm}'
                . 'body{font-family:DejaVu Sans,sans-serif;font-size:7pt;color:#0f172a;line-height:1.35}'
                . 'h1{font-size:13pt;font-weight:bold;letter-spacing:-0.02em;margin:0 0 6px;color:#0f172a}'
                . '.meta{font-size:7.5pt;color:#475569;margin-bottom:8px;line-height:1.45}'
                . 'table{border-collapse:collapse;width:100%;font-variant-numeric:tabular-nums}'
                . 'th,td{border:1px solid #cbd5e1;padding:3px 5px;text-align:center;vertical-align:middle}'
                . 'tbody td{font-size:10.5pt;font-weight:bold}'
                . 'thead th{background:#0f172a;color:#f8fafc;font-size:6.5pt;font-weight:bold;letter-spacing:0.05em;text-transform:uppercase}'
                . 'tbody th{background:#1e293b;color:#f8fafc;font-size:7pt;font-weight:bold;text-align:left}'
                . $cssCeldas
                . '.celda-ln{display:block;line-height:1.3}.celda-num{font-weight:bold}'
            : 'body{font-family:Calibri,"Segoe UI",Arial,sans-serif;font-size:10pt;color:#0f172a;line-height:1.35}'
                . 'h1{font-size:16pt;font-weight:bold;letter-spacing:-0.02em}'
                . '.meta{font-size:9pt;color:#475569;margin-bottom:10px}'
                . 'table{border-collapse:collapse;font-variant-numeric:tabular-nums}'
                . 'th,td{border:1px solid #cbd5e1;padding:5px 7px;text-align:center;vertical-align:middle}'
                . 'tbody td{font-size:15pt;font-weight:bold}'
                . 'thead th{background:#0f172a;color:#f8fafc;font-size:8pt;font-weight:bold;letter-spacing:0.05em}'
                . 'tbody th{background:#1e293b;color:#f8fafc;font-size:9pt;font-weight:bold;text-align:left}'
                . $cssCeldas
                . '.celda-ln{display:block;line-height:1.35}.celda-num{font-weight:bold}';

        $html = '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Flujo asignaciones</title>'
            . '<style>' . $css . '</style></head><body>';
        $html .= '<h1>Flujo de asignaciones por ronda</h1>';
        $html .= '<p class="meta"><strong>' . $esc($torneo['nombre'] ?? 'Torneo') . '</strong> · '
            . count($rondas) . ' rondas · ' . count($jugadores) . ' ' . $esc($etiquetaUnidad) . ' · Generado: ' . $esc(date('d/m/Y H:i'));
        if ($esParejas) {
            $html .= '<br>Modalidad parejas · Repeticiones enfrentamiento (cód. pareja): <strong>'
                . (int) ($resumen['total_repeticiones_enfrentamiento'] ?? 0) . '</strong>';
            if ($esInterclub) {
                $html .= ' · Mismo club enfrentado: <strong>'
                    . (int) ($resumen['total_enfrentamientos_mismo_club'] ?? 0) . '</strong>';
            }
        } else {
            if ($esEquipos) {
                $html .= '<br>Modalidad equipos · Asignación individual por jugador';
            }
            $html .= '<br>Repeticiones pareja: <strong>' . (int) ($resumen['total_repeticiones_pareja'] ?? 0) . '</strong>'
                . ' · Repeticiones enfrentamiento: <strong>' . (int) ($resumen['total_repeticiones_enfrentamiento'] ?? 0) . '</strong>';
        }
        $html .= '</p>';

        if ($rondas === [] || $jugadores === []) {
            $html .= '<p>Sin datos para exportar.</p></body></html>';
            return $html;
        }

        $html .= '<table><thead><tr><th>' . $esc($etiquetaFila) . '</th>';
        foreach ($rondas as $ronda) {
            $html .= '<th>R' . (int) $ronda . '</th>';
        }
        $html .= '</tr></thead><tbody>';

        foreach ($jugadores as $jug) {
            $claveCelda = $esParejas
                ? (string) ($jug['clave'] ?? $jug['codigo_equipo'] ?? '')
                : (string) (int) ($jug['id_usuario'] ?? 0);
            $html .= '<tr><th>';
            if ($esParejas) {
                $html .= $esc((string) ($jug['codigo_equipo'] ?? ''));
                $nombres = $jug['nombres'] ?? [];
                if ($nombres !== []) {
                    $html .= '<br><span class="celda-num">' . $esc(implode(' / ', $nombres)) . '</span>';
                }
            } else {
                $html .= $esc(mb_strimwidth((string) ($jug['nombre'] ?? ''), 0, 30, '…', 'UTF-8'))
                    . '<br><span class="celda-num">#' . (int) ($jug['id_mostrar'] ?? 0) . '</span>';
            }
            $html .= '</th>';
            foreach ($rondas as $ronda) {
                $cel = $celdas[$ronda][$claveCelda] ?? null;
                $cls = self::claseCeldaExport($cel);
                $html .= '<td' . ($cls !== '' ? ' class="' . $cls . '"' : '') . '>';
                $html .= self::htmlCeldaExport($cel, $esc, $esParejas);
                $html .= '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        $leyenda = 'Leyenda: blanco = sin incidencia · #FC0133 = pareja repetida · #238EF9 = pareja repetida (última ronda) · '
            . '#E85355 = enfrentamiento repetido · #B5D573 = BYE';
        if ($esInterclub) {
            $leyenda .= ' · #F59E0B = parejas del mismo club enfrentadas';
        }
        $html .= '<p class="meta">' . $leyenda . '</p>';
        $html .= '</body></html>';

        return $html;
    }

    /**
     * @param array<string, mixed>|null $cel
     */
    private static function claseCeldaExport(?array $cel): string
    {
        if ($cel === null) {
            return '';
        }
        $parejaUltima = !empty($cel['pareja_repetida_ultima_ronda']);
        $pareja = !empty($cel['pareja_repetida']);
        $enfr = !empty($cel['enfrentamiento_repetido']);
        if ($parejaUltima && $enfr) {
            return 'rbu';
        }
        if ($parejaUltima) {
            return 'rpu';
        }
        if ($pareja && $enfr) {
            return 'rb';
        }
        if ($pareja) {
            return 'rp';
        }
        if ($enfr) {
            return 're';
        }
        if (!empty($cel['enfrentamiento_mismo_club'])) {
            return 'mc';
        }
        if (!empty($cel['es_bye'])) {
            return 'bye';
        }
        if (!empty($cel['sin_asignacion'])) {
            return '';
        }

        return 'ok';
    }

    /**
     * @param array<string, mixed>|null $cel
     * @param callable(string): string $esc
     */
    private static function htmlCeldaExport(?array $cel, callable $esc, bool $esParejas = false): string
    {
        if ($cel === null || !empty($cel['sin_asignacion'])) {
            return $esc('—');
        }
        if (!empty($cel['es_bye'])) {
            return $esc('BYE');
        }
        $partes = [];
        if (!$esParejas && $cel['pareja_id'] !== null) {
            $partes[] = '<span class="celda-ln"><span class="celda-num">P ' . (int) $cel['pareja_id'] . '</span></span>';
        }
        $contrariosCodigos = $cel['contrarios_codigos'] ?? [];
        if ($contrariosCodigos !== []) {
            $partes[] = '<span class="celda-ln">vs ' . $esc(implode(', ', $contrariosCodigos)) . '</span>';
        } else {
            $contrarios = $cel['contrarios_ids'] ?? [];
            if ($contrarios !== []) {
                $partes[] = '<span class="celda-ln">vs ' . $esc(implode(', ', array_map('strval', array_map('intval', $contrarios)))) . '</span>';
            }
        }
        if (!empty($cel['mesa_texto'])) {
            $partes[] = '<span class="celda-ln celda-num">' . $esc((string) $cel['mesa_texto']) . '</span>';
        }

        return $partes !== [] ? implode('', $partes) : $esc('—');
    }

    /**
     * @return list<array{id_usuario: int, id_mostrar: int, nombre: string}>
     */
    private static function listarJugadores(PDO $pdo, int $torneoId, bool $usarNumfvd, bool $esEquipos = false): array
    {
        $whereInsc = InscritosHelper::sqlWhereElegibleParaMesaConAlias('i');
        $orderSql = $esEquipos
            ? 'COALESCE(NULLIF(TRIM(i.codigo_equipo), \'\'), \'zzz\') ASC, nombre ASC, i.id_usuario ASC'
            : 'nombre ASC, i.id_usuario ASC';
        $sql = "SELECT i.id_usuario, COALESCE(u.numfvd, 0) AS numfvd,
                   COALESCE(NULLIF(TRIM(i.codigo_equipo), ''), '') AS codigo_equipo,
                   COALESCE(NULLIF(TRIM(u.nombre), ''), NULLIF(TRIM(u.username), ''), CONCAT('Jugador ', i.id_usuario)) AS nombre
            FROM inscritos i
            INNER JOIN usuarios u ON u.id = i.id_usuario
            WHERE i.torneo_id = ? AND {$whereInsc}
            ORDER BY {$orderSql}";
        $st = $pdo->prepare($sql);
        $st->execute([$torneoId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $r) {
            $uid = (int) ($r['id_usuario'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $idMostrar = $usarNumfvd ? (int) ($r['numfvd'] ?? 0) : $uid;
            if ($idMostrar <= 0) {
                $idMostrar = $uid;
            }
            $row = [
                'id_usuario' => $uid,
                'id_mostrar' => $idMostrar,
                'nombre' => (string) ($r['nombre'] ?? ''),
            ];
            if ($esEquipos) {
                $row['codigo_equipo'] = (string) ($r['codigo_equipo'] ?? '');
            }
            $out[] = $row;
        }

        return $out;
    }

    /** @return list<int> */
    private static function listarRondas(PDO $pdo, int $torneoId): array
    {
        $st = $pdo->prepare('
            SELECT DISTINCT CAST(partida AS UNSIGNED) AS ronda
            FROM partiresul
            WHERE id_torneo = ?
            ORDER BY ronda ASC
        ');
        $st->execute([$torneoId]);
        $rondas = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $r) {
            $n = (int) $r;
            if ($n > 0) {
                $rondas[] = $n;
            }
        }

        return $rondas;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function cargarPartiresulPorRonda(PDO $pdo, int $torneoId): array
    {
        $joinU = ResumenParticipacionHelper::sqlJoinUsuariosDesdePartiresul('pr', 'u', 'INNER');
        $sql = "SELECT
              CAST(pr.partida AS UNSIGNED) AS ronda,
              pr.id_usuario AS pr_id_usuario,
              pr.mesa,
              pr.secuencia,
              u.id AS usuario_id_real,
              COALESCE(u.numfvd, 0) AS numfvd,
              " . ResumenParticipacionHelper::sqlExprNombreUsuarioPartiresul('u', 'pr') . " AS nombre_completo
            FROM partiresul pr
            {$joinU}
            WHERE pr.id_torneo = ?
            ORDER BY ronda ASC, pr.mesa ASC, pr.secuencia ASC";
        $st = $pdo->prepare($sql);
        $st->execute([$torneoId]);

        $porRonda = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $ronda = (int) ($fila['ronda'] ?? 0);
            if ($ronda <= 0) {
                continue;
            }
            $uidReal = (int) ($fila['usuario_id_real'] ?? 0);
            if ($uidReal <= 0) {
                $uidReal = (int) ($fila['pr_id_usuario'] ?? 0);
            }
            $mesa = (int) ($fila['mesa'] ?? 0);
            $jugador = [
                'id_usuario' => $uidReal,
                'pr_id_usuario' => (int) ($fila['pr_id_usuario'] ?? 0),
                'mesa' => $mesa,
                'secuencia' => (int) ($fila['secuencia'] ?? 0),
                'nombre_completo' => (string) ($fila['nombre_completo'] ?? ''),
                'numfvd' => (int) ($fila['numfvd'] ?? 0),
            ];
            if ($mesa <= 0) {
                $porRonda[$ronda]['bye'][$uidReal] = $jugador;
            } else {
                $porRonda[$ronda]['mesas'][$mesa][] = $jugador;
            }
        }

        return $porRonda;
    }

    /**
     * @param list<array{id_usuario: int, id_mostrar: int, nombre: string}> $jugadores
     * @return array<string, mixed>
     */
    private static function resolverCelda(
        int $uid,
        array $mesasRonda,
        array $jugadores,
        bool $usarNumfvd
    ): array {
        $vacio = [
            'texto' => '—',
            'pareja_id' => null,
            'pareja_uid' => null,
            'contrarios_uids' => [],
            'contrarios_ids' => [],
            'mesa_texto' => '',
            'es_bye' => false,
            'sin_asignacion' => true,
            'pareja_repetida' => false,
            'pareja_repetida_ultima_ronda' => false,
            'enfrentamiento_repetido' => false,
        ];

        if ($mesasRonda === []) {
            return $vacio;
        }

        $bye = $mesasRonda['bye'][$uid] ?? null;
        if ($bye !== null) {
            return [
                'texto' => 'BYE',
                'pareja_id' => null,
                'pareja_uid' => null,
                'contrarios_uids' => [],
                'contrarios_ids' => [],
                'mesa_texto' => 'BYE',
                'es_bye' => true,
                'sin_asignacion' => false,
                'pareja_repetida' => false,
                'pareja_repetida_ultima_ronda' => false,
                'enfrentamiento_repetido' => false,
            ];
        }

        $filaJugador = null;
        $mesaNum = 0;
        $jugadoresMesa = [];
        foreach ($mesasRonda['mesas'] ?? [] as $numMesa => $lista) {
            foreach ($lista as $j) {
                if ((int) ($j['id_usuario'] ?? 0) === $uid) {
                    $filaJugador = $j;
                    $mesaNum = (int) $numMesa;
                    $jugadoresMesa = $lista;
                    break 2;
                }
            }
        }

        if ($filaJugador === null) {
            return $vacio;
        }

        $secuencia = (int) ($filaJugador['secuencia'] ?? 0);
        $letra = self::LETRAS[$secuencia] ?? '';
        $mesaTexto = $letra !== '' ? "{$mesaNum} - {$letra}" : (string) $mesaNum;

        $idsPropios = ResumenParticipacionHelper::normalizarIdsPartiresulJugador(
            $uid,
            (int) ($filaJugador['pr_id_usuario'] ?? $uid),
            (int) ($filaJugador['numfvd'] ?? 0)
        );
        $res = ResumenParticipacionHelper::resolverCompaneroYContrarios($jugadoresMesa, $idsPropios, $secuencia);
        $companero = $res['companero'];
        $contrariosUids = [];
        $contrariosIds = [];
        foreach ($res['contrarios'] as $cont) {
            $cuid = (int) ($cont['id_usuario'] ?? 0);
            if ($cuid <= 0) {
                continue;
            }
            $contrariosUids[] = $cuid;
            $contrariosIds[] = self::idMostrarDeJugador($jugadores, $cuid, $usarNumfvd, $cuid);
        }

        if ($companero === null) {
            return [
                'texto' => $mesaTexto,
                'pareja_id' => null,
                'pareja_uid' => null,
                'contrarios_uids' => $contrariosUids,
                'contrarios_ids' => $contrariosIds,
                'mesa_texto' => $mesaTexto,
                'es_bye' => false,
                'sin_asignacion' => false,
                'pareja_repetida' => false,
                'pareja_repetida_ultima_ronda' => false,
                'enfrentamiento_repetido' => false,
            ];
        }

        $parejaUid = (int) ($companero['id_usuario'] ?? 0);
        $parejaIdMostrar = self::idMostrarDeJugador($jugadores, $parejaUid, $usarNumfvd, $parejaUid);

        return [
            'texto' => (string) $parejaIdMostrar . "\n" . $mesaTexto,
            'pareja_id' => $parejaIdMostrar,
            'pareja_uid' => $parejaUid,
            'contrarios_uids' => $contrariosUids,
            'contrarios_ids' => $contrariosIds,
            'mesa_texto' => $mesaTexto,
            'es_bye' => false,
            'sin_asignacion' => false,
            'pareja_repetida' => false,
            'pareja_repetida_ultima_ronda' => false,
            'enfrentamiento_repetido' => false,
        ];
    }

    /**
     * @param list<array{id_usuario: int, id_mostrar: int, nombre: string}> $jugadores
     */
    private static function idMostrarDeJugador(array $jugadores, int $uid, bool $usarNumfvd, int $fallback): int
    {
        foreach ($jugadores as $j) {
            if ((int) $j['id_usuario'] === $uid) {
                return (int) $j['id_mostrar'];
            }
        }

        return $usarNumfvd ? $fallback : $uid;
    }

    /**
     * @return array{
     *   por_usuario: array<int, array{codigo: string, id_club: int, club_nombre: string, id_mostrar: int, nombre: string}>,
     *   por_codigo: array<string, array{id_club: int, club_nombre: string, miembros: list<int>, nombres: list<string>, ids_mostrar: list<int>}>
     * }
     */
    private static function cargarMapaInscritosParejas(PDO $pdo, int $torneoId, bool $usarNumfvd): array
    {
        $whereInsc = InscritosHelper::sqlWhereElegibleParaMesaConAlias('i');
        $sql = "SELECT i.id_usuario, i.codigo_equipo, i.id_club,
                   COALESCE(NULLIF(TRIM(c.nombre), ''), '') AS club_nombre,
                   COALESCE(u.numfvd, 0) AS numfvd,
                   COALESCE(NULLIF(TRIM(u.nombre), ''), NULLIF(TRIM(u.username), ''), CONCAT('Jugador ', i.id_usuario)) AS nombre
            FROM inscritos i
            INNER JOIN usuarios u ON u.id = i.id_usuario
            LEFT JOIN clubes c ON c.id = i.id_club
            WHERE i.torneo_id = ? AND {$whereInsc}
            ORDER BY i.codigo_equipo ASC, nombre ASC";
        $st = $pdo->prepare($sql);
        $st->execute([$torneoId]);

        $porUsuario = [];
        $porCodigo = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $uid = (int) ($r['id_usuario'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $codigo = trim((string) ($r['codigo_equipo'] ?? ''));
            $idMostrar = $usarNumfvd ? (int) ($r['numfvd'] ?? 0) : $uid;
            if ($idMostrar <= 0) {
                $idMostrar = $uid;
            }
            $nombre = (string) ($r['nombre'] ?? '');
            $idClub = (int) ($r['id_club'] ?? 0);
            $clubNombre = (string) ($r['club_nombre'] ?? '');
            $porUsuario[$uid] = [
                'codigo' => $codigo,
                'id_club' => $idClub,
                'club_nombre' => $clubNombre,
                'id_mostrar' => $idMostrar,
                'nombre' => $nombre,
            ];
            if ($codigo === '' || $codigo === '000-000') {
                continue;
            }
            if (!isset($porCodigo[$codigo])) {
                $porCodigo[$codigo] = [
                    'id_club' => $idClub,
                    'club_nombre' => $clubNombre,
                    'miembros' => [],
                    'nombres' => [],
                    'ids_mostrar' => [],
                ];
            }
            $porCodigo[$codigo]['miembros'][] = $uid;
            $porCodigo[$codigo]['nombres'][] = $nombre;
            $porCodigo[$codigo]['ids_mostrar'][] = $idMostrar;
        }

        return ['por_usuario' => $porUsuario, 'por_codigo' => $porCodigo];
    }

    /**
     * @param array{por_usuario: array<int, mixed>, por_codigo: array<string, mixed>} $mapaInscritos
     * @return list<array<string, mixed>>
     */
    private static function listarParejasRegistradas(array $mapaInscritos): array
    {
        $out = [];
        foreach ($mapaInscritos['por_codigo'] as $codigo => $meta) {
            $miembros = $meta['miembros'] ?? [];
            if ($miembros === []) {
                continue;
            }
            $uidRef = (int) $miembros[0];
            $nombres = $meta['nombres'] ?? [];
            $out[] = [
                'clave' => (string) $codigo,
                'codigo_equipo' => (string) $codigo,
                'id_usuario' => $uidRef,
                'id_mostrar' => (string) $codigo,
                'nombre' => implode(' / ', $nombres),
                'nombres' => $nombres,
                'ids_mostrar' => $meta['ids_mostrar'] ?? [],
                'miembros' => $miembros,
                'id_club' => (int) ($meta['id_club'] ?? 0),
                'club_nombre' => (string) ($meta['club_nombre'] ?? ''),
            ];
        }
        usort($out, static function (array $a, array $b): int {
            return strcmp((string) ($a['codigo_equipo'] ?? ''), (string) ($b['codigo_equipo'] ?? ''));
        });

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $jugadoresMesa
     * @param array{por_usuario: array<int, array{codigo: string}>} $mapaInscritos
     * @return array{ac: string, bd: string}
     */
    private static function codigosParejasEnMesa(array $jugadoresMesa, array $mapaInscritos): array
    {
        $porSec = [];
        foreach ($jugadoresMesa as $j) {
            $s = (int) ($j['secuencia'] ?? 0);
            if ($s >= 1 && $s <= 4) {
                $porSec[$s] = $j;
            }
        }

        $codAc = '';
        foreach ([1, 2] as $sec) {
            if (!isset($porSec[$sec])) {
                continue;
            }
            $uid = (int) ($porSec[$sec]['id_usuario'] ?? 0);
            $cod = trim((string) ($mapaInscritos['por_usuario'][$uid]['codigo'] ?? ''));
            if ($cod !== '' && $cod !== '000-000') {
                $codAc = $cod;
                break;
            }
        }

        $codBd = '';
        foreach ([3, 4] as $sec) {
            if (!isset($porSec[$sec])) {
                continue;
            }
            $uid = (int) ($porSec[$sec]['id_usuario'] ?? 0);
            $cod = trim((string) ($mapaInscritos['por_usuario'][$uid]['codigo'] ?? ''));
            if ($cod !== '' && $cod !== '000-000') {
                $codBd = $cod;
                break;
            }
        }

        return ['ac' => $codAc, 'bd' => $codBd];
    }

    /**
     * @param array<string, mixed> $par
     * @param array{por_usuario: array<int, mixed>, por_codigo: array<string, mixed>} $mapaInscritos
     * @return array<string, mixed>
     */
    private static function resolverCeldaPareja(
        array $par,
        array $mesasRonda,
        array $mapaInscritos,
        bool $usarNumfvd
    ): array {
        $vacio = [
            'texto' => '—',
            'contrarios_codigos' => [],
            'contrarios_uids' => [],
            'contrarios_ids' => [],
            'mesa_texto' => '',
            'es_bye' => false,
            'sin_asignacion' => true,
            'enfrentamiento_repetido' => false,
            'enfrentamiento_mismo_club' => false,
        ];

        if ($mesasRonda === []) {
            return $vacio;
        }

        $miembros = $par['miembros'] ?? [];
        $codigoPropio = (string) ($par['codigo_equipo'] ?? '');

        foreach ($miembros as $uid) {
            $uid = (int) $uid;
            if ($uid > 0 && isset($mesasRonda['bye'][$uid])) {
                return [
                    'texto' => 'BYE',
                    'contrarios_codigos' => [],
                    'contrarios_uids' => [],
                    'contrarios_ids' => [],
                    'mesa_texto' => 'BYE',
                    'es_bye' => true,
                    'sin_asignacion' => false,
                    'enfrentamiento_repetido' => false,
                    'enfrentamiento_mismo_club' => false,
                ];
            }
        }

        $filaJugador = null;
        $mesaNum = 0;
        $jugadoresMesa = [];
        foreach ($miembros as $uid) {
            $uid = (int) $uid;
            if ($uid <= 0) {
                continue;
            }
            foreach ($mesasRonda['mesas'] ?? [] as $numMesa => $lista) {
                foreach ($lista as $j) {
                    if ((int) ($j['id_usuario'] ?? 0) === $uid) {
                        $filaJugador = $j;
                        $mesaNum = (int) $numMesa;
                        $jugadoresMesa = $lista;
                        break 2;
                    }
                }
            }
            if ($filaJugador !== null) {
                break;
            }
        }

        if ($filaJugador === null) {
            return $vacio;
        }

        $secuencia = (int) ($filaJugador['secuencia'] ?? 0);
        $letra = self::LETRAS[$secuencia] ?? '';
        $mesaTexto = $letra !== '' ? "{$mesaNum} - {$letra}" : (string) $mesaNum;

        $lados = self::codigosParejasEnMesa($jugadoresMesa, $mapaInscritos);
        $contrariosCodigos = [];
        foreach ([$lados['ac'], $lados['bd']] as $codRival) {
            if ($codRival !== '' && $codRival !== $codigoPropio) {
                $contrariosCodigos[] = $codRival;
            }
        }
        $contrariosCodigos = array_values(array_unique($contrariosCodigos));

        $contrariosUids = [];
        $contrariosIds = [];
        foreach ($contrariosCodigos as $codRival) {
            foreach ($mapaInscritos['por_codigo'][$codRival]['miembros'] ?? [] as $cuid) {
                $cuid = (int) $cuid;
                if ($cuid <= 0) {
                    continue;
                }
                $contrariosUids[] = $cuid;
                $contrariosIds[] = (int) ($mapaInscritos['por_usuario'][$cuid]['id_mostrar'] ?? $cuid);
            }
        }

        return [
            'texto' => ($contrariosCodigos !== [] ? 'vs ' . implode(', ', $contrariosCodigos) . "\n" : '') . $mesaTexto,
            'contrarios_codigos' => $contrariosCodigos,
            'contrarios_uids' => $contrariosUids,
            'contrarios_ids' => $contrariosIds,
            'mesa_texto' => $mesaTexto,
            'es_bye' => false,
            'sin_asignacion' => false,
            'enfrentamiento_repetido' => false,
            'enfrentamiento_mismo_club' => false,
        ];
    }
}
