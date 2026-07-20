<?php
require __DIR__ . "/../config.php";
require __DIR__ . "/admin_guard.php";

$fid = (int)($_GET["fid"] ?? 0);
if ($fid <= 0) { http_response_code(400); die("Missing fid"); }

$st = db()->prepare("SELECT * FROM tourism_feedback_files WHERE id=?");
$st->execute([$fid]);
$f = $st->fetch(PDO::FETCH_ASSOC);
if(!$f){ http_response_code(404); die("File not found"); }

$base = realpath(__DIR__ . "/../uploads/feedback");
$path = $base . DIRECTORY_SEPARATOR . basename($f["stored_name"]);

if(!$base || !is_file($path)) { http_response_code(404); die("Missing file on disk"); }

header("Content-Type: " . ($f["mime"] ?: "application/octet-stream"));
header("Content-Length: " . filesize($path));
header('Content-Disposition: attachment; filename="' . str_replace('"','', $f["orig_name"]) . '"');
readfile($path);
exit;
