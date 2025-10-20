<?php
// includes/sincronizacion.php
require_once __DIR__ . '/../config/sqlite_config.php';

/**
 * Clase para sincronizar datos entre SQLite (local) y MySQL (servidor)
 * - Política de conflictos: MAS_RECIENTE (compara fecha_modificacion)
 * - Tablas sincronizadas: maquinaria, combustible, mantenimientos
 * - Modo ejecución: mixto (auto + manual). Usar ejecutarAutoSiNecesario() para auto.
 */
class SincronizadorDatos {
    private SQLiteManager $sqliteManager;
    private PDO $sqlite;
    private PDO $mysql;
    private array $log = [];

    // Tablas mapeadas: clave = tabla_mysql, valor = tabla_sqlite (sufijo _local)
    private array $tablas = [
        'maquinaria'    => 'maquinaria_local',
        'combustible'   => 'combustible_local',
        'mantenimientos'=> 'mantenimientos_local'
    ];

    // Política de conflicto
    private string $conflicto = 'MAS_RECIENTE';

    public function __construct(PDO $mysql_pdo) {
        $this->sqliteManager = new SQLiteManager($mysql_pdo);
        $this->sqlite = $this->sqliteManager->obtenerConexionSQLite();
        $this->mysql = $mysql_pdo;
    }

    /**
     * Ejecuta todo el flujo de sincronización (PUSH luego PULL).
     * Lanza excepciones en caso de fallo crítico.
     */
    public function sincronizarTodo(): array {
        $this->log[] = "Inicio sincronización: " . date('c');

        // Si no hay internet -> abortar
        if (!$this->sqliteManager->verificarConexionInternet()) {
            $this->log[] = "No hay conexión a internet. Abortando sincronización.";
            return $this->log;
        }

        try {
            // Asegurar que MySQL tenga fecha_modificacion en las tablas
            foreach (array_keys($this->tablas) as $tabla) {
                $this->asegurarFechaModificacionMysql($tabla);
            }

            // 1) PUSH: enviar cambios locales al servidor
            $this->log[] = "Iniciando PUSH (Local -> MySQL)";
            $this->syncPushAll();

            // 2) PULL: traer cambios del servidor y aplicarlos localmente
            $this->log[] = "Iniciando PULL (MySQL -> Local)";
            $this->syncPullAll();

            $this->log[] = "Sincronización finalizada correctamente: " . date('c');
        } catch (Exception $e) {
            $this->log[] = "Excepción durante sincronización: " . $e->getMessage();
            // registrar en sync_log genérico
            $this->registrarLog('sincronizacion', 0, 'ERROR', 'ERROR', $e->getMessage());
            throw $e;
        }

        return $this->log;
    }

    /* -------------------------
       MÉTODOS DE PUSH (Local -> MySQL)
       ------------------------- */

    private function syncPushAll(): void {
        // Ejecutar tablas en orden (maquinaria primero para claves foráneas)
        $order = ['maquinaria', 'combustible', 'mantenimientos'];
        foreach ($order as $tabla_mysql) {
            $this->log[] = "PUSH: sincronizando tabla $tabla_mysql";
            $method = 'syncPush' . $this->camelize($tabla_mysql);
            if (method_exists($this, $method)) {
                $this->{$method}();
            } else {
                // fallback genérico
                $this->syncPushGeneric($tabla_mysql);
            }
        }
    }

