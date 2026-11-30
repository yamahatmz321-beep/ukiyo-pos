<?php
session_start();
header('Content-Type: application/json');
include '../conexion.php';

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') {
    echo json_encode(['success' => false, 'mensaje' => 'Sin permiso']);
    exit();
}

$id_mesa   = intval($_POST['idMesa'] ?? 0);
$capacidad = intval($_POST['capacidad'] ?? 0);

if ($id_mesa <= 0 || $capacidad <= 0) {
    echo json_encode(['success' => false, 'mensaje' => 'Datos inválidos']);
    exit();
}

$stmt = mysqli_prepare($conn, "UPDATE mesas SET capacidad = ? WHERE idMesa = ?");
mysqli_stmt_bind_param($stmt, 'ii', $capacidad, $id_mesa);

if (mysqli_stmt_execute($stmt)) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'mensaje' => mysqli_error($conn)]);
}
?>
