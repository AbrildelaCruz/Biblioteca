<?php
session_start();
if (!isset($_SESSION['admin_autenticado']) || $_SESSION['admin_autenticado'] !== true) {
    http_response_code(403);
    exit();
}
require_once 'conexion.php';
header('Content-Type: application/json; charset=utf-8');

$mat = trim($_GET['mat'] ?? '');
if ($mat === '') {
    echo json_encode(['encontrado' => false]);
    exit();
}

$stmt = $conexion->prepare("SELECT matricula_escolar, nombre, apellido_paterno, apellido_materno, grado, generacion FROM padron_escolar WHERE matricula_escolar = ? LIMIT 1");
$stmt->bind_param("s", $mat);
$stmt->execute();
$fila = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($fila) {
    echo json_encode(['encontrado' => true, 'datos' => $fila]);
} else {
    echo json_encode(['encontrado' => false]);
}