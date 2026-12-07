<?php
// Validación de cantidad y stock mínimo del inventario (ingredientes y desechables).
// Regla: la cantidad no puede ser menor que el stock mínimo.
// La misma lógica está en validar_stock.js, pero esta es la que cuenta.

// Convierte a milésimas para comparar sin errores de decimales (38.000 -> 38000)
function aMilesimas($valor) {
    return (int) round((float) $valor * 1000);
}

// Muestra 38.000 como "38" y 1.500 como "1.5"
function formatoCantidad($valor) {
    return rtrim(rtrim(number_format((float) $valor, 3, '.', ''), '0'), '.');
}

// Número válido: no vacío, numérico y no negativo
function esCantidadValida($valor) {
    return $valor !== '' && is_numeric($valor) && (float) $valor >= 0;
}

/**
 * Revisa si la cantidad es menor que el mínimo.
 * $original: ['cantidad' => ..., 'stock_minimo' => ...] de la BD al editar; null al registrar.
 * Regresa '' si se puede guardar, o el mensaje de error.
 */
function errorBajoMinimo($cantidad, $minimo, $unidad, $original = null) {
    $cant = aMilesimas($cantidad);
    $min  = aMilesimas($minimo);

    // Mínimo en 0 = sin restricción; igual al mínimo sí se permite
    if ($min <= 0 || $cant >= $min) {
        return '';
    }

    // Al editar algo que ya estaba bajo: si no cambió ni la cantidad ni el mínimo
    // (solo nombre, unidad o imagen), se permite guardar
    if ($original !== null
        && $cant === aMilesimas($original['cantidad'])
        && $min === aMilesimas($original['stock_minimo'])) {
        return '';
    }

    return 'La cantidad (' . formatoCantidad($cantidad) . ' ' . $unidad . ') no puede ser menor al stock mínimo ('
         . formatoCantidad($minimo) . ' ' . $unidad . ').';
}

// Cuántas recetas (de platillos y de toppings) usan este insumo
function contarUsosEnRecetas($conn, $idInventario) {
    $stmt = mysqli_prepare($conn, "SELECT (SELECT COUNT(*) FROM recetas WHERE idIngrediente = ?)
                                        + (SELECT COUNT(*) FROM topping_ingredientes WHERE idIngrediente = ?) AS usos");
    mysqli_stmt_bind_param($stmt, 'ii', $idInventario, $idInventario);
    mysqli_stmt_execute($stmt);
    $fila = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return (int) $fila['usos'];
}
?>
