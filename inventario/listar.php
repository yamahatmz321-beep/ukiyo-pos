<?php
session_start();
include '../conexion.php';

if (!isset($_SESSION['idUsuario']) || $_SESSION['rol'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

$totalIngredientes = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM inventario WHERE tipo = 'ingrediente'"))['total'];
$totalDesechables = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM inventario WHERE tipo = 'desechable'"))['total'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ukiyo | Inventario</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../estilos.css">
</head>
<body>

<nav class="navbar-ukiyo">
    <a class="navbar-brand-ukiyo" href="../index.php">
        <div class="brand-icon"><img src="../assets/logo.png" alt="Ukiyo" style="width:36px; height:36px; object-fit:contain;"></div>
        <div class="brand-text">
            <span class="brand-name">UKIYO</span>
            <span class="brand-sub">Restaurante Japonés</span>
        </div>
    </a>
    <div class="nav-right">
        <div class="usuario-badge">
            <div class="avatar"><?php echo strtoupper(substr($_SESSION['nombre'], 0, 1)); ?></div>
            <span class="d-none d-md-inline"><?php echo $_SESSION['nombre']; ?></span>
        </div>
        <a href="../cerrarSesion.php" class="btn-salir"><i class="bi bi-box-arrow-right"></i> Salir</a>
    </div>
</nav>

<div class="inner-content">
    <div class="section-header">
        <a href="../index.php" class="btn-back"><i class="bi bi-arrow-left"></i> Inicio</a>
        <span class="section-title">Inventario</span>
        <a href="../reportes/listado.php?tipo=stock" target="_blank" class="btn-outline-ukiyo ms-auto"><i class="bi bi-exclamation-triangle"></i> Imprimir stock bajo</a>
        <a href="../reportes/listado.php?tipo=inventario" target="_blank" class="btn-ukiyo ms-2"><i class="bi bi-printer"></i> Imprimir inventario</a>
    </div>
    <div class="divider-rojo"></div>

    <div class="opciones-grid" style="padding:0;">
        <div class="opcion-card" onclick="window.location.href='ingredientes.php'">
            <div class="opcion-icon"><i class="bi bi-egg-fried"></i></div>
            <div class="opcion-titulo">Ingredientes</div>
            <div class="opcion-desc">Controla los ingredientes e insumos de cocina. <?php echo $totalIngredientes; ?> registrados.</div>
            <div class="opcion-flecha"><i class="bi bi-arrow-right"></i></div>
        </div>
        <div class="opcion-card" onclick="window.location.href='desechables.php'">
            <div class="opcion-icon"><i class="bi bi-bag-check"></i></div>
            <div class="opcion-titulo">Desechables</div>
            <div class="opcion-desc">Controla platos, bolsas y demás material desechable. <?php echo $totalDesechables; ?> registrados.</div>
            <div class="opcion-flecha"><i class="bi bi-arrow-right"></i></div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js"></script>
</body>
</html>
