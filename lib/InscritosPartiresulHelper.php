<?php
/**
 * Helper para validar y manejar la relación entre inscritos y partiresul
 */

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/InscritosHelper.php';
require_once __DIR__ . '/PartiresulEstatusSql.php';

class InscritosPartiresulHelper {
    
    /**
     * Verifica si existe un inscrito antes de insertar en partiresul
     * 
     * @param int $id_usuario ID del usuario
     * @param int $torneo_id ID del torneo
     * @return array|null Datos del inscrito o null si no existe
     */
    public static function verificarInscrito(int $id_usuario, int $torneo_id): ?array {
        $pdo = DB::pdo();
        
        $stmt = $pdo->prepare("
            SELECT * FROM inscritos 
            WHERE id_usuario = ? AND torneo_id = ?
        ");
        $stmt->execute([$id_usuario, $torneo_id]);
        
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    
    /**
     * Verifica si el inscrito puede jugar partidas (estatus válido)
     * 
     * @param int $id_usuario ID del usuario
     * @param int $torneo_id ID del torneo
     * @return bool True si puede jugar, False si no
     */
    public static function puedeJugar(int $id_usuario, int $torneo_id): bool {
        $inscrito = self::verificarInscrito($id_usuario, $torneo_id);
        
        if (!$inscrito) {
            return false;
        }
        
        // Estatus válido para partidas: confirmado
        $estatus_validos = [1, 2];
        
        return in_array((int)$inscrito['estatus'], $estatus_validos);
    }
    
    /**
     * Obtiene estadísticas de un inscrito desde partiresul (procedimiento mesa a mesa).
     *
     * Prioridad por mesa: forfait → tarjeta grave (3/4) → sanción de puntos → comparación resultado1 vs resultado2.
     * BYE (mesa=0): siempre cuenta como ganada. Chancletas/zapatos solo si ganó la partida.
     * Tarjeta en inscritos: valor de la partida más reciente con tarjeta (no suma).
     *
     * @param int $id_usuario ID del usuario
     * @param int $torneo_id ID del torneo
     * @return array Estadísticas calculadas
     */
    public static function obtenerEstadisticas(int $id_usuario, int $torneo_id): array {
        $pdo = DB::pdo();
        $whereReg = PartiresulEstatusSql::whereRegistradoUno();

        $stmt = $pdo->prepare("
            SELECT DISTINCT partida, mesa
            FROM partiresul
            WHERE id_torneo = ? AND id_usuario = ? AND {$whereReg}
            ORDER BY partida, mesa
        ");
        $stmt->execute([$torneo_id, $id_usuario]);
        $mesasJugador = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totalGanados = 0;
        $totalPerdidos = 0;
        $totalEfectividad = 0;
        $totalPuntos = 0;
        $totalSancion = 0;
        $totalChancletas = 0;
        $totalZapatos = 0;
        $ultimaTarjeta = 0;
        $fechaUltimaTarjeta = null;

        foreach ($mesasJugador as $mesaInfo) {
            $partida = (int) ($mesaInfo['partida'] ?? 0);
            $mesa = (int) ($mesaInfo['mesa'] ?? 0);

            if ($mesa === 0) {
                $stmtBye = $pdo->prepare("
                    SELECT resultado1, resultado2, efectividad, sancion
                    FROM partiresul
                    WHERE id_torneo = ? AND id_usuario = ? AND partida = ? AND mesa = 0 AND {$whereReg}
                    LIMIT 1
                ");
                $stmtBye->execute([$torneo_id, $id_usuario, $partida]);
                $rowBye = $stmtBye->fetch(PDO::FETCH_ASSOC);
                if ($rowBye) {
                    $totalGanados++;
                    $totalEfectividad += (int) ($rowBye['efectividad'] ?? 0);
                    $totalPuntos += (int) ($rowBye['resultado1'] ?? 0);
                    $totalSancion += (int) ($rowBye['sancion'] ?? 0);
                }
                continue;
            }

            $stmtMesa = $pdo->prepare("
                SELECT *
                FROM partiresul
                WHERE id_torneo = ? AND partida = ? AND mesa = ? AND {$whereReg}
                ORDER BY secuencia
            ");
            $stmtMesa->execute([$torneo_id, $partida, $mesa]);
            $jugadoresMesa = $stmtMesa->fetchAll(PDO::FETCH_ASSOC);

            $jugadorActual = null;
            foreach ($jugadoresMesa as $jugador) {
                if ((int) ($jugador['id_usuario'] ?? 0) === $id_usuario) {
                    $jugadorActual = $jugador;
                    break;
                }
            }
            if ($jugadorActual === null) {
                continue;
            }

            $gano = self::determinarGanoEnMesa($jugadorActual, $jugadoresMesa);

            if ($gano) {
                $totalGanados++;
            } else {
                $totalPerdidos++;
            }

            $totalEfectividad += (int) ($jugadorActual['efectividad'] ?? 0);
            $totalPuntos += (int) ($jugadorActual['resultado1'] ?? 0);
            $totalSancion += (int) ($jugadorActual['sancion'] ?? 0);

            if ($gano) {
                $totalChancletas += (int) ($jugadorActual['chancleta'] ?? 0);
                $totalZapatos += (int) ($jugadorActual['zapato'] ?? 0);
            }

            $tarjeta = (int) ($jugadorActual['tarjeta'] ?? 0);
            $fechaPartida = $jugadorActual['fecha_partida'] ?? null;
            if ($tarjeta > 0 && ($fechaUltimaTarjeta === null || $fechaPartida > $fechaUltimaTarjeta)) {
                $ultimaTarjeta = $tarjeta;
                $fechaUltimaTarjeta = $fechaPartida;
            }
        }

        return [
            'ganados' => $totalGanados,
            'perdidos' => $totalPerdidos,
            'efectividad' => $totalEfectividad,
            'puntos' => $totalPuntos,
            'sancion' => $totalSancion,
            'chancletas' => $totalChancletas,
            'zapatos' => $totalZapatos,
            'tarjeta' => $ultimaTarjeta,
            'total_partidas' => $totalGanados + $totalPerdidos,
        ];
    }

    /**
     * Determina si el jugador ganó la partida en su mesa según el procedimiento establecido.
     *
     * @param array<string, mixed> $jugadorActual
     * @param array<int, array<string, mixed>> $jugadoresMesa
     */
    public static function determinarGanoEnMesa(array $jugadorActual, array $jugadoresMesa): bool {
        $hayForfaitMesa = false;
        $hayTarjetaGraveMesa = false;

        foreach ($jugadoresMesa as $jugador) {
            if ((int) ($jugador['ff'] ?? 0) === 1) {
                $hayForfaitMesa = true;
            }
            $t = (int) ($jugador['tarjeta'] ?? 0);
            if ($t === 3 || $t === 4) {
                $hayTarjetaGraveMesa = true;
            }
        }

        $ff = (int) ($jugadorActual['ff'] ?? 0);
        $tarjeta = (int) ($jugadorActual['tarjeta'] ?? 0);
        $resultado1 = (int) ($jugadorActual['resultado1'] ?? 0);
        $resultado2 = (int) ($jugadorActual['resultado2'] ?? 0);
        $sancion = (int) ($jugadorActual['sancion'] ?? 0);

        if ($hayForfaitMesa) {
            return $ff === 0;
        }
        if ($hayTarjetaGraveMesa) {
            return !($tarjeta === 3 || $tarjeta === 4);
        }
        if ($sancion > 0) {
            return max(0, $resultado1 - $sancion) > $resultado2;
        }

        return $resultado1 > $resultado2;
    }

    /**
     * Recalcula estadísticas de todos los inscritos activos del torneo desde partiresul.
     */
    public static function actualizarEstadisticasTorneo(int $torneo_id): void {
        $pdo = DB::pdo();
        $stmt = $pdo->prepare('SELECT id_usuario FROM inscritos WHERE torneo_id = ? AND estatus != 4');
        $stmt->execute([$torneo_id]);
        $inscritos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($inscritos as $inscrito) {
            $idUsuario = (int) ($inscrito['id_usuario'] ?? 0);
            if ($idUsuario > 0) {
                self::actualizarEstadisticas($idUsuario, $torneo_id);
            }
        }

        self::zerificarInscritosSinPartidas($torneo_id);
    }

    /**
     * Pone a cero inscritos del torneo sin ninguna partida registrada en partiresul.
     */
    public static function zerificarInscritosSinPartidas(int $torneo_id): void {
        $pdo = DB::pdo();
        $whereReg = PartiresulEstatusSql::whereRegistradoUno();
        $pdo->prepare("
            UPDATE inscritos i
            LEFT JOIN (
                SELECT DISTINCT id_usuario, id_torneo
                FROM partiresul
                WHERE id_torneo = ? AND {$whereReg}
            ) has_data ON i.id_usuario = has_data.id_usuario AND i.torneo_id = has_data.id_torneo
            SET i.ganados = 0, i.perdidos = 0, i.efectividad = 0, i.puntos = 0,
                i.sancion = 0, i.chancletas = 0, i.zapatos = 0, i.tarjeta = 0
            WHERE i.torneo_id = ? AND has_data.id_usuario IS NULL
        ")->execute([$torneo_id, $torneo_id]);
    }
    
    /**
     * Actualiza las estadísticas de un inscrito desde partiresul
     * 
     * @param int $id_usuario ID del usuario
     * @param int $torneo_id ID del torneo
     * @return bool True si se actualizó, False si no existe el inscrito
     */
    public static function actualizarEstadisticas(int $id_usuario, int $torneo_id): bool {
        $inscrito = self::verificarInscrito($id_usuario, $torneo_id);
        
        if (!$inscrito) {
            return false;
        }
        
        $estadisticas = self::obtenerEstadisticas($id_usuario, $torneo_id);
        
        $pdo = DB::pdo();
        $stmt = $pdo->prepare("
            UPDATE inscritos
            SET ganados = ?,
                perdidos = ?,
                efectividad = ?,
                puntos = ?,
                sancion = ?,
                chancletas = ?,
                zapatos = ?,
                tarjeta = ?
            WHERE id_usuario = ? AND torneo_id = ?
        ");
        
        return $stmt->execute([
            $estadisticas['ganados'],
            $estadisticas['perdidos'],
            $estadisticas['efectividad'],
            $estadisticas['puntos'],
            $estadisticas['sancion'],
            $estadisticas['chancletas'],
            $estadisticas['zapatos'],
            $estadisticas['tarjeta'],
            $id_usuario,
            $torneo_id
        ]);
    }
    
    /**
     * Valida que se puede insertar una partida en partiresul
     * 
     * @param int $id_usuario ID del usuario
     * @param int $torneo_id ID del torneo
     * @return array ['valid' => bool, 'message' => string]
     */
    public static function validarInsercionPartida(int $id_usuario, int $torneo_id): array {
        $inscrito = self::verificarInscrito($id_usuario, $torneo_id);
        
        if (!$inscrito) {
            return [
                'valid' => false,
                'message' => 'El usuario no está inscrito en este torneo'
            ];
        }
        
        if (!self::puedeJugar($id_usuario, $torneo_id)) {
            $estatus_texto = InscritosHelper::getEstatusTexto((int)$inscrito['estatus']);
            return [
                'valid' => false,
                'message' => "El inscrito tiene estatus '{$estatus_texto}' y no puede jugar partidas"
            ];
        }
        
        return [
            'valid' => true,
            'message' => 'Validación exitosa',
            'inscrito' => $inscrito
        ];
    }
    
    /**
     * Obtiene inscrito con estadísticas desde partiresul
     * 
     * @param int $id_usuario ID del usuario
     * @param int $torneo_id ID del torneo
     * @return array|null Datos del inscrito con estadísticas o null
     */
    public static function obtenerInscritoConEstadisticas(int $id_usuario, int $torneo_id): ?array {
        $inscrito = self::verificarInscrito($id_usuario, $torneo_id);
        
        if (!$inscrito) {
            return null;
        }
        
        $estadisticas = self::obtenerEstadisticas($id_usuario, $torneo_id);
        
        return array_merge($inscrito, $estadisticas);
    }
    
    /**
     * Obtiene clasificación de un torneo
     * 
     * @param int $torneo_id ID del torneo
     * @param int $limit Límite de resultados
     * @return array Lista de inscritos ordenados por ranking
     */
    public static function obtenerClasificacion(int $torneo_id, int $limit = 0): array {
        $pdo = DB::pdo();
        $wFfUnoP = PartiresulEstatusSql::whereFfUno('p');

        $sql = "
            SELECT 
                i.*,
                MAX(c.nombre) AS club_nombre,
                COUNT(DISTINCT p.id) as total_partidas,
                COUNT(DISTINCT CASE WHEN {$wFfUnoP} THEN p.id END) as total_forfaits
            FROM inscritos i
            LEFT JOIN clubes c ON i.id_club = c.id
            LEFT JOIN partiresul p ON i.id_usuario = p.id_usuario AND i.torneo_id = p.id_torneo
            WHERE i.torneo_id = ?
              AND i.estatus = 'confirmado'
            GROUP BY i.id
            ORDER BY i.ptosrnk DESC, i.efectividad DESC, i.ganados DESC
        ";
        
        if ($limit > 0) {
            $sql .= " LIMIT " . (int)$limit;
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$torneo_id]);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

