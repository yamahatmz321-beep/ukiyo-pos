<?php
error_reporting(0);
ini_set('display_errors', 0);
session_start();
header('Content-Type: application/json');
include '../conexion.php';

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') {
    echo json_encode(['success' => false, 'mensaje' => 'Sin permiso']);
    exit();
}

$id     = intval($_POST['idCategoria'] ?? 0);
$tiempo = intval($_POST['tiempo'] ?? 0);

if ($id <= 0) {
    echo json_encode(['success' => false, 'mensaje' => 'ID inválido']);
    exit();
}

$stmt = mysqli_prepare($conn, "UPDATE categorias SET tiempo_preparacion = ? WHERE idCategoria = ?");
mysqli_stmt_bind_param($stmt, 'ii', $tiempo, $id);

if (mysqli_stmt_execute($stmt)) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'mensaje' => mysqli_error($conn)]);
}
?>
