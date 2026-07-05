<?php
/**
 * Helper para gestión de clubes
 * Relación: clubes.admin_club_id = usuarios.id (admin_club)
 */

if (!defined('APP_BOOTSTRAPPED')) { 
    require_once __DIR__ . '/../config/bootstrap.php'; 
}
require_once __DIR__ . '/../config/db.php';

class ClubHelper {
    private static ?bool $hasCodOrgColumn = null;

    /** @var string|null|false null = sin resolver; string = columna FK; false = ninguna */
    private static $clubOrganizacionFkColumn = null;

    private static ?bool $usuariosHasClubId = null;

    private static ?bool $clubesHasEntidad = null;

    private static function clubesHasEntidadColumn(PDO $pdo): bool
    {
        if (self::$clubesHasEntidad !== null) {
            return self::$clubesHasEntidad;
        }
        try {
            self::$clubesHasEntidad = (bool) $pdo->query("SHOW COLUMNS FROM clubes LIKE 'entidad'")->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            self::$clubesHasEntidad = false;
        }

        return self::$clubesHasEntidad;
    }

    private static function usuariosHasClubIdColumn(PDO $pdo): bool
    {
        if (self::$usuariosHasClubId !== null) {
            return self::$usuariosHasClubId;
        }
        try {
            self::$usuariosHasClubId = (bool) $pdo->query("SHOW COLUMNS FROM usuarios LIKE 'club_id'")->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            self::$usuariosHasClubId = false;
        }

        return self::$usuariosHasClubId;
    }

    /**
     * Fragmento WHERE (alias u) + parámetros: afiliados de un club.
     * Con columna club_id: prioriza u.club_id; u.entidad solo si club_id está vacío (legacy).
     *
     * @param array<string, mixed> $club Fila de clubes
     * @return array{0: string, 1: list<int>}
     */
    public static function afiliadosMatchSqlAndParams(PDO $pdo, array $club, int $clubPk = 0): array
    {
        if ($clubPk <= 0) {
            $clubPk = (int) ($club['id'] ?? 0);
        }
        if ($clubPk <= 0) {
            return ['1=0', []];
        }

        if (self::usuariosHasClubIdColumn($pdo)) {
            return [
                '(u.club_id = ? OR (COALESCE(NULLIF(u.club_id, 0), 0) = 0 AND u.entidad = ?))',
                [$clubPk, $clubPk],
            ];
        }

        return ['u.entidad = ?', [$clubPk]];
    }

    /**
     * Id de club efectivo del afiliado (club_id; si no hay, entidad legacy).
     *
     * @param array<string, mixed> $row Fila usuarios o mapRow parcial
     */
    public static function resolveAfiliadoClubId(array $row): int
    {
        $clubId = (int) ($row['club_id'] ?? 0);
        if ($clubId > 0) {
            return $clubId;
        }

        return (int) ($row['entidad'] ?? 0);
    }

