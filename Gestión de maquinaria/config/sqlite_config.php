<?php
// config/sqlite_config.php

class SQLiteManager {
    private PDO $sqlite_db;
    private ?PDO $mysql_pdo;

    public function __construct(?PDO $mysql_pdo = null) {
        // Ruta donde se almacenará el archivo SQLite
        $db_path = __DIR__ . '/../data/maquinaria_local.sqlite';

        // Crear directorio si no existe
        if (!is_dir(dirname($db_path))) {
            mkdir(dirname($db_path), 0777, true);
        }

        try {
            // Crear/conectar SQLite
            $this->sqlite_db = new PDO("sqlite:$db_path");
            $this->sqlite_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $this->mysql_pdo = $mysql_pdo;

            // Crear tablas
            $this->crearTablasSQLite();
        } catch (PDOException $e) {
            throw new Exception("Error al conectar SQLite: " . $e->getMessage());
        }
    }

    /**
     * Crea las tablas SQLite necesarias para modo offline
     */
    private function crearTablasSQLite(): void {
        $tablas = [

            // Tabla de maquinaria
            "CREATE TABLE IF NOT EXISTS maquinaria_local (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_servidor INTEGER NULL,
                tipo TEXT NOT NULL,
                marca TEXT NOT NULL,
                modelo TEXT NOT NULL,
                año INTEGER NOT NULL,
                numero_serie TEXT UNIQUE NOT NULL,
                horas_uso INTEGER DEFAULT 0,
                estado TEXT DEFAULT 'disponible',
                latitud REAL NULL,
                longitud REAL NULL,
                fecha_registro DATETIME DEFAULT CURRENT_TIMESTAMP,
                fecha_modificacion DATETIME DEFAULT CURRENT_TIMESTAMP,
                sincronizado INTEGER DEFAULT 0,
                accion TEXT DEFAULT 'INSERT'
            )",

            // Tabla de combustible
            "CREATE TABLE IF NOT EXISTS combustible_local (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_servidor INTEGER NULL,
                maquinaria_id_local INTEGER NOT NULL,
                maquinaria_id_servidor INTEGER NULL,
                fecha DATE NOT NULL,
                cantidad_litros REAL NOT NULL,
                precio_por_litro REAL NOT NULL,
                costo_total REAL NOT NULL,
                horas_uso_inicio INTEGER NOT NULL,
                horas_uso_fin INTEGER NULL,
                operador TEXT NOT NULL,
                ubicacion TEXT NULL,
                observaciones TEXT NULL,
                fecha_registro DATETIME DEFAULT CURRENT_TIMESTAMP,
                fecha_modificacion DATETIME DEFAULT CURRENT_TIMESTAMP,
                sincronizado INTEGER DEFAULT 0,
                accion TEXT DEFAULT 'INSERT',
                FOREIGN KEY (maquinaria_id_local) REFERENCES maquinaria_local(id)
            )",

            // Tabla de mantenimientos
            "CREATE TABLE IF NOT EXISTS mantenimientos_local (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_servidor INTEGER NULL,
                maquinaria_id_local INTEGER NOT NULL,
                maquinaria_id_servidor INTEGER NULL,
                tipo_mantenimiento TEXT NOT NULL,
                fecha_realizado DATE NOT NULL,
                proxima_fecha DATE NULL,
                costo REAL DEFAULT 0,
                tecnico TEXT NOT NULL,
                descripcion TEXT,
                repuestos_usados TEXT,
                fecha_registro DATETIME DEFAULT CURRENT_TIMESTAMP,
                fecha_modificacion DATETIME DEFAULT CURRENT_TIMESTAMP,
                sincronizado INTEGER DEFAULT 0,
                accion TEXT DEFAULT 'INSERT',
                FOREIGN KEY (maquinaria_id_local) REFERENCES maquinaria_local(id)
            )",

            // Tabla log de sincronización
            "CREATE TABLE IF NOT EXISTS sync_log (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tabla TEXT NOT NULL,
                registro_id INTEGER NOT NULL,
                accion TEXT NOT NULL,
                fecha_sync DATETIME DEFAULT CURRENT_TIMESTAMP,
                resultado TEXT NOT NULL,
                error_message TEXT NULL
            )"
        ];

        foreach ($tablas as $sql) {
            $this->sqlite_db->exec($sql);
        }
    }

    /**
     * Retorna la conexión SQLite
     */
    public function obtenerConexionSQLite(): PDO {
        return $this->sqlite_db;
    }

    /**
     * Verifica si hay conexión a internet
     */
    public function verificarConexionInternet(): bool {
        return (bool) @fsockopen('www.google.com', 80, $errno, $errstr, 5);
    }

    /**
     * Determina si el sistema debe operar en modo online u offline
     */
    public function modoOperacion(): string {
        if ($this->mysql_pdo && $this->verificarConexionInternet()) {
            return 'ONLINE';
        }
        return 'OFFLINE';
    }
}
