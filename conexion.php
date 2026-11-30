<?php
// Zona horaria del restaurante (PHP y MySQL deben dar la misma fecha)
date_default_timezone_set('America/Mexico_City');

// Valores locales por defecto (XAMPP). La contraseña local va en conexion.local.php,
// que no se sube a git. En Railway se usan las variables de entorno.
$local_password = "";
if (file_exists(__DIR__ . '/conexion.local.php')) {
    include __DIR__ . '/conexion.local.php';
}

$servername = getenv('MYSQLHOST') ?: 'localhost';
$port       = (int)(getenv('MYSQLPORT') ?: 3306);
$username   = getenv('MYSQLUSER') ?: 'root';
$password   = getenv('MYSQLPASSWORD') !== false ? getenv('MYSQLPASSWORD') : $local_password;
$database   = getenv('MYSQLDATABASE') ?: 'Ukiyo';

$conn = mysqli_connect($servername, $username, $password, $database, $port);

if (!$conn) {
    die("Error de conexion: " . mysqli_connect_error());
}

$conn->set_charset("utf8mb4");
$conn->query("SET time_zone = '-06:00'");
?>