    /**
     * Carga un usuario si pertenece al club (misma regla que el listado de afiliados).
     *
     * @param array<string, mixed> $club Fila de clubes
     * @return array<string, mixed>|null
     */
    public static function fetchAfiliadoInClub(
        PDO $pdo,
        array $club,
        int $clubPk,
        int $userId,
        ?string $roleFilter = null
    ): ?array {
        if ($clubPk <= 0 || $userId <= 0) {
            return null;
        }

        [$scopeSql, $scopeParams] = self::afiliadosMatchSqlAndParams($pdo, $club, $clubPk);
        $roleSql = $roleFilter !== null && $roleFilter !== '' ? ' AND u.role = ?' : '';
        $params = array_merge([$userId], $scopeParams);
        if ($roleFilter !== null && $roleFilter !== '') {
            $params[] = $roleFilter;
        }

        try {
            $stmt = $pdo->prepare("SELECT u.* FROM usuarios u WHERE u.id = ? AND ({$scopeSql}){$roleSql} LIMIT 1");
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return is_array($row) && $row !== [] ? $row : null;
        } catch (Throwable $e) {
            error_log('ClubHelper::fetchAfiliadoInClub: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * @param array<string, mixed> $club Fila de clubes
     */
    public static function afiliadoBelongsToClub(PDO $pdo, array $club, int $clubPk, int $userId): bool
    {
        return self::fetchAfiliadoInClub($pdo, $club, $clubPk, $userId) !== null;
    }

    /**
     * Condición ON para JOIN usuarios ↔ clubes.
     */
    public static function sqlJoinUsuariosAfiliadosOnClub(PDO $pdo, string $clubAlias = 'c'): string
    {
        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $clubAlias)) {
            $clubAlias = 'c';
        }

        if (self::usuariosHasClubIdColumn($pdo)) {
            return "((COALESCE(NULLIF(u.club_id, 0), 0) > 0 AND u.club_id = {$clubAlias}.id) OR (COALESCE(NULLIF(u.club_id, 0), 0) = 0 AND u.entidad = {$clubAlias}.id))";
        }

        return "u.entidad = {$clubAlias}.id";
    }

    /**
     * Columna FK hacia organización en `clubes` (`cod_org` o `organizacion_id`), o null si no existe.
     */
    public static function clubOrganizacionFkColumn(): ?string
    {
        if (self::$clubOrganizacionFkColumn !== null) {
            return self::$clubOrganizacionFkColumn === false ? null : self::$clubOrganizacionFkColumn;
        }
        try {
            $pdo = DB::pdo();
            if ((bool) $pdo->query("SHOW COLUMNS FROM clubes LIKE 'cod_org'")->fetch(PDO::FETCH_ASSOC)) {
                self::$clubOrganizacionFkColumn = 'cod_org';
            } elseif ((bool) $pdo->query("SHOW COLUMNS FROM clubes LIKE 'organizacion_id'")->fetch(PDO::FETCH_ASSOC)) {
                self::$clubOrganizacionFkColumn = 'organizacion_id';
            } else {
                self::$clubOrganizacionFkColumn = false;
            }
        } catch (Throwable $e) {
            self::$clubOrganizacionFkColumn = false;
        }
        return self::$clubOrganizacionFkColumn === false ? null : self::$clubOrganizacionFkColumn;
    }

    private static function hasCodOrg(): bool
    {
        if (self::$hasCodOrgColumn !== null) {
            return self::$hasCodOrgColumn;
        }
        try {
            self::$hasCodOrgColumn = (bool)DB::pdo()->query("SHOW COLUMNS FROM organizaciones LIKE 'cod_org'")->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            self::$hasCodOrgColumn = false;
        }
        return self::$hasCodOrgColumn;
    }
    
    /**
     * IDs de clubes bajo el alcance de una federación (código canónico vía OrganizacionDashboardStats).
     * Uso: listados, filtros, permisos por organización. No sustituye a cargar un club por PK.
     *
     * @param int $organizacion_id Preferir siempre la PK `organizaciones.id`. Si no hay fila, y existe `cod_org`,
     *                             se intenta una segunda búsqueda solo por `cod_org` (nunca `id = ? OR cod_org = ?`
     *                             con el mismo parámetro: colisión cuando el código federación coincide con la PK de otra org).
     * @return int[] IDs primarios en `clubes.id` (no son valores de cod_org del club)
     */
    public static function getClubesByOrganizacionId(int $organizacion_id): array {
        if ($organizacion_id <= 0) {
            return [];
        }
        try {
            $pdo = DB::pdo();
            $hasCod = self::hasCodOrg();
            $stmt = $pdo->prepare('SELECT * FROM organizaciones WHERE id = ? AND estatus = 1 LIMIT 1');
            $stmt->execute([$organizacion_id]);
            $org = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$org && $hasCod) {
                $stmt = $pdo->prepare('SELECT * FROM organizaciones WHERE cod_org = ? AND estatus = 1 ORDER BY id ASC LIMIT 1');
                $stmt->execute([$organizacion_id]);
                $org = $stmt->fetch(PDO::FETCH_ASSOC);
            }
            if (!$org) {
                return [];
            }
            require_once __DIR__ . '/OrganizacionDashboardStats.php';

            return OrganizacionDashboardStats::clubIdsForOrganizacion($pdo, $org, $hasCod);
        } catch (Exception $e) {
            error_log("ClubHelper::getClubesByOrganizacionId error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * IDs de clubes gestionados por el admin (lista de PKs `clubes.id`).
     * Para edición/detalle de un club concreto desde UI, seguir usando siempre ese id; no mapear a cod_org.
     *
     * @param int $admin_club_user_id ID del usuario admin_club (usuarios.id)
     * @return int[] Lista de `clubes.id`
     */
    public static function getClubesByAdminClubId(int $admin_club_user_id): array {
        try {
            $pdo = DB::pdo();
            $stmt = $pdo->prepare("SELECT id FROM organizaciones WHERE admin_user_id = ? AND estatus = 1 LIMIT 1");
            $stmt->execute([$admin_club_user_id]);
            $org_id = $stmt->fetchColumn();
            if ($org_id) {
                return self::getClubesByOrganizacionId((int)$org_id);
            }
            // Legacy: sin organización, por admin_club_id directo en clubes
            $stmt = $pdo->prepare("SELECT id FROM clubes WHERE admin_club_id = ? AND estatus = 1");
            $stmt->execute([$admin_club_user_id]);
            $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            return array_values(array_map('intval', $ids ?: []));
        } catch (Exception $e) {
            error_log("ClubHelper::getClubesByAdminClubId error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Obtiene todos los clubes que gestiona un admin_club (por organización o admin_club_id)
     * La tabla clubes_asociados ya no se usa; se usa cod_org en clubes.
     *
     * @param int $club_id Club asignado al admin (usuarios.club_id) - para compatibilidad
     * @return array Lista de IDs de clubes
     */
    public static function getClubesSupervised(int $club_id): array {
        try {
            $pdo = DB::pdo();
            $admin_user_id = null;
            $stmt = $pdo->prepare("SELECT admin_club_id FROM clubes WHERE id = ?");
            $stmt->execute([$club_id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && !empty($row['admin_club_id'])) {
                $admin_user_id = (int)$row['admin_club_id'];
            } else {
                $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE club_id = ? AND role = 'admin_club' LIMIT 1");
                $stmt->execute([$club_id]);
                $admin_user_id = (int)$stmt->fetchColumn();
            }
            if ($admin_user_id > 0) {
                return self::getClubesByAdminClubId($admin_user_id);
            }
            return [$club_id];
        } catch (Exception $e) {
            error_log("ClubHelper::getClubesSupervised error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Obtiene los clubes con sus datos completos
     * 
     * @param int $club_id Club principal
     * @return array Lista de clubes con datos
     */
    public static function getClubesSupervisedWithData(int $club_id): array {
        $club_ids = self::getClubesSupervised($club_id);
        
        if (empty($club_ids)) {
            return [];
        }
        
        $placeholders = implode(',', array_fill(0, count($club_ids), '?'));
        
        try {
            $stmt = DB::pdo()->prepare("
                SELECT id, nombre, delegado, telefono, estatus, entidad,
                       CASE WHEN id = ? THEN 1 ELSE 0 END as es_principal
                FROM clubes 
                WHERE id IN ($placeholders) AND estatus = 1
                ORDER BY es_principal DESC, nombre ASC
            ");
            $params = array_merge([$club_id], $club_ids);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("ClubHelper::getClubesSupervisedWithData error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Verifica si un club es gestionado por un admin_club (admin organización)
     * Por organización: clubes.cod_org = código canónico de la federación del admin; o legacy admin_club_id.
     *
     * @param int $admin_club_user_id ID del usuario admin_club
     * @param int $club_id Club a verificar
     * @return bool
     */
    public static function isClubManagedByAdmin(int $admin_club_user_id, int $club_id): bool {
        if (class_exists('Auth', false) && Auth::isAdminGeneral()) {
            return Auth::canManageClub($club_id);
        }
        try {
            $pdo = DB::pdo();
            $club_fed = 0;
            try {
                $stmt = $pdo->prepare("SELECT COALESCE(NULLIF(cod_org, 0), NULLIF(entidad, 0)) FROM clubes WHERE id = ? LIMIT 1");
                $stmt->execute([$club_id]);
                $club_fed = (int) $stmt->fetchColumn();
            } catch (Throwable $e) {
                $stmt = $pdo->prepare("SELECT cod_org FROM clubes WHERE id = ? LIMIT 1");
                $stmt->execute([$club_id]);
                $club_fed = (int) $stmt->fetchColumn();
            }
            if ($club_fed > 0) {
                $stmt = $pdo->prepare("
                    SELECT 1 FROM organizaciones o
                    WHERE o.admin_user_id = ? AND o.estatus = 1
                      AND COALESCE(NULLIF(o.cod_org, 0), NULLIF(o.entidad, 0)) = ?
                    LIMIT 1
                ");
                $stmt->execute([$admin_club_user_id, $club_fed]);
                if ($stmt->fetch()) {
                    return true;
                }
            }
            $stmt = $pdo->prepare("SELECT 1 FROM clubes WHERE id = ? AND admin_club_id = ?");
            $stmt->execute([$club_id, $admin_club_user_id]);
            return (bool)$stmt->fetch();
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Verifica si un club está bajo supervisión (compatibilidad)
     * 
     * @param int $club_principal_id Club del admin (usuarios.club_id)
     * @param int $club_id Club a verificar
     * @return bool
     */
    public static function isClubSupervised(int $club_principal_id, int $club_id): bool {
        $clubes = self::getClubesSupervised($club_principal_id);
        return in_array($club_id, $clubes);
    }
    
    /**
     * Asociar club ya no se usa (tabla clubes_asociados eliminada).
     * Los clubes se agrupan por cod_org en clubes.
     */
    public static function asociarClub(int $club_principal_id, int $club_asociado_id): bool {
        return false;
    }

    /**
     * Desasociar club ya no se usa (tabla clubes_asociados eliminada).
     */
    public static function desasociarClub(int $club_principal_id, int $club_asociado_id): bool {
        return false;
    }

    /**
     * Clubes de la misma organización (excluyendo el dado).
     * Sustituye la antigua "disponibles para asociar" sin usar clubes_asociados.
     */
    public static function getClubesDisponibles(int $club_principal_id): array {
        try {
            $stmt = DB::pdo()->prepare("
                SELECT c.id, c.nombre, c.delegado
                FROM clubes c
                INNER JOIN clubes c2 ON c.cod_org = c2.cod_org AND c2.id = ?
                WHERE c.id != ? AND c.estatus = 1 AND c.cod_org IS NOT NULL
                ORDER BY c.nombre ASC
            ");
            $stmt->execute([$club_principal_id, $club_principal_id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("ClubHelper::getClubesDisponibles error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Alcance de clubes de la organización que gestiona un torneo.
     *
     * @return array{org_id: int|null, club_ids: int[], clubes: list<array{id: int, nombre: string}>}
     */
    public static function getTorneoOrganizacionClubesScope(int $torneo_id): array
    {
        if ($torneo_id <= 0) {
            return ['org_id' => null, 'club_ids' => [], 'clubes' => []];
        }
        if (!class_exists('Auth', false)) {
            require_once __DIR__ . '/../config/auth.php';
        }
        $org_id = Auth::getTournamentOrganizacionId($torneo_id);
        if ($org_id === null || $org_id <= 0) {
            return ['org_id' => null, 'club_ids' => [], 'clubes' => []];
        }
        $club_ids = self::getClubesByOrganizacionId($org_id);
        if ($club_ids === []) {
            return ['org_id' => $org_id, 'club_ids' => [], 'clubes' => []];
        }
        try {
            $placeholders = implode(',', array_fill(0, count($club_ids), '?'));
            $stmt = DB::pdo()->prepare("
                SELECT id, nombre
                FROM clubes
                WHERE id IN ({$placeholders}) AND estatus = 1
                ORDER BY nombre ASC
            ");
            $stmt->execute($club_ids);
            $clubes = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            return [
                'org_id' => $org_id,
                'club_ids' => $club_ids,
                'clubes' => array_map(static function (array $row): array {
                    return [
                        'id' => (int) ($row['id'] ?? 0),
                        'nombre' => (string) ($row['nombre'] ?? ''),
                    ];
                }, $clubes),
            ];
        } catch (Exception $e) {
            error_log('ClubHelper::getTorneoOrganizacionClubesScope error: ' . $e->getMessage());

            return ['org_id' => $org_id, 'club_ids' => $club_ids, 'clubes' => []];
        }
    }

    public static function clubPerteneceTorneoOrganizacion(int $torneo_id, int $club_id): bool
    {
        if ($torneo_id <= 0 || $club_id <= 0) {
            return false;
        }
        $scope = self::getTorneoOrganizacionClubesScope($torneo_id);

        return in_array($club_id, $scope['club_ids'], true);
    }

    /**
     * Club de inscripción en torneo de asociación.
     * Prioridad: club elegido → club del jugador (si pertenece a la org) → club del operador en org → club default de la asociación activa.
     */
    public static function resolverClubInscripcionTorneo(
        int $torneo_id,
        ?int $clubExplicito = null,
        ?int $jugadorClubId = null,
        ?int $actorClubId = null
    ): ?int {
        $scope = self::getTorneoOrganizacionClubesScope($torneo_id);
        $ids = $scope['club_ids'];
        $enAlcance = static function (?int $cid) use ($ids): bool {
            return $cid !== null && $cid > 0 && ($ids === [] || in_array((int) $cid, $ids, true));
        };
        if ($enAlcance($clubExplicito)) {
            return (int) $clubExplicito;
        }
        if ($enAlcance($jugadorClubId)) {
            return (int) $jugadorClubId;
        }
        if ($enAlcance($actorClubId)) {
            return (int) $actorClubId;
        }
        if ($ids !== []) {
            $clubes = $scope['clubes'];
            if ($clubes !== []) {
                return (int) ($clubes[0]['id'] ?? $ids[0]);
            }

            return (int) $ids[0];
        }
        if ($clubExplicito !== null && $clubExplicito > 0) {
            return $clubExplicito;
        }
        if ($jugadorClubId !== null && $jugadorClubId > 0) {
            return $jugadorClubId;
        }

        return ($actorClubId !== null && $actorClubId > 0) ? $actorClubId : null;
    }

    /**
     * Código de entidad (asociación) del torneo: COALESCE(tournaments.entidad, organizaciones.entidad).
     */
    public static function resolveEntidadAsociacionTorneo(PDO $pdo, int $torneoId): int
    {
        if ($torneoId <= 0) {
            return 0;
        }
        try {
            $hasCodOrg = (bool) $pdo->query("SHOW COLUMNS FROM organizaciones LIKE 'cod_org'")->fetch(PDO::FETCH_ASSOC);
            if ($hasCodOrg) {
                $orgJoin = 'LEFT JOIN organizaciones o ON o.id = (
                    SELECT o2.id FROM organizaciones o2
                    WHERE o2.id = t.club_responsable OR o2.cod_org = t.club_responsable
                    ORDER BY (o2.id = t.club_responsable) DESC, o2.id ASC
                    LIMIT 1
                )';
            } else {
                $orgJoin = 'LEFT JOIN organizaciones o ON o.id = t.club_responsable';
            }
            $stmt = $pdo->prepare(
                "SELECT COALESCE(NULLIF(t.entidad, 0), NULLIF(o.entidad, 0), 0) AS entidad_torneo
                 FROM tournaments t {$orgJoin} WHERE t.id = ? LIMIT 1"
            );
            $stmt->execute([$torneoId]);
            $val = (int) ($stmt->fetchColumn() ?: 0);

            return $val > 0 ? $val : 0;
        } catch (Throwable $e) {
            error_log('ClubHelper::resolveEntidadAsociacionTorneo: ' . $e->getMessage());

            return 0;
        }
    }

    /**
     * Condición WHERE: usuarios activos de la entidad (asociación).
     *
     * @return array{0: string, 1: list<int>}
     */
    public static function sqlWhereUsuarioEntidadAsociacion(int $entidadId, string $aliasU = 'u'): array
    {
        if ($entidadId <= 0) {
            return ['1=0', []];
        }
        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $aliasU)) {
            $aliasU = 'u';
        }

        return ["{$aliasU}.entidad = ?", [$entidadId]];
    }

    /**
     * Nombre legible del código de entidad (tabla entidad).
     */
    public static function resolveEntidadNombre(PDO $pdo, int $entidadId): string
    {
        if ($entidadId <= 0) {
            return '';
        }
        try {
            require_once __DIR__ . '/HomologacionEntidadesService.php';
            $cols = HomologacionEntidadesService::entidadColumns($pdo);
            $stmt = $pdo->prepare(
                'SELECT ' . $cols['name'] . ' FROM entidad WHERE ' . $cols['code'] . ' = ? LIMIT 1'
            );
            $stmt->execute([$entidadId]);

            return trim((string) ($stmt->fetchColumn() ?: ''));
        } catch (Throwable $e) {
            try {
                $stmt = $pdo->prepare('SELECT nombre FROM entidad WHERE id = ? LIMIT 1');
                $stmt->execute([$entidadId]);

                return trim((string) ($stmt->fetchColumn() ?: ''));
            } catch (Throwable $ignored) {
                error_log('ClubHelper::resolveEntidadNombre: ' . $e->getMessage());

                return '';
            }
        }
    }

    /**
     * LEFT JOIN clubes del afiliado (club_id o legacy entidad = club.id).
     */
    public static function sqlJoinClubAfiliadoUsuario(PDO $pdo, string $aliasU = 'u', string $aliasC = 'c'): string
    {
        foreach ([$aliasU, $aliasC] as $alias) {
            if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $alias)) {
                throw new InvalidArgumentException('Alias SQL inválido');
            }
        }
        $on = self::sqlJoinUsuariosAfiliadosOnClub($pdo, $aliasC);

        return "LEFT JOIN clubes {$aliasC} ON {$on} AND {$aliasC}.estatus = 1";
    }

    /**
     * LEFT JOIN entidad por código territorial en usuarios.entidad.
     */
    public static function sqlJoinEntidadUsuarioCodigo(PDO $pdo, string $aliasU = 'u', string $aliasE = 'e'): string
    {
        foreach ([$aliasU, $aliasE] as $alias) {
            if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $alias)) {
                throw new InvalidArgumentException('Alias SQL inválido');
            }
        }
        try {
            require_once __DIR__ . '/HomologacionEntidadesService.php';
            $cols = HomologacionEntidadesService::entidadColumns($pdo);
            $codeCol = $cols['code'];
            if ($codeCol === 'id') {
                return "LEFT JOIN entidad {$aliasE} ON {$aliasE}.id = {$aliasU}.entidad";
            }

            return "LEFT JOIN entidad {$aliasE} ON {$aliasE}.{$codeCol} = {$aliasU}.entidad";
        } catch (Throwable $e) {
            return "LEFT JOIN entidad {$aliasE} ON {$aliasE}.id = {$aliasU}.entidad";
        }
    }

    /**
     * El club unido al usuario solo cuenta si coincide con su entidad territorial
     * (evita colisión numérica club.id vs entidad.id, p. ej. club_id=4 Aragua con entidad=4 Miranda).
     */
    public static function sqlCondClubAfiliadoCoherente(PDO $pdo, string $aliasU = 'u', string $aliasC = 'c'): string
    {
        foreach ([$aliasU, $aliasC] as $alias) {
            if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $alias)) {
                throw new InvalidArgumentException('Alias SQL inválido');
            }
        }
        if (! self::clubesHasEntidadColumn($pdo)) {
            return "{$aliasC}.id IS NOT NULL";
        }
        if (self::usuariosHasClubIdColumn($pdo)) {
            return "({$aliasC}.id IS NOT NULL AND ("
                . "(COALESCE(NULLIF({$aliasU}.club_id, 0), 0) > 0 AND {$aliasC}.entidad = {$aliasU}.entidad)"
                . " OR (COALESCE(NULLIF({$aliasU}.club_id, 0), 0) = 0 AND {$aliasC}.id = {$aliasU}.entidad)"
                . '))';
        }

        return "{$aliasC}.id IS NOT NULL";
    }

    /**
     * Id de club real del afiliado (no confundir con código de entidad territorial).
     */
    public static function sqlExprClubIdEfectivo(PDO $pdo, string $aliasU = 'u', string $aliasC = 'c'): string
    {
        foreach ([$aliasU, $aliasC] as $alias) {
            if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $alias)) {
                throw new InvalidArgumentException('Alias SQL inválido');
            }
        }
        $cond = self::sqlCondClubAfiliadoCoherente($pdo, $aliasU, $aliasC);
        if (self::usuariosHasClubIdColumn($pdo)) {
            return "CASE WHEN {$cond} AND COALESCE(NULLIF({$aliasU}.club_id, 0), 0) > 0 THEN {$aliasU}.club_id"
                . " WHEN {$cond} AND COALESCE(NULLIF({$aliasU}.club_id, 0), 0) = 0 THEN {$aliasC}.id"
                . ' ELSE NULL END';
        }

        return "CASE WHEN {$cond} THEN {$aliasC}.id ELSE NULL END";
    }

    /**
     * Nombre de club/asociación coherente con la entidad territorial del usuario.
     */
    public static function sqlExprEtiquetaClubAsociacionUsuario(PDO $pdo, string $aliasU = 'u', string $aliasC = 'c', string $aliasE = 'e'): string
    {
        foreach ([$aliasU, $aliasC, $aliasE] as $alias) {
            if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $alias)) {
                throw new InvalidArgumentException('Alias SQL inválido');
            }
        }
        $cond = self::sqlCondClubAfiliadoCoherente($pdo, $aliasU, $aliasC);

        return "COALESCE(CASE WHEN {$cond} THEN NULLIF(TRIM({$aliasC}.nombre), '') END, NULLIF(TRIM({$aliasE}.nombre), ''))";
    }

    /**
     * JOIN club/entidad + expresión de etiqueta asociación/club para listados de inscripción.
     *
     * @return array{join: string, join_club: string, join_entidad: string, club_id: string, etiqueta: string}
     */
    public static function sqlPartesEtiquetaAsociacionUsuario(PDO $pdo, string $aliasU = 'u', string $aliasC = 'c', string $aliasE = 'e'): array
    {
        foreach ([$aliasU, $aliasC, $aliasE] as $alias) {
            if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $alias)) {
                throw new InvalidArgumentException('Alias SQL inválido');
            }
        }
        $joinClub = self::sqlJoinClubAfiliadoUsuario($pdo, $aliasU, $aliasC);
        $joinEntidad = self::sqlJoinEntidadUsuarioCodigo($pdo, $aliasU, $aliasE);

        return [
            'join_club' => $joinClub,
            'join_entidad' => $joinEntidad,
            'join' => $joinClub . ' ' . $joinEntidad,
            'club_id' => self::sqlExprClubIdEfectivo($pdo, $aliasU, $aliasC),
            'etiqueta' => self::sqlExprEtiquetaClubAsociacionUsuario($pdo, $aliasU, $aliasC, $aliasE),
        ];
    }

    /**
     * Partes SQL para inscritos: club de inscripción (ci), club del usuario (cu) y entidad territorial.
     *
     * @return array{join: string, join_inscripcion: string, join_usuario: string, join_entidad: string, etiqueta: string}
     */
    public static function sqlPartesEtiquetaInscrito(PDO $pdo, string $aliasU = 'u', string $aliasI = 'i', string $aliasCi = 'ci', string $aliasCu = 'cu', string $aliasE = 'e'): array
    {
        foreach ([$aliasU, $aliasI, $aliasCi, $aliasCu, $aliasE] as $alias) {
            if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $alias)) {
                throw new InvalidArgumentException('Alias SQL inválido');
            }
        }
        $joinInscripcion = "LEFT JOIN clubes {$aliasCi} ON {$aliasCi}.id = {$aliasI}.id_club AND {$aliasCi}.estatus = 1";
        $joinUsuario = self::sqlJoinClubAfiliadoUsuario($pdo, $aliasU, $aliasCu);
        $joinEntidad = self::sqlJoinEntidadUsuarioCodigo($pdo, $aliasU, $aliasE);
        $condCu = self::sqlCondClubAfiliadoCoherente($pdo, $aliasU, $aliasCu);

        return [
            'join_inscripcion' => $joinInscripcion,
            'join_usuario' => $joinUsuario,
            'join_entidad' => $joinEntidad,
            'join' => $joinInscripcion . ' ' . $joinUsuario . ' ' . $joinEntidad,
            'etiqueta' => "COALESCE(NULLIF(TRIM({$aliasCi}.nombre), ''), CASE WHEN {$condCu} THEN NULLIF(TRIM({$aliasCu}.nombre), '') END, NULLIF(TRIM({$aliasE}.nombre), ''))",
        ];
    }

    /**
     * Añade club_id efectivo y club_nombre a una fila de usuarios.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function enrichUsuarioEtiquetaInscripcion(PDO $pdo, array $row): array
    {
        $userId = (int) ($row['id'] ?? 0);
        if ($userId <= 0) {
            return $row;
        }
        $partes = self::sqlPartesEtiquetaAsociacionUsuario($pdo);
        try {
            $stmt = $pdo->prepare("
                SELECT {$partes['club_id']} AS club_id_efectivo,
                       {$partes['etiqueta']} AS club_nombre,
                       u.entidad AS entidad_codigo,
                       e.nombre AS entidad_nombre
                FROM usuarios u
                {$partes['join_club']}
                {$partes['join_entidad']}
                WHERE u.id = ?
                LIMIT 1
            ");
            $stmt->execute([$userId]);
            $extra = $stmt->fetch(PDO::FETCH_ASSOC);
            if (! is_array($extra)) {
                return $row;
            }
            $clubEfectivo = (int) ($extra['club_id_efectivo'] ?? 0);
            if ($clubEfectivo > 0) {
                $row['club_id'] = $clubEfectivo;
            }
            $nombre = trim((string) ($extra['club_nombre'] ?? ''));
            if ($nombre !== '') {
                $row['club_nombre'] = $nombre;
            }
            if (! isset($row['entidad_codigo'])) {
                $row['entidad_codigo'] = (int) ($extra['entidad_codigo'] ?? $row['entidad'] ?? 0);
            }
            if (! empty($extra['entidad_nombre'])) {
                $row['entidad_nombre'] = trim((string) $extra['entidad_nombre']);
            }
        } catch (Throwable $e) {
            error_log('ClubHelper::enrichUsuarioEtiquetaInscripcion: ' . $e->getMessage());
        }

        return $row;
    }

    /**
     * Fila de organizaciones que gestiona un torneo (PK o cod_org en club_responsable).
     *
     * @return array<string, mixed>|null
     */
    public static function loadOrganizacionTorneo(PDO $pdo, int $torneoId): ?array
    {
        if ($torneoId <= 0) {
            return null;
        }
        if (! class_exists('Auth', false)) {
            require_once __DIR__ . '/../config/auth.php';
        }
        $orgRef = Auth::getTournamentOrganizacionId($torneoId);
        if ($orgRef === null || $orgRef <= 0) {
            return null;
        }
        try {
            $stmt = $pdo->prepare('SELECT * FROM organizaciones WHERE id = ? AND estatus = 1 LIMIT 1');
            $stmt->execute([$orgRef]);
            $org = $stmt->fetch(PDO::FETCH_ASSOC);
            if (! $org && self::hasCodOrg()) {
                $stmt = $pdo->prepare('SELECT * FROM organizaciones WHERE cod_org = ? AND estatus = 1 ORDER BY id ASC LIMIT 1');
                $stmt->execute([$orgRef]);
                $org = $stmt->fetch(PDO::FETCH_ASSOC);
            }

            return is_array($org) && $org !== [] ? $org : null;
        } catch (Throwable $e) {
            error_log('ClubHelper::loadOrganizacionTorneo: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * WHERE + params: usuarios activos pertenecientes a la federación de la organización.
     * Alineado con el conteo de afiliados del dashboard (club en alcance, cod_org o legacy entidad).
     *
     * @param array<string, mixed> $organizacion
     * @return array{0: string, 1: list<mixed>}
     */
    public static function sqlWhereUsuarioEnOrganizacion(PDO $pdo, array $organizacion, string $aliasU = 'u'): array
    {
        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $aliasU)) {
            $aliasU = 'u';
        }
        require_once __DIR__ . '/OrganizacionDashboardStats.php';
        [$clubWhere, $clubParams] = OrganizacionDashboardStats::clubScopeWhereForOrganizacion($pdo, $organizacion);
        $clubWhere = preg_replace('/\bc\./', 'c_org.', $clubWhere) ?? $clubWhere;

        if (OrganizacionDashboardStats::isOrganizacionParticular($organizacion)) {
            return [
                "EXISTS (SELECT 1 FROM clubes c_org WHERE c_org.id = {$aliasU}.club_id AND COALESCE(NULLIF({$aliasU}.club_id, 0), 0) > 0 AND ({$clubWhere}))",
                $clubParams,
            ];
        }

        $orgEntidad = (int) ($organizacion['entidad'] ?? 0);
        $canonical = OrganizacionDashboardStats::federacionCodigoDesdeOrganizacion($organizacion);
        $parts = [];
        $params = [];

        $parts[] = "EXISTS (SELECT 1 FROM clubes c_org WHERE c_org.id = {$aliasU}.club_id AND COALESCE(NULLIF({$aliasU}.club_id, 0), 0) > 0 AND ({$clubWhere}))";
        $params = array_merge($params, $clubParams);

        $hasUsuarioCodOrg = false;
        try {
            $hasUsuarioCodOrg = (bool) $pdo->query('SELECT `cod_org` FROM `usuarios` LIMIT 0');
        } catch (Throwable $ignored) {
            $hasUsuarioCodOrg = false;
        }
        if ($hasUsuarioCodOrg && $canonical > 0) {
            $parts[] = "COALESCE(NULLIF({$aliasU}.cod_org, 0), 0) = ?";
            $params[] = $canonical;
        }
        if ($orgEntidad > 0) {
            $parts[] = "(COALESCE(NULLIF({$aliasU}.club_id, 0), 0) = 0 AND COALESCE({$aliasU}.entidad, 0) = ?)";
            $params[] = $orgEntidad;
        }

        return ['(' . implode(' OR ', $parts) . ')', $params];
    }

    /**
     * Usuarios activos (role=usuario) de la organización del torneo.
     *
     * @return list<array<string, mixed>>
     */
    public static function fetchUsuariosActivosTorneo(PDO $pdo, int $torneoId, int $limit = 0): array
    {
        $org = self::loadOrganizacionTorneo($pdo, $torneoId);
        if ($org !== null) {
            return self::fetchUsuariosActivosPorOrganizacion($pdo, $org, $limit);
        }
        $entidad = self::resolveEntidadAsociacionTorneo($pdo, $torneoId);

        return self::fetchUsuariosActivosPorEntidad($pdo, $entidad, $limit);
    }

    /**
     * Usuarios activos (role=usuario) bajo el alcance de una organización.
     *
     * @param array<string, mixed> $organizacion
     * @return list<array<string, mixed>>
     */
    public static function fetchUsuariosActivosPorOrganizacion(PDO $pdo, array $organizacion, int $limit = 0): array
    {
        [$scopeSql, $scopeParams] = self::sqlWhereUsuarioEnOrganizacion($pdo, $organizacion);
        if ($scopeSql === '1=0' || $scopeSql === '') {
            return [];
        }
        $partes = self::sqlPartesEtiquetaAsociacionUsuario($pdo, 'u', 'c', 'e');
        $limitSql = $limit > 0 ? ' LIMIT ' . (int) $limit : '';
        try {
            $stmt = $pdo->prepare("
                SELECT DISTINCT u.id, u.username, u.nombre, u.cedula, u.entidad,
                       {$partes['club_id']} AS club_id,
                       {$partes['etiqueta']} AS club_nombre,
                       u.entidad AS entidad_codigo,
                       e.nombre AS entidad_nombre
                FROM usuarios u
                {$partes['join_club']}
                {$partes['join_entidad']}
                WHERE u.role = 'usuario'
                  AND u.status = 0
                  AND {$scopeSql}
                ORDER BY COALESCE(u.nombre, u.username) ASC
                {$limitSql}
            ");
            $stmt->execute($scopeParams);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as &$row) {
                $row['club_id'] = (int) ($row['club_id'] ?? 0);
            }
            unset($row);

            return $rows;
        } catch (Throwable $e) {
            error_log('ClubHelper::fetchUsuariosActivosPorOrganizacion: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Usuarios activos (role=usuario) de una entidad/asociación territorial.
     *
     * @return list<array<string, mixed>>
     */
    public static function fetchUsuariosActivosPorEntidad(PDO $pdo, int $entidadId, int $limit = 0): array
    {
        if ($entidadId <= 0) {
            return [];
        }
        [$entSql, $entParams] = self::sqlWhereUsuarioEntidadAsociacion($entidadId);
        $partes = self::sqlPartesEtiquetaAsociacionUsuario($pdo, 'u', 'c', 'e');
        $limitSql = $limit > 0 ? ' LIMIT ' . (int) $limit : '';
        try {
            $stmt = $pdo->prepare("
                SELECT DISTINCT u.id, u.username, u.nombre, u.cedula, u.entidad,
                       {$partes['club_id']} AS club_id,
                       {$partes['etiqueta']} AS club_nombre,
                       u.entidad AS entidad_codigo,
                       e.nombre AS entidad_nombre
                FROM usuarios u
                {$partes['join_club']}
                {$partes['join_entidad']}
                WHERE u.role = 'usuario'
                  AND u.status = 0
                  AND {$entSql}
                ORDER BY COALESCE(u.nombre, u.username) ASC
                {$limitSql}
            ");
            $stmt->execute($entParams);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as &$row) {
                $row['club_id'] = (int) ($row['club_id'] ?? 0);
            }
            unset($row);

            return $rows;
        } catch (Throwable $e) {
            error_log('ClubHelper::fetchUsuariosActivosPorEntidad: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Completa entidad en filas de clubes cuando falta (usa la entidad del torneo).
     *
     * @param list<array<string, mixed>> $clubes
     * @return list<array<string, mixed>>
     */
    public static function normalizarEntidadClubes(array $clubes, int $entidadTorneo): array
    {
        if ($entidadTorneo <= 0) {
            return $clubes;
        }
        foreach ($clubes as &$club) {
            if ((int) ($club['entidad'] ?? 0) <= 0) {
                $club['entidad'] = $entidadTorneo;
            }
        }
        unset($club);

        return $clubes;
    }
}


