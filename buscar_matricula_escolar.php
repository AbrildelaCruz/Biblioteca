<?php
require_once 'conexion.php';
header('Content-Type: application/json; charset=utf-8');

if (isset($_GET['mat'])) {
    $mat = trim($_GET['mat']);
    $stmt = $conexion->prepare("SELECT matricula_escolar, nombre, apellido_paterno, apellido_materno, generacion FROM padron_escolar WHERE TRIM(matricula_escolar) = ? LIMIT 1");
    $stmt->bind_param("s", $mat);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    echo json_encode($res ? ['encontrado' => true, 'datos' => $res] : ['encontrado' => false]);
    exit();
}

if (isset($_GET['q'])) {
    $q = '%' . trim($_GET['q']) . '%';
    $stmt = $conexion->prepare("SELECT matricula_escolar, nombre, apellido_paterno, apellido_materno, generacion 
                                FROM padron_escolar 
                                WHERE CONCAT_WS(' ', nombre, apellido_paterno, apellido_materno) LIKE ? 
                                   OR CONCAT_WS(' ', apellido_paterno, apellido_materno, nombre) LIKE ? 
                                LIMIT 10");
    $stmt->bind_param("ss", $q, $q);
    $stmt->execute();
    $result = $stmt->get_result();
    $lista = [];
    while ($row = $result->fetch_assoc()) {
        $lista[] = $row;
    }
    $stmt->close();

    echo json_encode(['resultados' => $lista]);
    exit();
}
?>