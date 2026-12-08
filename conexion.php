<?php
// Configuración por variables de entorno. No guardes contraseñas en el repositorio.
$dbHost = getenv("FERRETERIA_DB_HOST") ?: "localhost";
$dbUser = getenv("FERRETERIA_DB_USER") ?: "root";
$dbPass = getenv("FERRETERIA_DB_PASSWORD") ?: "";
$dbName = getenv("FERRETERIA_DB_NAME") ?: "ferreteria";
$mysqli = new mysqli($dbHost, $dbUser, $dbPass, $dbName);
if ($mysqli->connect_error) {
    die("No se pudo conectar a la base de datos. Revisa la configuración local.");
}
$mysqli->set_charset("utf8mb4");
?>