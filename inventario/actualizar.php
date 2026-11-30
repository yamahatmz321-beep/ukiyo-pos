<?php
session_start();
header('Content-Type: application/json');
include '../conexion.php';

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') {
    echo json_encode(['success' => false, 'mensaje' => 'Sin permiso']);
    exit();
}

$id           = intval($_POST['id'] ?? 0);
$nombre       = trim($_POST['nombre'] ?? '');
$cantidad     = $_POST['cantidad'] ?? '';
$unidad       = trim($_POST['unidad'] ?? '');
$stock_minimo = $_POST['stock_minimo'] ?? '';

if ($id <= 0 || empty($nombre) || $cantidad === '' || empty($unidad) || $stock_minimo === '') {
    echo json_encode(['success' => false, 'mensaje' => 'Datos inválidos']);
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
