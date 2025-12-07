<?php
$DB_HOST = '127.0.0.1';
$DB_NAME = 'lostfound_db'; // ⬅️ CONFIRM THIS NAME EXISTS AND MATCHES YOUR DB
$DB_USER = 'root';        // ⬅️ CONFIRM THIS IS YOUR MySQL USERNAME
$DB_PASS = '';            // ⬅️ CONFIRM THIS IS YOUR MySQL PASSWORD (Often empty for XAMPP/WAMP)

try {
    $pdo = new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8", $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (Exception $e) {
    die('Database connection error: ' . $e->getMessage());
}
?>