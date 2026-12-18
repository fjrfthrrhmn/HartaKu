<?php

function getConnection(): PDO
{
    $host = 'localhost';
    $db = 'hartaku';
    $username = 'root';
    $password = '';

    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}
