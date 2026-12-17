<?php

// Koneksi Database
function getConnection() 
{
    try {
        $host = "localhost";
        $username = "root";
        $db = "";
        $password = "";

        $pdo = new PDO("mysql:host$host;dbname=$db;", $username, $password);

        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return $pdo;
    } catch (PDOException $e) {
        die("Failed: " . $e->getMessage());
    }
}

?>