<?php
// dashboard.php - Página principal del sistema
require_once 'includes/auth.php';
require_once 'config/database.php';
require_once 'includes/alertas_mantenimiento.php';

verificar_sesion();

// Obtener estadísticas generales
$stmt = $pdo->query("
    SELECT
        COUNT(*) as total_maquinas,
        SUM(CASE WHEN estado = 'disponible' THEN 1 ELSE 0 END) as disponibles,
        SUM(CASE WHEN estado = 'alquilado' THEN 1 ELSE 0 END) as alquiladas,
        SUM(CASE WHEN estado = 'en_mantenimiento' THEN 1 ELSE 0 END) as en_mantenimiento
    FROM maquinaria
");
$stats = $stmt->fetch();

// Obtener alertas de mantenimiento
$alertas = obtener_alertas_mantenimiento($pdo);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Dashboard - Sistema de Maquinaria</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>

<nav class="navbar navbar-dark bg-dark mb-4">
    <div class="container">
        <a class="navbar-brand" href="#">Gestión de Maquinaria</a>
        <a href="logout.php" class="btn btn-outline-light btn-sm">Cerrar Sesión</a>
    </div>
</nav>

<div class="container">

    <h2 class="mb-4">Dashboard General</h2>

    <!-- Estadísticas generales -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card text-white bg-primary mb-3">
                <div class="card-header">Total de Máquinas</div>
                <div class="card-body">
                    <h3 class="card-title"><?= htmlspecialchars($stats['total_maquinas']) ?></h3>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card text-white bg-success mb-3">
                <div class="card-header">Disponibles</div>
                <div class="card-body">
                    <h3 class="card-title"><?= htmlspecialchars($stats['disponibles']) ?></h3>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card text-white bg-warning mb-3">
                <div class="card-header">Alquiladas</div>
                <div class="card-body">
                    <h3 class="card-title"><?= htmlspecialchars($stats['alquiladas']) ?></h3>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card text-white bg-danger mb-3">
                <div class="card-header">En Mantenimiento</div>
                <div class="card-body">
                    <h3 class="card-title"><?= htmlspecialchars($stats['en_mantenimiento']) ?></h3>
                </div>
            </div>
        </div>
    </div>

    <!-- Alertas de mantenimiento -->
    <h4 class="mb-3">Alertas de Mantenimiento</h4>
    <?php mostrar_alertas($alertas); ?>

</div>
</body>
</html>
