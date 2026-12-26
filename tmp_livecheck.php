<?php
$pdo = new PDO('mysql:host=127.0.1.31;port=3306;dbname=KiberOne', 'root', '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$hash = password_hash('LiveCheck123!', PASSWORD_BCRYPT);
$pdo->prepare('DELETE FROM admins WHERE email = ?')->execute(['livecheck.tmp@example.com']);
$st = $pdo->prepare('INSERT INTO admins (email, first_name, last_name, password, role, email_normalized, must_change, online) VALUES (?, ?, ?, ?, ?, ?, 0, 0)');
$st->execute(['livecheck.tmp@example.com', 'Живая', 'Проверка', $hash, 'admin', 'livecheck.tmp@example.com']);
$id = $pdo->lastInsertId();
echo "temp admin id=$id\n";
foreach ($pdo->query('SELECT DISTINCT role FROM admins') as $r) { echo 'role: ' . $r['role'] . "\n"; }
