<?php
// Listados para imprimir en hoja carta: stock bajo, inventario, platillos y toppings
session_start();
include '../conexion.php';

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

$titulos = [
    'stock'      => 'Ingredientes en stock bajo',
    'inventario' => 'Listado de inventario',
    'platillos'  => 'Listado de platillos',
    'toppings'   => 'Listado de toppings'
];
$tipo = $_GET['tipo'] ?? '';
if (!isset($titulos[$tipo])) {
    $tipo = 'inventario';
}
$titulo = $titulos[$tipo];

// Ingredientes de cada receta en texto: "Aguacate (0.25 piezas)"
function ingredientesPorReceta($conn, $tabla, $columna) {
    $res = mysqli_query($conn, "SELECT r.$columna AS id, r.cantidad, i.nombre, i.unidad
                                FROM $tabla r JOIN inventario i ON r.idIngrediente = i.idInventario
                                ORDER BY i.nombre");
    $lista = [];
    while ($r = mysqli_fetch_assoc($res)) {
        $lista[$r['id']][] = $r['nombre'] . ' (' . floatval($r['cantidad']) . ' ' . $r['unidad'] . ')';
    }
    return $lista;
}

$filas = [];
$ingredientes = [];

if ($tipo === 'stock' || $tipo === 'inventario') {
    $where = $tipo === 'stock' ? 'WHERE cantidad <= stock_minimo' : '';
    $res = mysqli_query($conn, "SELECT nombre, tipo, cantidad, unidad, stock_minimo FROM inventario $where ORDER BY tipo, nombre");
    while ($r = mysqli_fetch_assoc($res)) {
        $filas[] = $r;
    }
} elseif ($tipo === 'platillos') {
    $res = mysqli_query($conn, "SELECT p.idPlatillo, p.nombre, p.precio, p.disponible, c.nombre AS categoria, s.nombre AS subcategoria
                                FROM platillos p
                                JOIN categorias c ON p.idCategoria = c.idCategoria
                                LEFT JOIN subcategorias s ON p.idSubcategoria = s.idSubcategoria
                                ORDER BY c.nombre, s.nombre, p.nombre");
    while ($r = mysqli_fetch_assoc($res)) {
        $filas[$r['categoria']][] = $r;
    }
    $ingredientes = ingredientesPorReceta($conn, 'recetas', 'idPlatillo');
} else {
    $res = mysqli_query($conn, "SELECT idTopping, nombre, precio, disponible FROM toppings ORDER BY nombre");
    while ($r = mysqli_fetch_assoc($res)) {
        $filas[] = $r;
    }
    $ingredientes = ingredientesPorReceta($conn, 'topping_ingredientes', 'idTopping');
}

$tipoInventario = ['ingrediente' => 'Ingrediente', 'desechable' => 'Desechable'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ukiyo | <?php echo $titulo; ?></title>
    <link rel="stylesheet" href="hoja_carta.css">
</head>
<body>

<div class="barra-acciones">
    <a href="#" onclick="window.close(); return false;">Cerrar</a>
    <button type="button" onclick="window.print()">Imprimir / Guardar PDF</button>
</div>

<main class="hoja">
    <header class="encabezado">
        <img src="../assets/logo.png" alt="Ukiyo">
        <div>
            <h1><?php echo $titulo; ?></h1>
            <div>Ukiyo · Restaurante Japonés</div>
        </div>
        <div class="generado">
            Generado: <?php echo date('d/m/Y H:i'); ?><br>
            Por: <?php echo htmlspecialchars($_SESSION['nombre']); ?>
        </div>
    </header>

    <?php if ($tipo === 'stock' || $tipo === 'inventario'): ?>
    <h2><?php echo count($filas); ?> <?php echo $tipo === 'stock' ? 'productos en o por debajo de su stock mínimo' : 'productos registrados'; ?></h2>
    <table>
        <thead>
            <tr>
                <th>Nombre</th><th>Tipo</th><th class="num">Cantidad</th><th class="num">Stock mínimo</th>
                <th class="num"><?php echo $tipo === 'stock' ? 'Faltan para el mínimo' : 'Estado'; ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($filas)): ?>
            <tr><td colspan="5"><?php echo $tipo === 'stock' ? 'No hay productos en stock bajo.' : 'No hay productos registrados.'; ?></td></tr>
            <?php endif; ?>
            <?php foreach ($filas as $r): ?>
            <?php $bajo = $r['cantidad'] <= $r['stock_minimo']; ?>
            <tr>
                <td><?php echo htmlspecialchars($r['nombre']); ?></td>
                <td><?php echo $tipoInventario[$r['tipo']] ?? htmlspecialchars($r['tipo']); ?></td>
                <td class="num"><?php echo floatval($r['cantidad']) . ' ' . htmlspecialchars($r['unidad']); ?></td>
                <td class="num"><?php echo floatval($r['stock_minimo']) . ' ' . htmlspecialchars($r['unidad']); ?></td>
                <?php if ($tipo === 'stock'): ?>
                <td class="num estado-bajo"><?php echo floatval($r['stock_minimo'] - $r['cantidad']) . ' ' . htmlspecialchars($r['unidad']); ?></td>
                <?php else: ?>
                <td class="num <?php echo $bajo ? 'estado-bajo' : ''; ?>"><?php echo $bajo ? 'Stock bajo' : 'Suficiente'; ?></td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php elseif ($tipo === 'platillos'): ?>
    <?php if (empty($filas)): ?>
    <p>No hay platillos registrados.</p>
    <?php endif; ?>
    <?php foreach ($filas as $categoria => $platillos): ?>
    <h2><?php echo htmlspecialchars($categoria); ?> (<?php echo count($platillos); ?>)</h2>
    <table>
        <thead>
            <tr><th>Platillo</th><th>Subcategoría</th><th style="width:40%;">Ingredientes</th><th class="num">Precio</th><th class="num">Estado</th></tr>
        </thead>
        <tbody>
            <?php foreach ($platillos as $r): ?>
            <tr>
                <td><?php echo htmlspecialchars($r['nombre']); ?></td>
                <td><?php echo htmlspecialchars($r['subcategoria'] ?? '—'); ?></td>
                <td class="texto-chico"><?php echo htmlspecialchars(implode(', ', $ingredientes[$r['idPlatillo']] ?? ['Sin ingredientes asignados'])); ?></td>
                <td class="num">$<?php echo number_format($r['precio'], 2); ?></td>
                <td class="num <?php echo $r['disponible'] ? '' : 'estado-bajo'; ?>"><?php echo $r['disponible'] ? 'Disponible' : 'No disponible'; ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endforeach; ?>

    <?php else: ?>
    <h2><?php echo count($filas); ?> toppings registrados</h2>
    <table>
        <thead>
            <tr><th>Topping</th><th style="width:45%;">Ingredientes</th><th class="num">Precio</th><th class="num">Estado</th></tr>
        </thead>
        <tbody>
            <?php if (empty($filas)): ?>
            <tr><td colspan="4">No hay toppings registrados.</td></tr>
            <?php endif; ?>
            <?php foreach ($filas as $r): ?>
            <tr>
                <td><?php echo htmlspecialchars($r['nombre']); ?></td>
                <td class="texto-chico"><?php echo htmlspecialchars(implode(', ', $ingredientes[$r['idTopping']] ?? ['Sin ingredientes asignados'])); ?></td>
                <td class="num">$<?php echo number_format($r['precio'], 2); ?></td>
                <td class="num <?php echo $r['disponible'] ? '' : 'estado-bajo'; ?>"><?php echo $r['disponible'] ? 'Disponible' : 'No disponible'; ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</main>

</body>
</html>
