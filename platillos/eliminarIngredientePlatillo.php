<?php
error_reporting(0);
session_start();
include '../conexion.php';
header('Content-Type: application/json');

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') {
    echo json_encode(['success' => false, 'mensaje' => 'Sin permiso']);
    exit();
}

$tabla = ($_POST['recetaDe'] ?? '') === 'topping' ? 'topping_ingredientes' : 'recetas';
$idReceta = intval($_POST['idReceta'] ?? 0);

if ($idReceta <= 0) {
    echo json_encode(['success' => false, 'mensaje' => 'Ingrediente no válido.']);
    exit();
}

$stmt = mysqli_prepare($conn, "DELETE FROM $tabla WHERE idReceta = ?");
mysqli_stmt_bind_param($stmt, 'i', $idReceta);

if (mysqli_stmt_execute($stmt)) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'mensaje' => 'No se pudo eliminar el ingrediente.']);
}
?>