    private function syncPushGeneric(string $tabla_mysql): void {
        $tabla_sqlite = $this->tablas[$tabla_mysql];
        // Seleccionar filas no sincronizadas
        $stmt = $this->sqlite->prepare("SELECT * FROM $tabla_sqlite WHERE sincronizado = 0 OR accion IS NOT NULL");
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $this->procesarFilaLocalParaPush($tabla_mysql, $tabla_sqlite, $row);
        }
    }

    private function procesarFilaLocalParaPush(string $tabla_mysql, string $tabla_sqlite, array $row): void {
        $accion = strtoupper($row['accion'] ?? 'INSERT');
        try {
            $this->mysql->beginTransaction();
            if ($accion === 'INSERT') {
                // Construir INSERT dinámico (excluimos id / id_servidor / sincronizado / accion)
                $cols = array_filter(array_keys($row), function($c){
                    return !in_array($c, ['id','id_servidor','sincronizado','accion','fecha_registro','fecha_modificacion']);
                });
                $placeholders = implode(',', array_fill(0, count($cols), '?'));
                $colnames = implode(',', $cols);

                // Preparar valores en el mismo orden
                $vals = array_map(function($c) use ($row){ return $row[$c]; }, $cols);

                $sql = "INSERT INTO $tabla_mysql ($colnames) VALUES ($placeholders)";
                $stmt = $this->mysql->prepare($sql);
                $stmt->execute($vals);
                $id_servidor = $this->mysql->lastInsertId();

                // Actualizar SQLite: id_servidor, sincronizado, fecha_modificacion
                $u = $this->sqlite->prepare("UPDATE $tabla_sqlite SET id_servidor = ?, sincronizado = 1, fecha_modificacion = CURRENT_TIMESTAMP, accion = NULL WHERE id = ?");
                $u->execute([$id_servidor, $row['id']]);

                $this->registrarLog($tabla_mysql, $id_servidor, 'INSERT', 'OK');
                $this->log[] = "PUSH INSERT $tabla_mysql local_id={$row['id']} -> servidor_id=$id_servidor";
            } elseif ($accion === 'UPDATE') {
                // UPDATE usando id_servidor (si existe) o buscar por numero_serie/unique field
                $id_servidor = $row['id_servidor'] ?? null;
                if (!$id_servidor) {
                    // intenta buscar por numero_serie si existe
                    if (!empty($row['numero_serie'])) {
                        $sql = "SELECT id FROM $tabla_mysql WHERE numero_serie = ? LIMIT 1";
                        $s = $this->mysql->prepare($sql);
                        $s->execute([$row['numero_serie']]);
                        $r = $s->fetch(PDO::FETCH_ASSOC);
                        $id_servidor = $r['id'] ?? null;
                    }
                }
                if (!$id_servidor) {
                    // si no existe en servidor, hacemos INSERT en su lugar
                    $this->log[] = "PUSH UPDATE convertido a INSERT (no hay id_servidor) para local_id={$row['id']}";
                    $this->procesarFilaLocalParaPush($tabla_mysql, $tabla_sqlite, array_merge($row, ['accion' => 'INSERT']));
                    $this->mysql->commit();
                    return;
                }

                // Construir SET dinámico (excluimos id,id_servidor,sincronizado,accion)
                $cols = array_filter(array_keys($row), function($c){
                    return !in_array($c, ['id','id_servidor','sincronizado','accion','fecha_registro','fecha_modificacion']);
                });
                $sets = implode(',', array_map(fn($c) => "$c = ?", $cols));
                $vals = array_map(fn($c) => $row[$c], $cols);
                $vals[] = $id_servidor;

                $sql = "UPDATE $tabla_mysql SET $sets, fecha_modificacion = CURRENT_TIMESTAMP WHERE id = ?";
                $stmt = $this->mysql->prepare($sql);
                $stmt->execute($vals);

                // Marcar sincronizado localmente
                $u = $this->sqlite->prepare("UPDATE $tabla_sqlite SET sincronizado = 1, fecha_modificacion = CURRENT_TIMESTAMP, accion = NULL WHERE id = ?");
                $u->execute([$row['id']]);

                $this->registrarLog($tabla_mysql, $id_servidor, 'UPDATE', 'OK');
                $this->log[] = "PUSH UPDATE $tabla_mysql servidor_id=$id_servidor";
            } elseif ($accion === 'DELETE') {
                // Eliminar en servidor si existe id_servidor
                $id_servidor = $row['id_servidor'] ?? null;
                if ($id_servidor) {
                    $sql = "DELETE FROM $tabla_mysql WHERE id = ?";
                    $stmt = $this->mysql->prepare($sql);
                    $stmt->execute([$id_servidor]);
                }
                // Eliminar o marcar sincronizado local (decidimos borrar localmente)
                $du = $this->sqlite->prepare("DELETE FROM $tabla_sqlite WHERE id = ?");
                $du->execute([$row['id']]);

                $this->registrarLog($tabla_mysql, $id_servidor ?: 0, 'DELETE', 'OK');
                $this->log[] = "PUSH DELETE $tabla_mysql servidor_id=" . ($id_servidor ?: 'NULL');
            }
            $this->mysql->commit();
        } catch (Exception $e) {
            $this->mysql->rollBack();
            $this->registrarLog($tabla_mysql, $row['id'] ?? 0, strtoupper($accion), 'ERROR', $e->getMessage());
            $this->log[] = "Error PUSH {$tabla_mysql}: " . $e->getMessage();
            // No lanzar, seguimos con otros registros
        }
    }

    // Implementaciones específicas por tabla (pueden optimizar queries / mappings)
    private function syncPushMaquinaria(): void {
        $this->syncPushGeneric('maquinaria');
    }
    private function syncPushCombustible(): void {
        // Antes de insertar combustible, intentamos asegurar que la maquinaria remota exista.
        $rows = $this->sqlite->query("SELECT * FROM combustible_local WHERE sincronizado = 0 OR accion IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            // Si no existe id_servidor para la maquinaria, intentar mapearla (por numero_serie)
            if (empty($row['maquinaria_id_servidor']) && !empty($row['maquinaria_id_local'])) {
                $m = $this->sqlite->prepare("SELECT id_servidor, numero_serie FROM maquinaria_local WHERE id = ?");
                $m->execute([$row['maquinaria_id_local']]);
                $mres = $m->fetch(PDO::FETCH_ASSOC);
                if ($mres && empty($mres['id_servidor']) && !empty($mres['numero_serie'])) {
                    // intentar buscar en servidor por numero_serie
                    $s = $this->mysql->prepare("SELECT id FROM maquinaria WHERE numero_serie = ? LIMIT 1");
                    $s->execute([$mres['numero_serie']]);
                    $sr = $s->fetch(PDO::FETCH_ASSOC);
                    if ($sr) {
                        // actualizar maquinaria_local.id_servidor
                        $up = $this->sqlite->prepare("UPDATE maquinaria_local SET id_servidor = ?, sincronizado = 1 WHERE id = ?");
                        $up->execute([$sr['id'], $row['maquinaria_id_local']]);
                    }
                }
            }
            // Luego reusar método genérico para combustible
            $this->procesarFilaLocalParaPush('combustible', 'combustible_local', $row);
        }
    }
    private function syncPushMantenimientos(): void {
        $this->syncPushGeneric('mantenimientos');
    }

    /* -------------------------
       MÉTODOS DE PULL (MySQL -> Local)
       ------------------------- */

    private function syncPullAll(): void {
        // Obtener fecha del último sync general desde sync_log
        $stmt = $this->sqlite->query("SELECT MAX(fecha_sync) as ultima_sync FROM sync_log");
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        $ultima_sync = $r['ultima_sync'] ?? null;

        foreach ($this->tablas as $tabla_mysql => $tabla_sqlite) {
            $this->log[] = "PULL: sincronizando tabla $tabla_mysql (desde $ultima_sync)";
            $method = 'syncPull' . $this->camelize($tabla_mysql);
            if (method_exists($this, $method)) {
                $this->{$method}($ultima_sync);
            } else {
                $this->syncPullGeneric($tabla_mysql, $tabla_sqlite, $ultima_sync);
            }
        }
    }

    private function syncPullGeneric(string $tabla_mysql, string $tabla_sqlite, ?string $desde = null): void {
        // Traer filas desde MySQL cuya fecha_modificacion > $desde (o todas si null)
        if ($desde) {
            $sql = "SELECT * FROM $tabla_mysql WHERE fecha_modificacion > ? ";
            $stmt = $this->mysql->prepare($sql);
            $stmt->execute([$desde]);
        } else {
            $sql = "SELECT * FROM $tabla_mysql";
            $stmt = $this->mysql->query($sql);
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $this->procesarFilaRemotaParaPull($tabla_mysql, $tabla_sqlite, $row);
        }
    }

    private function procesarFilaRemotaParaPull(string $tabla_mysql, string $tabla_sqlite, array $row): void {
        // Buscar registro local por id_servidor
        $id_servidor = $row['id'] ?? null;
        $local = $this->sqlite->prepare("SELECT * FROM $tabla_sqlite WHERE id_servidor = ? LIMIT 1");
        $local->execute([$id_servidor]);
        $lrow = $local->fetch(PDO::FETCH_ASSOC);

        try {
            if (!$lrow) {
                // No existe local -> INSERT
                $cols = array_filter(array_keys($row), fn($c) => $c !== 'id');
                $colnames = implode(',', $cols);
                $placeholders = implode(',', array_fill(0, count($cols), '?'));
                $vals = array_map(fn($c) => $row[$c], $cols);

                $sql = "INSERT INTO $tabla_sqlite ($colnames, id_servidor, sincronizado, fecha_modificacion) VALUES ($placeholders, ?, 1, ?)";
                $stmt = $this->sqlite->prepare($sql);
                $vals[] = $id_servidor;
                $vals[] = $row['fecha_modificacion'] ?? date('c');
                $stmt->execute($vals);

                $id_local = $this->sqlite->lastInsertId();
                $this->registrarLog($tabla_mysql, $id_servidor, 'PULL_INSERT', 'OK');
                $this->log[] = "PULL INSERT $tabla_mysql servidor_id=$id_servidor -> local_id=$id_local";
            } else {
                // Existe local, comparar fecha_modificacion (MAS_RECIENTE)
                $fecha_local = $lrow['fecha_modificacion'] ?? $lrow['fecha_registro'] ?? null;
                $fecha_remota = $row['fecha_modificacion'] ?? null;

                $applyRemoto = false;
                if ($this->conflicto === 'MAS_RECIENTE' && $fecha_local && $fecha_remota) {
                    $applyRemoto = (strtotime($fecha_remota) > strtotime($fecha_local));
                } elseif ($this->conflicto === 'REMOTO_GANA') {
                    $applyRemoto = true;
                } elseif ($this->conflicto === 'LOCAL_GANA') {
                    $applyRemoto = false;
                } else {
                    // Fallback: remota más reciente o igual -> aplicar
                    $applyRemoto = (strtotime($fecha_remota) >= strtotime($fecha_local));
                }

                if ($applyRemoto) {
                    // Construir UPDATE local (excluimos id, id_servidor, sincronizado, accion)
                    $cols = array_filter(array_keys($row), fn($c) => $c !== 'id');
                    $sets = implode(',', array_map(fn($c) => "$c = ?", $cols));
                    $vals = array_map(fn($c) => $row[$c], $cols);
                    $vals[] = $id_servidor;
                    // update
                    $sql = "UPDATE $tabla_sqlite SET $sets, fecha_modificacion = ? , sincronizado = 1 WHERE id_servidor = ?";
                    $stmt = $this->sqlite->prepare($sql);
                    // push fecha_modificacion into vals (before id_servidor)
                    array_splice($vals, count($cols)-1, 0, [$row['fecha_modificacion'] ?? date('c')]);
                    // Build final values order: all cols values (excluding id), then fecha_modificacion, then id_servidor
                    $finalVals = array_map(fn($c) => $row[$c], $cols);
                    $finalVals[] = $row['fecha_modificacion'] ?? date('c');
                    $finalVals[] = $id_servidor;
                    $stmt->execute($finalVals);

                    $this->registrarLog($tabla_mysql, $id_servidor, 'PULL_UPDATE', 'OK');
                    $this->log[] = "PULL UPDATE $tabla_mysql servidor_id=$id_servidor aplicado localmente";
                } else {
                    // Local es más reciente -> si queremos, PUSH debería haberlo manejado previamente
                    $this->log[] = "PULL SKIP $tabla_mysql servidor_id=$id_servidor (local mas reciente)";
                }
            }
        } catch (Exception $e) {
            $this->registrarLog($tabla_mysql, $id_servidor ?? 0, 'PULL_ERROR', 'ERROR', $e->getMessage());
            $this->log[] = "Error PULL {$tabla_mysql} id_servidor={$id_servidor}: " . $e->getMessage();
        }
    }

    // Implementaciones específicas por tabla (opcional; aquí sólo delegan al genérico)
    private function syncPullMaquinaria(?string $desde): void {
        $this->syncPullGeneric('maquinaria', 'maquinaria_local', $desde);
    }
    private function syncPullCombustible(?string $desde): void {
        $this->syncPullGeneric('combustible', 'combustible_local', $desde);
    }
    private function syncPullMantenimientos(?string $desde): void {
        $this->syncPullGeneric('mantenimientos', 'mantenimientos_local', $desde);
    }

    /* -------------------------
       UTILIDADES
       ------------------------- */

    private function camelize(string $s): string {
        $parts = explode('_', $s);
        $parts = array_map('ucfirst', $parts);
        return implode('', $parts);
    }

    /**
     * Registra un evento en la tabla sync_log (SQLite)
     */
    private function registrarLog(string $tabla, int $registro_id, string $accion, string $resultado, ?string $error_message = null): void {
        try {
            $stmt = $this->sqlite->prepare("
                INSERT INTO sync_log (tabla, registro_id, accion, fecha_sync, resultado, error_message)
                VALUES (?, ?, ?, CURRENT_TIMESTAMP, ?, ?)
            ");
            $stmt->execute([$tabla, $registro_id, $accion, $resultado, $error_message]);
        } catch (Exception $e) {
            // Si falla insertar log, lo añadimos al log interno
            $this->log[] = "Fallo registrarLog: " . $e->getMessage();
        }
    }

    /**
     * Asegura que la tabla MySQL $tabla tenga campo fecha_modificacion.
     * Si no existe, intenta ALTER TABLE para agregarlo.
     */
    private function asegurarFechaModificacionMysql(string $tabla_mysql): void {
        try {
            // Chequear existencia
            $q = $this->mysql->prepare("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'fecha_modificacion'");
            $q->execute([$tabla_mysql]);
            $exists = $q->fetch(PDO::FETCH_ASSOC);
            if (!$exists) {
                // Agregar columna con manejo automático
                $sql = "ALTER TABLE $tabla_mysql ADD COLUMN fecha_modificacion DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP";
                $this->mysql->exec($sql);
                $this->log[] = "Se agregó columna fecha_modificacion a $tabla_mysql";
                // Registrar en log
                $this->registrarLog($tabla_mysql, 0, 'ALTER_ADD_FECHA_MOD', 'OK', null);
            } else {
                $this->log[] = "MySQL: campo fecha_modificacion ya existe en $tabla_mysql";
            }
        } catch (Exception $e) {
            $this->log[] = "No se pudo asegurar fecha_modificacion en $tabla_mysql: " . $e->getMessage();
            $this->registrarLog($tabla_mysql, 0, 'ALTER_ADD_FECHA_MOD', 'ERROR', $e->getMessage());
            // no lanzar para continuar sincronización con fallback
        }
    }

    /* -------------------------
       MÉTODOS PÚBLICOS DE UTILIDAD (AUTO / MANUAL)
       ------------------------- */

    /**
     * Método estático para ejecutar la sincronización automáticamente si el sistema está ONLINE.
     * Se recomienda invocarlo desde el punto de entrada (por ejemplo después de verificar sesión).
     */
    public static function ejecutarAutoSiNecesario(PDO $mysql_pdo): void {
        try {
            $manager = new SQLiteManager($mysql_pdo);
            if ($manager->verificarConexionInternet()) {
                $sync = new self($mysql_pdo);
                $sync->log[] = "Auto-sync triggered";
                // Ejecutar en segundo plano no es posible aquí; ejecutamos directamente (mixto)
                $sync->sincronizarTodo();
                // Puedes almacenar $sync->getLog() en algún sitio si quieres mostrarlo
            }
        } catch (Exception $e) {
            // No interrumpe la app si falla la sincronización automática
        }
    }

    /**
     * Método para ejecutar manualmente desde un botón o endpoint.
     */
    public static function ejecutarManual(PDO $mysql_pdo): array {
        $sync = new self($mysql_pdo);
        return $sync->sincronizarTodo();
    }

    /**
     * Devuelve el log interno de operaciones
     */
    public function getLog(): array {
        return $this->log;
    }
}
