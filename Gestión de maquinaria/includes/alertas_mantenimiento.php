<?php
// includes/alertas_mantenimiento.php

function obtener_alertas_mantenimiento($pdo) {
    // Consulta para obtener máquinas que necesitan mantenimiento
    $stmt = $pdo->prepare("
        SELECT
            m.id,
            m.tipo,
            m.marca,
            m.modelo,
            m.horas_uso,
            COALESCE(MAX(man.fecha_realizado), m.fecha_registro) AS ultimo_mantenimiento,
            DATEDIFF(CURDATE(), COALESCE(MAX(man.fecha_realizado), m.fecha_registro)) AS dias_sin_mantenimiento,

            CASE
                WHEN DATEDIFF(CURDATE(), COALESCE(MAX(man.fecha_realizado), m.fecha_registro)) >= 365 THEN 'REVISION_TECNICA'
                WHEN DATEDIFF(CURDATE(), COALESCE(MAX(man.fecha_realizado), m.fecha_registro)) >= 90  THEN 'REVISION_PREVENTIVA'
                WHEN m.horas_uso > 0 AND m.horas_uso % 500 = 0 THEN 'SERVICIO_MAYOR'
                WHEN m.horas_uso > 0 AND m.horas_uso % 250 = 0 THEN 'SERVICIO_MENOR'
                ELSE NULL
            END AS tipo_alerta,

            CASE
                WHEN DATEDIFF(CURDATE(), COALESCE(MAX(man.fecha_realizado), m.fecha_registro)) >= 365 THEN 'CRITICO'
                WHEN DATEDIFF(CURDATE(), COALESCE(MAX(man.fecha_realizado), m.fecha_registro)) >= 180 THEN 'ALTO'
                WHEN DATEDIFF(CURDATE(), COALESCE(MAX(man.fecha_realizado), m.fecha_registro)) >= 90 THEN 'MEDIO'
                ELSE 'BAJO'
            END AS urgencia

        FROM maquinaria m
        LEFT JOIN mantenimientos man ON m.id = man.maquinaria_id
        WHERE m.estado != 'baja_tecnica'
        GROUP BY m.id
        HAVING tipo_alerta IS NOT NULL
        ORDER BY urgencia DESC, dias_sin_mantenimiento DESC
    ");

    $stmt->execute();
    return $stmt->fetchAll();
}


function mostrar_alertas($alertas) {
    if (empty($alertas)) {
        echo '<div class="alert alert-success">No hay alertas de mantenimiento pendientes.</div>';
        return;
    }

    echo '<div class="table-responsive">';
    echo '<table class="table table-bordered table-striped">';
    echo '<thead class="table-dark">
            <tr>
                <th>ID</th>
                <th>Tipo / Marca / Modelo</th>
                <th>Horas Uso</th>
                <th>Último mantenimiento</th>
                <th>Días sin mantenimiento</th>
                <th>Tipo de alerta</th>
                <th>Urgencia</th>
            </tr>
          </thead>';
    echo '<tbody>';

    foreach ($alertas as $alerta) {

        // Badge para urgencia
        $clase_urgencia = match($alerta['urgencia']) {
            'CRITICO' => 'danger',
            'ALTO'    => 'warning',
            'MEDIO'   => 'info',
            default   => 'secondary',
        };

        echo '<tr>
            <td>'.htmlspecialchars($alerta['id']).'</td>
            <td>'.htmlspecialchars($alerta['tipo'])
                      .' - '.htmlspecialchars($alerta['marca'])
                      .' '.htmlspecialchars($alerta['modelo']).'</td>
            <td>'.htmlspecialchars($alerta['horas_uso']).'</td>
            <td>'.htmlspecialchars($alerta['ultimo_mantenimiento']).'</td>
            <td>'.htmlspecialchars($alerta['dias_sin_mantenimiento']).'</td>
            <td>'.htmlspecialchars($alerta['tipo_alerta']).'</td>
            <td><span class="badge bg-'.$clase_urgencia.'">'.htmlspecialchars($alerta['urgencia']).'</span></td>
        </tr>';
    }

    echo '</tbody></table></div>';
}
