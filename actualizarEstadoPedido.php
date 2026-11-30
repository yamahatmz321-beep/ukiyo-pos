<?php
error_reporting(0);
ini_set('display_errors', 0);
session_start();
header('Content-Type: application/json');
include 'conexion.php';

if (!isset($_SESSION['idUsuario'])) {
    echo json_encode(['success' => false, 'mensaje' => 'Sin sesión activa']);
    exit();
}

$datos = json_decode(file_get_contents('php://input'), true);

if (!$datos || empty($datos['idPedido']) || empty($datos['estado'])) {
    echo json_encode(['success' => false, 'mensaje' => 'Datos inválidos']);
    exit();
}

$idPedido = intval($datos['idPedido']);
$estado   = $datos['estado'];

if (!in_array($estado, ['preparando', 'listo'])) {
    echo json_encode(['success' => false, 'mensaje' => 'Estado no válido']);
    exit();
}

// Actualizar estado y registrar hora según el estado
if ($estado === 'preparando') {
    $sql = "UPDATE pedidos SET estado = 'preparando', hora_preparacion = NOW() WHERE idPedido = ?";
} else {
    $sql = "UPDATE pedidos SET estado = 'listo', hora_listo = NOW() WHERE idPedido = ?";
}

try {
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $idPedido);
    mysqli_stmt_execute($stmt);
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'mensaje' => $e->getMessage()]);
}
?>
