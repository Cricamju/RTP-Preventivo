<?php
// config/database.php

// Cargar variables desde .env
$envPath = dirname(__DIR__) . '/.env';
if (file_exists($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $_ENV[trim($key)] = trim($value);
    }
}

$host      = $_ENV['DB_HOST'] ?? '10.10.31.207';
$port      = $_ENV['DB_PORT'] ?? '5433';
$dbLocal   = $_ENV['DB_NAME'] ?? 'db_postgres';
$dbStaging = $_ENV['DB_STAGING_NAME'] ?? 'staging_rtp';
$user      = $_ENV['DB_USER'] ?? 'postgres';
$pass      = $_ENV['DB_PASSWORD'] ?? '@r#t1P-117desa@rrollo';

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
];

try {
    // 1. Conexión del sistema (Login y gestión de usuarios)
    $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$dbLocal;", $user, $pass, $options);

    // Mantener verificación de tabla usuarios en db_postgres
    $queryUsuarios = "
        CREATE TABLE IF NOT EXISTS usuarios (
            id SERIAL PRIMARY KEY,
            username VARCHAR(50) UNIQUE NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            rol VARCHAR(20) NOT NULL,
            correo_institucional VARCHAR(150) UNIQUE,
            nombre_completo VARCHAR(150),
            adscripcion VARCHAR(100),
            categoria_puesto VARCHAR(100),
            activo BOOLEAN DEFAULT TRUE NOT NULL,
            intentos_fallidos INT DEFAULT 0 NOT NULL,
            bloqueado_hasta TIMESTAMP WITHOUT TIME ZONE
        );
    ";
    $pdo->exec($queryUsuarios);

} catch (\PDOException $e) {
    die("Error crítico de conexión a PostgreSQL: " . $e->getMessage());
}

try {
    // Conexión operativa (Control de Odómetros: RTP + Metrobús)
    $pdoStaging = new PDO("pgsql:host=$host;port=$port;dbname=$dbStaging;", $user, $pass, $options);
} catch (\PDOException $e) {
    $pdoStaging = null;
    error_log('No se pudo conectar a la base operativa de Odómetro: ' . $e->getMessage());
}