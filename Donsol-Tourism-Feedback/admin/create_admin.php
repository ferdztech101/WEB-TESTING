<?php
require __DIR__ . "/../api/db.php";

$username = "admin";
$password = "admin123"; // CHANGE AFTER LOGIN
$fullname = "Tourism Administrator";

$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt = db()->prepare("
  INSERT INTO tourism_feedback_admin (username, password_hash, full_name)
  VALUES (?, ?, ?)
");

$stmt->execute([$username, $hash, $fullname]);

echo "Admin created successfully.";
