<?php
// api/admin_feedback_file.php
declare(strict_types=1);

require __DIR__ . "/db.php";
require __DIR__ . "/../admin/admin_guard.php"; // admin-only

$fileId = (int)($_GET["file_id"] ?? 0);
if ($fileId <= 0) { http_response_code(400); die("Invalid file_id"); }

$st = db()->prepare("
  SELECT stored_name, orig_name, mime, size_bytes
  FROM tourism_feedback_files
  WHERE id=?
");
$st->execute([$fileId]);
$f = $st->fetch(PDO::FETCH_ASSOC);
if(!$f){ http_response_code(404); die("File not found"); }

$stored = basename((string)$f["stored_name"]);
$mime   = (string)($f["mime"] ?? "application/octet-stream");
$orig   = (string)($f["orig_name"] ?? $stored);

$path = realpath(__DIR__ . "/../uploads/feedback/" . $stored);
$base = realpath(__DIR__ . "/../uploads/feedback/");

if(!$path || !$base || strpos($path, $base) !== 0 || !is_file($path)){
  http_response_code(404); die("File missing");
}

header("Content-Type: " . $mime);
header('Content-Disposition: inline; filename="'.preg_replace('/[^a-zA-Z0-9_\-\.]/','_', $orig).'"');
header("Content-Length: " . filesize($path));
readfile($path);
exit;
