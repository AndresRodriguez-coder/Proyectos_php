<?php
// combustible/registrar.php
require_once '../includes/auth.php';
require_once '../config/database.php';

verificar_sesion();

// Obtener máquinas disponibles
$stmt = $pdo->query("
    SELECT id, CONCAT(marca, ' ', modelo, ' (', tipo, ')') AS nombre_completo, horas_uso
    FROM maquinaria
    WHERE estado IN ('disponible', 'alquilado')
    ORDER BY marca, modelo
");
$maquinas = $stmt->fetchAll();

if ($_POST) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO combustible
            (maquinaria_id, fecha, cantidad_litros, precio_por_litro,
             horas_uso_inicio, operador, ubicacion, observaciones)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $resultado = $stmt->execute([
            $_POST['maquinaria_id'],
            $_POST['fecha'],
            $_POST['cantidad_litros'],
            $_POST['precio_por_litro'],
            $_POST['horas_uso_inicio'],
            $_POST['operador'],
            $_POST['ubicacion'],
            $_POST['observaciones']
        ]);

        if ($resultado) {
            $mensaje = "Registro de combustible agregado correctamente.";
        } else {
            $mensaje = "Error al registrar el combustible.";
        }

    } catch (Exception $e) {
        $mensaje = "Error: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Registrar Combustible</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>

<div class="container mt-4">
    <h2 class="mb-4">Registrar Carga de Combustible</h2>

    <?php if (isset($mensaje)): ?>
        <div class="alert alert-info"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <form method="post">

        <div class="mb-3">
            <label class="form-label">Máquina</label>
            <select name="maquinaria_id" class="form-select" required>
                <option value="">-- Seleccione --</option>
                <?php foreach ($maquinas as $m): ?>
                    <option value="<?= $m['id'] ?>">
                        <?= htmlspecialchars($m['nombre_completo']) ?> | Horas: <?= htmlspecialchars($m['horas_uso']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label">Fecha</label>
            <input type="date" name="fecha" class="form-control" required>
        </div>

        <div class="row mb-3">
            <div class="col">
                <label class="form-label">Cantidad (Litros)</label>
                <input type="number" name="cantidad_litros" step="0.01" class="form-control" required>
            </div>
            <div class="col">
                <label class="form-label">Precio por Litro</label>
                <input type="number" name="precio_por_litro" step="0.01" class="form-control" required>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label">Horas de Uso al Inicio</label>
            <input type="number" name="horas_uso_inicio" class="form-control" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Operador</label>
            <input type="text" name="operador" class="form-control" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Ubicación</label>
            <input type="text" name="ubicacion" class="form-control" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Observaciones</label>
            <textarea name="observaciones" class="form-control" rows="3"></textarea>
        </div>

        <button type="submit" class="btn btn-primary">Registrar</button>

    </form>
</div>

</body>
</html>
