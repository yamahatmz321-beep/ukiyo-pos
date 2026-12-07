<?php
// Cobrar y cerrar la cuenta de una mesa. Cerrar = registrar el pago: no hay cierre sin cobro.
session_start();
header('Content-Type: application/json');
include 'conexion.php';
include 'cuentas_funciones.php';

if (!isset($_SESSION['idUsuario'])) {
    echo json_encode(['success' => false, 'mensaje' => 'Sin sesión activa']);
    exit();
}

$datos = json_decode(file_get_contents('php://input'), true);
if (!$datos) {
    echo json_encode(['success' => false, 'mensaje' => 'Datos inválidos']);
    exit();
}

$idCuenta       = intval($datos['id_cuenta'] ?? 0);
$totalEsperado  = round(floatval($datos['total_esperado'] ?? -1), 2); // el total que vio el empleado
$metodo_pago    = $datos['metodo_pago'] ?? '';
$monto_recibido = isset($datos['monto_recibido']) && $datos['monto_recibido'] !== '' ? floatval($datos['monto_recibido']) : null;
$pagos          = $datos['pagos'] ?? [];
$id_usuario     = $_SESSION['idUsuario'];

$idMesa = $idCuenta > 0 ? mesaDeCuenta($conn, $idCuenta) : 0;
if ($idMesa === 0) {
    echo json_encode(['success' => false, 'mensaje' => 'La cuenta no existe.']);
    exit();
}

mysqli_begin_transaction($conn);

try {
    // Mesa -> cuenta: mientras tanto nadie puede agregar órdenes a esta cuenta
    bloquearCuentaAbierta($conn, $idCuenta, $idMesa);

    // Total real desde la BD (precios guardados en cada orden)
    $cuenta = detalleCuenta($conn, $idCuenta);
    if (empty($cuenta['ordenes'])) {
        throw new Exception('La cuenta no tiene órdenes.');
    }
    $total = $cuenta['total'];

    // Si otra tablet agregó algo después de abrir el cobro, el total ya no es el que vio el empleado
    if (abs($total - $totalEsperado) > 0.01) {
        echo json_encode(['success' => false, 'cuenta_cambio' => true,
            'mensaje' => 'La cuenta cambió mientras cobrabas (ahora es $' . number_format($total, 2) . '). Revisa el total y vuelve a cobrar.']);
        mysqli_rollback($conn);
        exit();
    }

    $pago = prepararPago($metodo_pago, $total, $monto_recibido, $pagos);
    if (isset($pago['error'])) {
        throw new Exception($pago['error']);
    }

    // Misma fecha de pago para la cuenta y todas sus órdenes
    $ahora = mysqli_fetch_row(mysqli_query($conn, "SELECT NOW()"))[0];

    // Repartir el pago entre las órdenes y registrarlo por pedido (como llevar/domicilio)
    $reparto = repartirPago($cuenta['ordenes'], $pago['lineas']);
    $stmtPago = mysqli_prepare($conn, "INSERT INTO pedido_pagos (idPedido, metodo_pago, monto) VALUES (?, ?, ?)");
    $stmtPed  = mysqli_prepare($conn, "UPDATE pedidos SET metodo_pago = ?, fecha_pago = ?, estado = 'entregado', hora_entregado = ? WHERE idPedido = ?");

    foreach ($cuenta['ordenes'] as $o) {
        $idPedido = $o['idPedido'];
        $metodos  = $reparto[$idPedido] ?? [];

        foreach ($metodos as $metodoLinea => $monto) {
            mysqli_stmt_bind_param($stmtPago, 'isd', $idPedido, $metodoLinea, $monto);
            if (!mysqli_stmt_execute($stmtPago)) {
                throw new Exception('Error al guardar el pago.');
            }
        }

        // Método del pedido: el único que le tocó, o "combinado" si le tocaron varios
        $metodoPedido = count($metodos) === 1 ? array_key_first($metodos) : ($metodos ? 'combinado' : $metodo_pago);
        mysqli_stmt_bind_param($stmtPed, 'sssi', $metodoPedido, $ahora, $ahora, $idPedido);
        if (!mysqli_stmt_execute($stmtPed)) {
            throw new Exception('Error al cerrar las órdenes.');
        }
    }

    // Cerrar la cuenta: al dejar de estar 'abierta' la mesa se libera
    $stmtC = mysqli_prepare($conn, "UPDATE cuentas SET estado = 'cobrada', idUsuarioCierre = ?, fechaCierre = ?, total = ?,
                                    metodo_pago = ?, monto_recibido = ?, cambio = ? WHERE idCuenta = ?");
    mysqli_stmt_bind_param($stmtC, 'isdsddi', $id_usuario, $ahora, $total, $metodo_pago, $pago['recibido'], $pago['cambio'], $idCuenta);
    if (!mysqli_stmt_execute($stmtC)) {
        throw new Exception('Error al cerrar la cuenta.');
    }

    mysqli_commit($conn);

    echo json_encode([
        'success'  => true,
        'cuenta'   => $cuenta,
        'total'    => $total,
        'recibido' => $pago['recibido'],
        'cambio'   => $pago['cambio'],
        'lineas'   => $pago['lineas'],
        'fecha'    => $ahora
    ]);

} catch (Exception $e) {
    mysqli_rollback($conn);
    echo json_encode(['success' => false, 'mensaje' => $e->getMessage()]);
}
?>
