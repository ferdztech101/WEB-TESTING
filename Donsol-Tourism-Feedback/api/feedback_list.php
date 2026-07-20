<?php
// api/feedback_list.php
declare(strict_types=1);
require __DIR__ . "/db.php";
header("Content-Type: application/json; charset=utf-8");

$limit = (int)($_GET["limit"] ?? 30);
if ($limit < 1) $limit = 30;
if ($limit > 200) $limit = 200;

$st = db()->prepare("SELECT * FROM tourism_feedback ORDER BY id DESC LIMIT ?");
$st->bindValue(1, $limit, PDO::PARAM_INT);
$st->execute();

echo json_encode([
  "ok" => true,
  "rows" => $st->fetchAll()
], JSON_UNESCAPED_SLASHES);
