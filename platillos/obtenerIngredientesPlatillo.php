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
$recetaDe = ($_GET['recetaDe'] ?? '') === 'topping' ? 'topping' : 'platillo';
$tabla    = $recetaDe === 'topping' ? 'topping_ingredientes' : 'recetas';
$columna  = $recetaDe === 'topping' ? 'idTopping' : 'idPlatillo';

$idDueno = intval($_GET[$columna] ?? 0);

// Ingredientes asignados a la receta
$sql = "SELECT r.idReceta, r.idIngrediente, r.cantidad, r.porcion, r.cantidad_porcion, r.divisiones, i.nombre, i.unidad, i.imagen
        FROM $tabla r
        JOIN inventario i ON r.idIngrediente = i.idInventario
        WHERE r.$columna = ?
        ORDER BY i.nombre";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $idDueno);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

$ingredientes = [];
while ($row = mysqli_fetch_assoc($resultado)) {
    $ingredientes[] = $row;
}

echo json_encode(['success' => true, 'ingredientes' => $ingredientes]);
?>
