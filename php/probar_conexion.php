<?php
declare(strict_types=1);

require __DIR__ . '/conexion.php';

try {
    $pdo = conectar();
    $total = $pdo->query('SELECT COUNT(*) FROM clientes')->fetchColumn();
    echo 'Conexión correcta. Clientes en la base: ' . $total;
} catch (PDOException $excepcion) {
    echo 'Error de conexión: ' . $excepcion->getMessage();
}