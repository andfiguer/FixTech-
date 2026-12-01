<?php
declare(strict_types=1);

function conectar(): PDO
{
    $host = '127.0.0.1';
    $puerto = 3306;
    $baseDatos = 'gestor_reparaciones';
    $usuario = 'root';
    $clave = '';

    return new PDO(
        "mysql:host=$host;port=$puerto;dbname=$baseDatos;charset=utf8mb4",
        $usuario,
        $clave,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
}