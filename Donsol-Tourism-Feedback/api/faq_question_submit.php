<?php
// api/faq_question_submit.php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/db.php"; // must return PDO via db()

function json_out($ok, $extra = []) {
  echo json_encode(array_merge(["ok" => $ok], $extra));
  exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  http_response_code(405);
  json_out(false, ["error" => "Method not allowed"]);
}

// -------- Read + sanitize --------
$topic   = trim((string)($_POST["topic"] ?? ""));
$name    = trim((string)($_POST["name"] ?? ""));
$email   = trim((string)($_POST["email"] ?? ""));
$message = trim((string)($_POST["message"] ?? ""));

// -------- Validate --------
$allowedTopics = ["Whale Shark", "River Cruise & Firefly"];

if ($topic === "" || !in_array($topic, $allowedTopics, true)) {
  http_response_code(422);
  json_out(false, ["error" => "Invalid topic."]);
}

if ($message === "" || mb_strlen($message) < 5) {
  http_response_code(422);
  json_out(false, ["error" => "Please write your question (min 5 characters)."]);
}

if ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
  http_response_code(422);
  json_out(false, ["error" => "Invalid email address."]);
}

// Optional length limits (avoid abuse)
if (mb_strlen($name) > 120) $name = mb_substr($name, 0, 120);
if (mb_strlen($email) > 190) $email = mb_substr($email, 0, 190);
if (mb_strlen($message) > 4000) $message = mb_substr($message, 0, 4000);

// -------- Save to DB --------
try {
  $ip  = $_SERVER["REMOTE_ADDR"] ?? null;
  $ua  = $_SERVER["HTTP_USER_AGENT"] ?? null;

  $st = db()->prepare("
    INSERT INTO faq_questions (topic, name, email, message, ip_address, user_agent)
    VALUES (:topic, :name, :email, :message, :ip, :ua)
  ");

  $st->execute([
    ":topic"   => $topic,
    ":name"    => ($name === "" ? null : $name),
    ":email"   => ($email === "" ? null : $email),
    ":message" => $message,
    ":ip"      => $ip,
    ":ua"      => $ua ? mb_substr($ua, 0, 255) : null
  ]);

  json_out(true, [
    "message" => "✅ Sent! We received your question.",
    "id" => (int)db()->lastInsertId()
  ]);

} catch (Throwable $e) {
  http_response_code(500);
  json_out(false, ["error" => "Server error. Please try again."]);
}
