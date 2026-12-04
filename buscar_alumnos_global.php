<?php
session_start();
if (!isset($_SESSION['admin_autenticado']) || $_SESSION['admin_autenticado'] !== true) {
    header("Location: login.php");
    exit();
}
require_once 'conexion.php';

$filtro = isset($_GET['query']) ? trim($_GET['query']) : '';

if ($filtro !== '') {
    $sql = "SELECT * FROM alumnos 
            WHERE CONCAT_WS(' ', Nombre, Apellido_Paterno, Apellido_Materno) LIKE ? 
               OR Matricula LIKE ? 
               OR Matricula_escolar LIKE ? 
               OR Grupo LIKE ? 
               OR Familia LIKE ? 
               OR Generacion LIKE ? 
            ORDER BY id_Alumnos DESC LIMIT 50";
    $stmt = $conexion->prepare($sql);
    $term = "%" . $filtro . "%";
    $stmt->bind_param("ssssss", $term, $term, $term, $term, $term, $term);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conexion->query("SELECT * FROM alumnos ORDER BY id_Alumnos DESC");
}

if ($result && $result->num_rows > 0) {
    $contador_visual = $result->num_rows;
    while ($fila = $result->fetch_assoc()) {
        $id_actual = (int) $fila['id_Alumnos'];
        $mat = htmlspecialchars($fila['Matricula'] ?? 'Sin matrícula');
        $mat_esc = trim($fila['Matricula_escolar'] ?? '');
        $gen = trim($fila['Generacion'] ?? '');
        $nombre_completo = trim(implode(' ', array_filter([
            $fila['Nombre'] ?? '',
            $fila['Apellido_Paterno'] ?? '',
            $fila['Apellido_Materno'] ?? ''
        ])));

        echo "<tr>";
        echo "<td style='font-weight: bold; color: #0F4C81; text-align: center;'>" . $contador_visual . "</td>";
        echo "<td><span style='padding: 4px 10px; background: #D1FAE5; color: #065F46; border-radius: 12px; font-weight: bold; font-size: 12px; white-space: nowrap;'>" . $mat . "</span></td>";
        echo "<td>" . ($mat_esc !== '' ? "<span style='padding: 4px 10px; background: #FEF3C7; color: #92400E; border-radius: 12px; font-weight: bold; font-size: 12px; white-space: nowrap;'>" . htmlspecialchars($mat_esc) . "</span>" : "<span style='color:#94A3B8; font-size:12px;'>Pendiente</span>") . "</td>";
        echo "<td><b>" . htmlspecialchars($nombre_completo) . "</b></td>";
        echo "<td>" . htmlspecialchars($fila['Madre_encargada'] ?: '-') . "</td>";
        echo "<td>" . htmlspecialchars($fila['Familia'] ?: '-') . "</td>";
        echo "<td style='text-align: center;'>" . htmlspecialchars($fila['Piso'] ?: '-') . "</td>";
        echo "<td style='text-align: center; font-weight: 600;'>" . htmlspecialchars($fila['Grupo'] ?: '-') . "</td>";
        echo "<td style='text-align: center;'>" . ($gen !== '' ? "<span style='padding: 3px 9px; background: #E0F2FE; color: #0369A1; border-radius: 10px; font-weight: bold; font-size: 12px;'>Gen. " . htmlspecialchars($gen) . "</span>" : "<span style='color:#94A3B8;'>-</span>") . "</td>";
        echo "<td style='text-align: center;'>";
        echo '<a href="registrar_usuario.php?editar_rol=alumno&editar_id=' . $id_actual . '" class="btn-editar">✏️ Editar</a> ';
        echo '<a href="registrar_usuario.php?eliminar_rol=alumno&eliminar_id=' . $id_actual . '" class="btn-eliminar" onclick="return confirm(\'¿Seguro que deseas eliminar este alumno?\');">🗑️ Eliminar</a>';
        echo "</td>";
        echo "</tr>";
        $contador_visual--;
    }
} else {
    echo '<tr><td colspan="10" style="text-align: center; color: #991B1B; font-weight:bold;">❌ No se encontraron alumnos con esa matrícula, generación o nombre.</td></tr>';
}
?>