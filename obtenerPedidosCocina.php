<?php
session_start();
header('Content-Type: application/json');
include 'conexion.php';

if (!isset($_SESSION['idUsuario']) || !in_array($_SESSION['rol'], ['chef', 'admin', 'superadmin'])) {
    echo json_encode(['success' => false]);
    exit();
}

$result = mysqli_query($conn, "
    SELECT p.idPedido, p.tipo, p.estado, p.nombre_cliente, p.fechaRegistro,
           m.numero AS numero_mesa
    FROM pedidos p
    LEFT JOIN mesas m ON p.idMesa = m.idMesa
    WHERE p.estado IN ('pendiente', 'preparando')
      AND p.idCuenta IS NULL  -- las órdenes de mesa (cuentas) no van a cocina
    ORDER BY p.idPedido ASC
");

$pedidos = [];
while ($p = mysqli_fetch_assoc($result)) {
    $idP = intval($p['idPedido']);

    // Platillos ordenados por tiempo efectivo: platillo > subcategoría > categoría
    $det = mysqli_query($conn, "
        SELECT pl.nombre, dp.cantidad,
               COALESCE(NULLIF(pl.tiempo_preparacion, 0),
                        NULLIF(s.tiempo_preparacion, 0),
                        NULLIF(c.tiempo_preparacion, 0), 0) AS tiempo
        FROM detalle_pedido dp
        JOIN platillos pl ON dp.idPlatillo = pl.idPlatillo
        LEFT JOIN subcategorias s ON pl.idSubcategoria = s.idSubcategoria
        LEFT JOIN categorias c ON pl.idCategoria = c.idCategoria
        WHERE dp.idPedido = $idP
        ORDER BY COALESCE(NULLIF(pl.tiempo_preparacion, 0),
                          NULLIF(s.tiempo_preparacion, 0),
                          NULLIF(c.tiempo_preparacion, 0), 0) DESC
    ");

    $platillos = [];
    while ($d = mysqli_fetch_assoc($det)) {
        $platillos[] = ['nombre' => $d['nombre'], 'cantidad' => $d['cantidad']];
    }

    // Minutos desde que llegó el pedido
    $minutos = 0;
    if (!empty($p['fechaRegistro'])) {
        $minutos = max(0, floor((time() - strtotime($p['fechaRegistro'])) / 60));
    }

    // Identificador: mesa o nombre de cliente
    if ($p['tipo'] === 'local' && $p['numero_mesa']) {
        $identificador = 'Mesa ' . $p['numero_mesa'];
    } else {
        $identificador = $p['nombre_cliente'] ?: '—';
    }

    $pedidos[] = [
        'idPedido'     => $idP,
        'folio'        => 'UK-' . str_pad($idP, 4, '0', STR_PAD_LEFT),
        'tipo'         => $p['tipo'],
        'estado'       => $p['estado'],
        'identificador'=> $identificador,
        'minutos'      => $minutos,
        'platillos'    => $platillos
    ];
}

echo json_encode(['success' => true, 'pedidos' => $pedidos]);
?>
