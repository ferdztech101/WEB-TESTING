<?php
require __DIR__ . "/../config.php";
require __DIR__ . "/admin_guard.php";

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

$csrf = (string)($_POST["csrf"] ?? "");
if (empty($_SESSION["csrf_admin"]) || !hash_equals((string)$_SESSION["csrf_admin"], $csrf)) {
  http_response_code(403);
  die("Invalid CSRF token.");
}

$id = (int)($_POST["id"] ?? 0);
if($id <= 0){ http_response_code(400); die("Missing id"); }

// get files first
$fs = db()->prepare("SELECT stored_name FROM tourism_feedback_files WHERE feedback_id=?");
$fs->execute([$id]);
$files = $fs->fetchAll(PDO::FETCH_ASSOC);

$base = realpath(__DIR__ . "/../uploads/feedback");

// delete DB row (files cascade because FK)
$st = db()->prepare("DELETE FROM tourism_feedback WHERE id=?");
$st->execute([$id]);

// delete actual files
if($base){
  foreach($files as $f){
    $p = $base . DIRECTORY_SEPARATOR . basename($f["stored_name"]);
    if(is_file($p)) @unlink($p);
  }
}

header("Location: feedback_admin.php");
exit;
