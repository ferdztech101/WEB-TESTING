<?php
// api/admin_feedback_view.php
declare(strict_types=1);

require __DIR__ . "/db.php";
require __DIR__ . "/../admin/admin_guard.php"; // ensure only admin can access

header("Content-Type: application/json; charset=utf-8");

function fail(int $code, string $msg){
  http_response_code($code);
  echo json_encode(["ok"=>false,"error"=>$msg], JSON_UNESCAPED_SLASHES);
  exit;
}

$id = (int)($_GET["id"] ?? 0);
if ($id <= 0) fail(400, "Invalid id.");

$st = db()->prepare("
  SELECT id,email,privacy,reviews,suggestions,comments,rating,ip,user_agent,
         DATE_FORMAT(created_at,'%Y-%m-%d %H:%i:%s') AS created_at
  FROM tourism_feedback
  WHERE id=?
");
$st->execute([$id]);
$f = $st->fetch(PDO::FETCH_ASSOC);
if(!$f) fail(404, "Feedback not found.");

$sf = db()->prepare("
  SELECT id, feedback_id, orig_name, stored_name, mime, size_bytes, created_at
  FROM tourism_feedback_files
  WHERE feedback_id=?
  ORDER BY id ASC
");
$sf->execute([$id]);
$files = $sf->fetchAll(PDO::FETCH_ASSOC);

echo json_encode(["ok"=>true, "feedback"=>$f, "files"=>$files], JSON_UNESCAPED_SLASHES);
