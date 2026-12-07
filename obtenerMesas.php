<?php
// Estado actual de las mesas para el mapa del panel de empleado.
// Se lee directo de la BD en cada llamada (la tablet lo consulta cada pocos segundos).
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');
include 'conexion.php';

if (!isset($_SESSION['idUsuario'])) {
    echo json_encode(['success' => false, 'mensaje' => 'Sin sesión activa']);
    exit();
}

// Una mesa está ocupada si tiene una cuenta abierta
$sql = "SELECT m.idMesa, m.numero, m.capacidad, c.idCuenta,
               (SELECT COUNT(*) FROM pedidos p WHERE p.idCuenta = c.idCuenta) AS ordenes
        FROM mesas m
        LEFT JOIN cuentas c ON c.idMesa = m.idMesa AND c.estado = 'abierta'
        ORDER BY m.numero";
$res = mysqli_query($conn, $sql);

$mesas = [];
while ($m = mysqli_fetch_assoc($res)) {
    $mesas[] = [
        'idMesa'    => (int) $m['idMesa'],
        'numero'    => (int) $m['numero'],
        'capacidad' => (int) $m['capacidad'],
        'ocupada'   => $m['idCuenta'] !== null,
        'idCuenta'  => $m['idCuenta'] !== null ? (int) $m['idCuenta'] : null,
        'ordenes'   => (int) $m['ordenes']
    ];
}

echo json_encode(['success' => true, 'mesas' => $mesas]);
?>
