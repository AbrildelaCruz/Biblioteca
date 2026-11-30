<?php
session_start();
if (!isset($_SESSION['admin_autenticado']) || $_SESSION['admin_autenticado'] !== true) {
    header("Location: login.php");
    exit();
}
require_once 'conexion.php';

$filtro = isset($_GET['query']) ? trim($_GET['query']) : '';

if ($filtro !== '') {
    $sql = "SELECT * FROM profesores 
            WHERE Matricula LIKE ? 
               OR CONCAT_WS(' ', Nombre, Apellido_Paterno, Apellido_Materno) LIKE ? 
               OR Materia LIKE ? 
            ORDER BY id_profesores ASC LIMIT 50";
    $stmt = $conexion->prepare($sql);
    $term = "%" . $filtro . "%";
    $stmt->bind_param("sss", $term, $term, $term);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conexion->query("SELECT * FROM profesores ORDER BY id_profesores ASC LIMIT 10");
}

if ($result && $result->num_rows > 0) {
    $num = 1;
    while ($fila = $result->fetch_assoc()) {
        $id_actual = (int)$fila['id_profesores'];
        $mat = htmlspecialchars($fila['Matricula'] ?? 'Sin matrícula');
        $nombre_completo = trim(implode(' ', array_filter([
            $fila['Nombre'] ?? '',
            $fila['Apellido_Paterno'] ?? '',
            $fila['Apellido_Materno'] ?? ''
        ])));

        echo "<tr>";
        echo "<td style='font-weight: bold; text-align: center;'>" . $num . "</td>";
        echo "<td><span style='padding: 4px 10px; background: #EFF6FF; color: #0F4C81; border-radius: 12px; font-weight: bold; font-size: 12px; white-space: nowrap;'>" . $mat . "</span></td>";
        echo "<td><b>" . htmlspecialchars($nombre_completo) . "</b></td>";
        echo "<td><span style='color: #0F4C81; font-weight: 500;'>" . htmlspecialchars($fila['Materia'] ?? '-') . "</span></td>";
        echo "<td style='text-align: center;'>";
        echo '<a href="registrar_usuario.php?editar_rol=profesor&editar_id=' . $id_actual . '" class="btn-editar">✏️ Editar</a> ';
        echo '<a href="registrar_usuario.php?eliminar_rol=profesor&eliminar_id=' . $id_actual . '" class="btn-eliminar" onclick="return confirm(\'¿Seguro(a) que deseas eliminar este profesor?\');">🗑️ Eliminar</a>';
        echo "</td>";
        echo "</tr>";
        $num++;
    }
} else {
    echo '<tr><td colspan="5" style="text-align: center; color: #991B1B; font-weight:bold;">❌ No se encontraron profesores con esa matrícula o nombre.</td></tr>';
}
?>