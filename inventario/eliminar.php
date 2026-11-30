<?php
session_start();
header('Content-Type: application/json');
include '../conexion.php';

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') {
    echo json_encode(['success' => false, 'mensaje' => 'Sin permiso']);
    exit();
}

$id = intval($_POST['id'] ?? 0);

if ($id <= 0) {
    echo json_encode(['success' => false, 'mensaje' => 'ID inválido']);
    exit();
}

$stmt = mysqli_prepare($conn, "DELETE FROM inventario WHERE idInventario = ?");
mysqli_stmt_bind_param($stmt, 'i', $id);

if (mysqli_stmt_execute($stmt)) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'mensaje' => mysqli_error($conn)]);
}
?>
