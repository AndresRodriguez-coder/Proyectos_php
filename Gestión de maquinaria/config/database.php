<?php
session_start();

$host= 'localhost';
$dbName= 'maquinaria_agricola';
$username = 'root';
$password = '12345';

try{
    $pdo = new PDO("mysql:host=$host;dbname=$dbName", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Could not connect to the database $dbName :" . $e->getMessage());
}