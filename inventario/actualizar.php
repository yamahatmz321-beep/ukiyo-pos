<?php
session_start();
header('Content-Type: application/json');
include '../conexion.php';
require_once 'validar_stock.php';

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') {
    echo json_encode(['success' => false, 'mensaje' => 'Sin permiso']);
    exit();
}

$id           = intval($_POST['id'] ?? 0);
$nombre       = trim($_POST['nombre'] ?? '');
$cantidad     = $_POST['cantidad'] ?? '';
$unidad       = trim($_POST['unidad'] ?? '');
$stock_minimo = trim($_POST['stock_minimo'] ?? '');
$cantidad     = trim($cantidad);
$minimoVacio  = $stock_minimo === '';

// Stock mínimo vacío = sin restricción
if ($minimoVacio) {
    $stock_minimo = '0';
}

if ($id <= 0 || empty($nombre) || $cantidad === '' || empty($unidad)) {
    echo json_encode(['success' => false, 'mensaje' => 'Datos inválidos']);
    exit();
}

if (!esCantidadValida($cantidad) || !esCantidadValida($stock_minimo)) {
    echo json_encode(['success' => false, 'mensaje' => 'La cantidad y el stock mínimo deben ser números iguales o mayores a 0.']);
    exit();
}

// Valores actuales en la BD (excepción "no cambió cantidad ni mínimo" y cambio de unidad)
$stmtAct = mysqli_prepare($conn, "SELECT cantidad, stock_minimo, unidad FROM inventario WHERE idInventario = ?");
mysqli_stmt_bind_param($stmtAct, 'i', $id);
mysqli_stmt_execute($stmtAct);
$actual = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtAct));

if (!$actual) {
    echo json_encode(['success' => false, 'mensaje' => 'El registro ya no existe.']);
    exit();
}

$cambioUnidad = $unidad !== $actual['unidad'];

if ($cambioUnidad) {
    // Las recetas guardan la cantidad en la unidad actual; cambiarla haría que se descuente mal
    $usos = contarUsosEnRecetas($conn, $id);
    if ($usos > 0) {
        echo json_encode(['success' => false, 'mensaje' => 'No se puede cambiar la unidad de ' . $actual['unidad'] . ' a ' . $unidad
            . ': este ingrediente se usa en ' . $usos . ' receta(s) de platillos o toppings con cantidades en ' . $actual['unidad']
            . '. Si se cambia, el inventario se descontaría mal. Quítalo primero de esas recetas.']);
        exit();
    }
    // Sin recetas sí se permite, pero el mínimo debe capturarse de nuevo en la nueva unidad
    if ($minimoVacio) {
        echo json_encode(['success' => false, 'mensaje' => 'Cambiaste la unidad: captura de nuevo el stock mínimo en ' . $unidad . '.']);
        exit();
    }
}

// La cantidad no puede ser menor al mínimo (se revisa antes de subir la imagen).
// Si cambió la unidad, la excepción "no cambió nada" no aplica: los números son nuevos.
$errorStock = errorBajoMinimo($cantidad, $stock_minimo, $unidad, $cambioUnidad ? null : $actual);
if ($errorStock !== '') {
    echo json_encode(['success' => false, 'mensaje' => $errorStock]);
    exit();
}

// Imagen nueva opcional: validar extensión y tamaño
$imagenNueva = NULL;
$errorImagen = $_FILES['imagen']['error'] ?? UPLOAD_ERR_NO_FILE;

if ($errorImagen === UPLOAD_ERR_INI_SIZE || $errorImagen === UPLOAD_ERR_FORM_SIZE) {
    echo json_encode(['success' => false, 'mensaje' => 'La imagen no debe superar 2MB.']);
    exit();
} elseif ($errorImagen === UPLOAD_ERR_OK) {
    $extension = strtolower(pathinfo($_FILES['imagen']['name'], PATHINFO_EXTENSION));

    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp'])) {
        echo json_encode(['success' => false, 'mensaje' => 'Solo se permiten imágenes JPG, PNG o WEBP.']);
        exit();
    }
    if ($_FILES['imagen']['size'] > 2 * 1024 * 1024) {
        echo json_encode(['success' => false, 'mensaje' => 'La imagen no debe superar 2MB.']);
        exit();
    }

    $carpeta = '../uploads/ingredientes/';
    if (!is_dir($carpeta)) {
        mkdir($carpeta, 0755, true);
    }
    $imagenNueva = uniqid('ingrediente_') . '.' . $extension;

    if (!move_uploaded_file($_FILES['imagen']['tmp_name'], $carpeta . $imagenNueva)) {
        echo json_encode(['success' => false, 'mensaje' => 'Error al subir la imagen.']);
        exit();
    }
} elseif ($errorImagen !== UPLOAD_ERR_NO_FILE) {
    echo json_encode(['success' => false, 'mensaje' => 'Error al subir la imagen.']);
    exit();
}

if ($imagenNueva) {
    // Guardar la imagen anterior para borrarla después
    $stmtImg = mysqli_prepare($conn, "SELECT imagen FROM inventario WHERE idInventario = ?");
    mysqli_stmt_bind_param($stmtImg, 'i', $id);
    mysqli_stmt_execute($stmtImg);
    $anterior = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtImg));

    $stmt = mysqli_prepare($conn, "UPDATE inventario SET nombre = ?, cantidad = ?, unidad = ?, stock_minimo = ?, imagen = ? WHERE idInventario = ?");
    mysqli_stmt_bind_param($stmt, 'sdsdsi', $nombre, $cantidad, $unidad, $stock_minimo, $imagenNueva, $id);
} else {
    // Sin imagen nueva se conserva la actual
    $stmt = mysqli_prepare($conn, "UPDATE inventario SET nombre = ?, cantidad = ?, unidad = ?, stock_minimo = ? WHERE idInventario = ?");
    mysqli_stmt_bind_param($stmt, 'sdsdi', $nombre, $cantidad, $unidad, $stock_minimo, $id);
}

if (mysqli_stmt_execute($stmt)) {
    // Borrar la imagen anterior del servidor
    if ($imagenNueva && !empty($anterior['imagen']) && file_exists('../uploads/ingredientes/' . $anterior['imagen'])) {
        unlink('../uploads/ingredientes/' . $anterior['imagen']);
    }
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'mensaje' => mysqli_error($conn)]);
}
?>
