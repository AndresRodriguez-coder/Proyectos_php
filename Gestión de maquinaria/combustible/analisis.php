<?php
// combustible/analisis.php - Página de análisis de rendimiento
require_once '../includes/auth.php';
require_once '../config/database.php';
verificar_sesion();

// Obtener estadísticas de rendimiento por máquina
$stmt = $pdo->query("
SELECT
m.id,
CONCAT(m.marca, ' ', m.modelo) as maquina,
m.tipo,
COUNT(c.id) as total_cargas,
SUM(c.cantidad_litros) as total_litros,
SUM(c.costo_total) as total_costo,
AVG(CASE
    WHEN c.horas_uso_fin IS NOT NULL AND c.horas_uso_fin > c.horas_uso_inicio
    THEN c.cantidad_litros / (c.horas_uso_fin - c.horas_uso_inicio)
    ELSE NULL
END) as rendimiento_promedio,
AVG(CASE
    WHEN c.horas_uso_fin IS NOT NULL AND c.horas_uso_fin > c.horas_uso_inicio
    THEN c.costo_total / (c.horas_uso_fin - c.horas_uso_inicio)
    ELSE NULL
END) as costo_promedio_hora,
MAX(c.fecha) as ultima_carga
FROM maquinaria m
LEFT JOIN combustible c ON m.id = c.maquinaria_id
WHERE m.estado != 'baja_tecnica'
GROUP BY m.id
HAVING total_cargas > 0
ORDER BY rendimiento_promedio DESC
");
$analisis = $stmt->fetchAll();

// Obtener alertas de consumo excesivo
$stmt_alertas = $pdo->query("
SELECT
m.id,
CONCAT(m.marca, ' ', m.modelo) as maquina,
AVG(c.cantidad_litros / (c.horas_uso_fin - c.horas_uso_inicio)) as rendimiento_actual,
(SELECT AVG(c2.cantidad_litros / (c2.horas_uso_fin - c2.horas_uso_inicio))
 FROM combustible c2
 WHERE c2.maquinaria_id = m.id
   AND c2.fecha >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
   AND c2.horas_uso_fin IS NOT NULL
   AND c2.horas_uso_fin > c2.horas_uso_inicio
) as rendimiento_historico
FROM maquinaria m
JOIN combustible c ON m.id = c.maquinaria_id
WHERE c.fecha >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)
  AND c.horas_uso_fin IS NOT NULL
  AND c.horas_uso_fin > c.horas_uso_inicio
GROUP BY m.id
HAVING rendimiento_actual > rendimiento_historico * 1.2
");
$alertas_consumo = $stmt_alertas->fetchAll();

?>
<!DOCTYPE html>
<html lang="es">
<head>
<title>Análisis de Rendimiento - Combustible</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>

<div class="container mt-4">
    <h2 class="mb-4">Análisis de Rendimiento de Combustible</h2>

    <!-- ALERTAS -->
    <?php if (!empty($alertas_consumo)): ?>
        <div class="alert alert-warning">
            <h5><strong>⚠ Alertas de Consumo Excesivo</strong></h5>
            <ul>
                <?php foreach ($alertas_consumo as $a): ?>
                    <li>
                        <?= htmlspecialchars($a['maquina']) ?> está consumiendo más combustible
                        de lo habitual (rendimiento actual superior al histórico en +20%)
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- TABLA DE RENDIMIENTO -->
    <div class="table-responsive">
        <table class="table table-bordered table-striped">
            <thead class="table-dark">
                <tr>
                    <th>Máquina</th>
                    <th>Tipo</th>
                    <th>Total Cargas</th>
                    <th>Total Litros</th>
                    <th>Rendimiento Promedio (L/Hr)</th>
                    <th>Costo Promedio por Hora</th>
                    <th>Última Carga</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($analisis as $fila): ?>
                    <tr>
                        <td><?= htmlspecialchars($fila['maquina']) ?></td>
                        <td><?= htmlspecialchars($fila['tipo']) ?></td>
                        <td><?= $fila['total_cargas'] ?></td>
                        <td><?= number_format($fila['total_litros'], 2) ?></td>
                        <td><?= number_format($fila['rendimiento_promedio'], 2) ?> L/H</td>
                        <td>$<?= number_format($fila['costo_promedio_hora'], 2) ?></td>
                        <td><?= $fila['ultima_carga'] ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- GRÁFICO -->
    <canvas id="graficoRendimiento" height="100"></canvas>
</div>

<script>
const ctx = document.getElementById('graficoRendimiento').getContext('2d');
const chartData = {
    labels: <?= json_encode(array_column($analisis, 'maquina')) ?>,
    datasets: [{
        label: 'Rendimiento Promedio (L/H)',
        data: <?= json_encode(array_column($analisis, 'rendimiento_promedio')) ?>,
        borderWidth: 2
    }]
};

new Chart(ctx, {
    type: 'bar',
    data: chartData
});
</script>

</body>
</html>
