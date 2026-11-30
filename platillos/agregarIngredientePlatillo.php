<?php
error_reporting(0);
session_start();
include '../conexion.php';
header('Content-Type: application/json');

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') {
    echo json_encode(['success' => false, 'mensaje' => 'Sin permiso']);
    exit();
}

// La receta puede ser de un platillo o de un topping
$recetaDe = ($_POST['recetaDe'] ?? '') === 'topping' ? 'topping' : 'platillo';
$tabla    = $recetaDe === 'topping' ? 'topping_ingredientes' : 'recetas';
$columna  = $recetaDe === 'topping' ? 'idTopping' : 'idPlatillo';

$idDueno       = intval($_POST[$columna] ?? 0);
$idIngrediente = intval($_POST['idIngrediente'] ?? 0);
$porcion       = $_POST['porcion'] ?? 'unidad';
$cantidad      = floatval($_POST['cantidad'] ?? 0);
$divisiones    = intval($_POST['divisiones'] ?? 0);

if ($idDueno <= 0 || $idIngrediente <= 0 || $cantidad <= 0) {
    echo json_encode(['success' => false, 'mensaje' => 'Selecciona un ingrediente y una cantidad mayor a 0.']);
    exit();
}

// Unidad del ingrediente en inventario
$stmt = mysqli_prepare($conn, "SELECT unidad, cantidad FROM inventario WHERE idInventario = ?");
mysqli_stmt_bind_param($stmt, 'i', $idIngrediente);
mysqli_stmt_execute($stmt);
$ing = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
if (!$ing) {
    echo json_encode(['success' => false, 'mensaje' => 'Ingrediente no encontrado.']);
    exit();
}
$unidad = $ing['unidad'];

// Equivalencias para convertir peso y volumen
$factores = ['g' => 1, 'kg' => 1000, 'ml' => 1, 'l' => 1000];
$peso     = ['g', 'kg'];
$volumen  = ['ml', 'l'];

// Convertir lo capturado a la unidad del inventario
if ($porcion === 'unidad') {
    $cantidadBase = $cantidad;
    $divisiones = null;
} elseif ($porcion === 'pedazo') {
    if (isset($factores[$unidad])) {
        echo json_encode(['success' => false, 'mensaje' => 'Los pedazos solo aplican a ingredientes por pieza.']);
        exit();
    }
    if ($divisiones < 2 || floor($cantidad) != $cantidad) {
        echo json_encode(['success' => false, 'mensaje' => 'Indica en cuántos pedazos se divide (mínimo 2) y cuántos pedazos enteros lleva.']);
        exit();
    }
    $cantidadBase = $cantidad / $divisiones;
} elseif ((in_array($porcion, $peso) && in_array($unidad, $peso)) || (in_array($porcion, $volumen) && in_array($unidad, $volumen))) {
    $cantidadBase = $cantidad * $factores[$porcion] / $factores[$unidad];
    $divisiones = null;
} else {
    echo json_encode(['success' => false, 'mensaje' => 'Esa porción no aplica para un ingrediente en ' . $unidad . '.']);
    exit();
}

$cantidadBase = round($cantidadBase, 4);
if ($cantidadBase <= 0) {
    echo json_encode(['success' => false, 'mensaje' => 'La cantidad es demasiado pequeña.']);
    exit();
}

// La porción no puede superar lo que hay en inventario
if ($cantidadBase > floatval($ing['cantidad'])) {
    echo json_encode(['success' => false, 'mensaje' => 'No hay suficientes ingredientes']);
    exit();
}

// Evitar ingredientes repetidos en la misma receta
$stmt = mysqli_prepare($conn, "SELECT idReceta FROM $tabla WHERE $columna = ? AND idIngrediente = ?");
mysqli_stmt_bind_param($stmt, 'ii', $idDueno, $idIngrediente);
mysqli_stmt_execute($stmt);
if (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
    echo json_encode(['success' => false, 'mensaje' => 'Este ingrediente ya está asignado al ' . $recetaDe . '.']);
    exit();
}

$stmt = mysqli_prepare($conn, "INSERT INTO $tabla ($columna, idIngrediente, cantidad, porcion, cantidad_porcion, divisiones) VALUES (?, ?, ?, ?, ?, ?)");
mysqli_stmt_bind_param($stmt, 'iidsdi', $idDueno, $idIngrediente, $cantidadBase, $porcion, $cantidad, $divisiones);

if (mysqli_stmt_execute($stmt)) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'mensaje' => 'No se pudo agregar el ingrediente.']);
}
?>
