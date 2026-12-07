<?php
// Detalle de una cuenta de mesa: órdenes ya enviadas (solo lectura) y total acumulado.
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');
include 'conexion.php';
include 'cuentas_funciones.php';

if (!isset($_SESSION['idUsuario'])) {
    echo json_encode(['success' => false, 'mensaje' => 'Sin sesión activa']);
    exit();
}

$idCuenta = intval($_GET['idCuenta'] ?? 0);
$cuenta = $idCuenta > 0 ? detalleCuenta($conn, $idCuenta) : null;

if (!$cuenta) {
    echo json_encode(['success' => false, 'mensaje' => 'La cuenta no existe.']);
    exit();
}

// Si ya se cobró o canceló, el panel debe regresar al mapa
echo json_encode(['success' => true, 'cuenta' => $cuenta]);
?>
