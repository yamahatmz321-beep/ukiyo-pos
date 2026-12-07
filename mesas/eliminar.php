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

$stmt = mysqli_prepare($conn, "DELETE FROM mesas WHERE idMesa = ?");
mysqli_stmt_bind_param($stmt, 'i', $id);

try {
    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'mensaje' => mysqli_error($conn)]);
    }
} catch (mysqli_sql_exception $e) {
    // 1451: la mesa tiene cuentas (abiertas o en el historial) y no se puede borrar
    if ($e->getCode() == 1451) {
        echo json_encode(['success' => false, 'mensaje' => 'No se puede eliminar esta mesa porque tiene cuentas registradas (abiertas o en el historial de ventas).']);
    } else {
        echo json_encode(['success' => false, 'mensaje' => $e->getMessage()]);
    }
}
?>
