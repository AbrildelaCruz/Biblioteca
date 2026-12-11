<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['admin_autenticado']) || $_SESSION['admin_autenticado'] !== true) {
    echo json_encode([]);
    exit();
}

require_once 'conexion.php';

$tipo = trim($_GET['tipo'] ?? '');
$q = trim($_GET['q'] ?? '');

if ($tipo === '' || $q === '') {
    echo json_encode([]);
    exit();
}

$busqueda = "%" . $q . "%";
$resultados = [];

try {
    if ($tipo === 'alumno') {
        $sql = "SELECT 
                    id_Alumnos AS id, 
                    IFNULL(NULLIF(TRIM(Matricula), ''), 'S/M') AS matricula,
                    IFNULL(NULLIF(TRIM(matricula_escolar), ''), '') AS matricula_escolar,
                    TRIM(CONCAT_WS(' ', Nombre, Apellido_Paterno, Apellido_Materno)) AS nombre,
                    IFNULL(NULLIF(Madre_encargada, ''), '-') AS madre,
                    IFNULL(NULLIF(Familia, ''), '-') AS familia,
                    IFNULL(NULLIF(Piso, ''), '-') AS piso,
                    IFNULL(NULLIF(Grupo, ''), '-') AS grupo
                FROM alumnos 
                WHERE Matricula LIKE ? 
                   OR matricula_escolar LIKE ?
                   OR CONCAT_WS(' ', Nombre, Apellido_Paterno, Apellido_Materno) LIKE ? 
                   OR CONCAT_WS(' ', Apellido_Paterno, Apellido_Materno, Nombre) LIKE ?
                ORDER BY Nombre ASC 
                LIMIT 10";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("ssss", $busqueda, $busqueda, $busqueda, $busqueda);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($fila = $res->fetch_assoc()) {
            $resultados[] = $fila;
        }
        $stmt->close();
    } elseif ($tipo === 'profesor') {
        $sql = "SELECT 
                    id_profesores AS id, 
                    IFNULL(NULLIF(TRIM(Matricula), ''), 'S/M') AS matricula, 
                    TRIM(CONCAT_WS(' ', Nombre, Apellido_Paterno, Apellido_Materno)) AS nombre,
                    IFNULL(NULLIF(Materia, ''), '-') AS materia
                FROM profesores 
                WHERE Matricula LIKE ? 
                   OR CONCAT_WS(' ', Nombre, Apellido_Paterno, Apellido_Materno) LIKE ? 
                   OR CONCAT_WS(' ', Apellido_Paterno, Apellido_Materno, Nombre) LIKE ?
                ORDER BY Nombre ASC 
                LIMIT 10";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("sss", $busqueda, $busqueda, $busqueda);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($fila = $res->fetch_assoc()) {
            $resultados[] = $fila;
        }
        $stmt->close();
    }
} catch (Exception $e) {
    echo json_encode([]);
    exit();
}

echo json_encode($resultados, JSON_UNESCAPED_UNICODE);
?>