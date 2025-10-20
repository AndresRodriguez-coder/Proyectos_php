<?php
// maquinaria/crear.php
require_once '../includes/auth.php';
require_once '../config/database.php';

verificar_sesion();

if ($_POST) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO maquinaria
            (tipo, marca, modelo, año, numero_serie, horas_uso, estado)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        $resultado = $stmt->execute([
            $_POST['tipo'],
            $_POST['marca'],
            $_POST['modelo'],
            $_POST['año'],
            $_POST['numero_serie'],
            $_POST['horas_uso'],
            $_POST['estado']
        ]);

        if ($resultado) {
            $mensaje = "Máquina agregada exitosamente.";
        } else {
            $mensaje = "Error al agregar la máquina.";
        }

    } catch (Exception $e) {
        $mensaje = "Ocurrió un error: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Agregar Nueva Máquina</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-4">

    <h2 class="mb-4">Agregar Nueva Máquina</h2>

    <?php if (isset($mensaje)): ?>
        <div class="alert alert-info">
            <?= htmlspecialchars($mensaje) ?>
        </div>
    <?php endif; ?>

    <form method="post">
        <div class="mb-3">
            <label for="tipo" class="form-label">Tipo</label>
            <input type="text" class="form-control" id="tipo" name="tipo" required>
        </div>
        <div class="mb-3">
            <label for="marca" class="form-label">Marca</label>
            <input type="text" class="form-control" id="marca" name="marca" required>
        </div>
        <div class="mb-3">
            <label for="modelo" class="form-label">Modelo</label>
            <input type="text" class="form-control" id="modelo" name="modelo" required>
        </div>
        <div class="mb-3">
            <label for="año" class="form-label">Año</label>
            <input type="number" class="form-control" id="año" name="año" required>
        </div>
        <div class="mb-3">
            <label for="numero_serie" class="form-label">Número de Serie</label>
            <input type="text" class="form-control" id="numero_serie" name="numero_serie" required>
        </div>
        <div class="mb-3">
            <label for="horas_uso" class="form-label">Horas de Uso</label>
            <input type="number" class="form-control" id="horas_uso" name="horas_uso" required>
        </div>
        <div class="mb-3">
            <label for="estado" class="form-label">Estado</label>
            <select class="form-select" id="estado" name="estado" required>
                <option value="operativo">Operativo</option>
                <option value="en_reparacion">En Reparación</option>
                <option value="fuera_de_servicio">Fuera de Servicio</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Agregar Máquina</button>
    </form>

</div>
</body>
</html>
