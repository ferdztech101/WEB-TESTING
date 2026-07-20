<?php
declare(strict_types=1);

header("Content-Type: application/json; charset=utf-8");
header("X-Content-Type-Options: nosniff");

$DEBUG = (isset($_GET["debug"]) && $_GET["debug"] === "1");

require_once __DIR__ . "/db.php";

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
date_default_timezone_set("Asia/Manila");


/* =========================
   Helpers
========================= */
function out(array $payload, int $code = 200): void {
  http_response_code($code);
  echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  exit;
}

function fail(int $code, string $msg, ?string $debug = null): void {
  global $DEBUG;
  if ($debug) error_log("[feedback_submit] " . $debug);
  if ($DEBUG && $debug) out(["ok"=>false,"error"=>$msg,"debug"=>$debug], $code);
  out(["ok"=>false,"error"=>$msg], $code);
}

function s_sub(string $s, int $start, int $len): string {
  return function_exists("mb_substr") ? (string)mb_substr($s, $start, $len) : (string)substr($s, $start, $len);
}

function cleanText($s, int $maxLen): ?string {
  $s = trim((string)$s);
  if ($s === "") return null;
  $tooLong = function_exists("mb_strlen") ? (mb_strlen($s) > $maxLen) : (strlen($s) > $maxLen);
  if ($tooLong) $s = s_sub($s, 0, $maxLen);
  return $s;
}

function safeBasename(string $name): string {
  $base = pathinfo($name, PATHINFO_FILENAME);
  $base = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', (string)$base);
  $base = trim((string)$base, "._-");
  return $base !== "" ? $base : "upload";
}

function ensureDir(string $dir): void {
  if (!is_dir($dir)) {
    if (!mkdir($dir, 0755, true)) {
      fail(500, "Upload folder creation failed.", "mkdir failed: {$dir}");
    }
  }
  if (!is_writable($dir)) {
    fail(500, "Upload folder not writable.", "not writable: {$dir}");
  }
}

function detectMime(string $tmpPath): ?string {
  if (class_exists("finfo")) {
    try {
      $finfo = new finfo(FILEINFO_MIME_TYPE);
      $m = $finfo->file($tmpPath);
      if (is_string($m) && $m !== "") return $m;
    } catch (Throwable $e) {
      error_log("[feedback_submit] finfo error: " . $e->getMessage());
    }
  }
  if (function_exists("mime_content_type")) {
    $m = @mime_content_type($tmpPath);
    if (is_string($m) && $m !== "") return $m;
  }
  return null;
}

function tableExists(PDO $pdo, string $table): bool {
  try {
    $st = $pdo->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1");
    $st->execute([$table]);
    return (bool)$st->fetchColumn();
  } catch (Throwable $e) {
    error_log("[feedback_submit] tableExists error: " . $e->getMessage());
    return false;
  }
}

/* =========================
   Validation
========================= */
if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
  fail(405, "Method not allowed");
}

$email   = trim((string)($_POST["email"] ?? ""));
$privacy = trim((string)($_POST["privacy"] ?? ""));

$reviews  = cleanText($_POST["reviews"] ?? null, 4000);
$suggest  = cleanText($_POST["suggestions"] ?? null, 4000);
$comments = cleanText($_POST["comments"] ?? null, 4000);

$ratingRaw = trim((string)($_POST["rating"] ?? ""));
$rating = null;
if ($ratingRaw !== "") {
  $rating = (int)$ratingRaw;
  if ($rating < 1 || $rating > 5) fail(400, "Rating must be 1 to 5.");
}

if ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) fail(400, "Invalid email.");
if ($privacy !== "Agree") fail(400, "Privacy agreement required.");

/* =========================
   Upload config
========================= */
$maxBytes = 20 * 1024 * 1024; // ✅ safer for Hostinger shared hosting (20MB)

$allowedMimes = [
  "image/jpeg","image/png","image/webp","image/gif",
  "video/mp4","video/quicktime","video/webm",
  "audio/mpeg","audio/wav","audio/ogg","audio/x-wav","audio/mp4"
];

$extMap = [
  "image/jpeg" => "jpg",
  "image/png"  => "png",
  "image/webp" => "webp",
  "image/gif"  => "gif",
  "video/mp4"  => "mp4",
  "video/quicktime" => "mov",
  "video/webm" => "webm",
  "audio/mpeg" => "mp3",
  "audio/wav"  => "wav",
  "audio/x-wav"=> "wav",
  "audio/ogg"  => "ogg",
  "audio/mp4"  => "m4a",
];

/* =========================
   Save DB first (get ID)
========================= */
$pdo = null;
$feedbackId = 0;

try {
  $pdo = db();
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

  $pdo->beginTransaction();

  $stmt = $pdo->prepare("
    INSERT INTO tourism_feedback
     (email, privacy_choice, reviews, suggestions, comments, rating, uploaded_files, ip_address, user_agent, created_at, is_read)
    VALUES
      (:email, :privacy, :reviews, :suggestions, :comments, :rating, NULL, :ip, :ua, NOW(), 0)
  ");

  $stmt->execute([
    ":email"       => $email,
    ":privacy"     => $privacy,
    ":reviews"     => $reviews,
    ":suggestions" => $suggest,
    ":comments"    => $comments,
    ":rating"      => $rating,
    ":ip"          => $_SERVER["REMOTE_ADDR"] ?? null,
    ":ua"          => s_sub((string)($_SERVER["HTTP_USER_AGENT"] ?? ""), 0, 255),
  ]);

  $feedbackId = (int)$pdo->lastInsertId();
  if ($feedbackId <= 0) fail(500, "Failed to create feedback record.", "lastInsertId invalid");

  $pdo->commit();
} catch (Throwable $e) {
  try { if ($pdo && $pdo->inTransaction()) $pdo->rollBack(); } catch (Throwable $e2) {}
  fail(500, "Server error creating feedback.", $e->getMessage());
}

/* =========================
   Upload files into /uploads/feedback/{id}/
   and save to tourism_feedback.uploaded_files JSON
========================= */
$baseUploadDir = __DIR__ . "/../uploads/feedback";
ensureDir($baseUploadDir);

$recordDir = rtrim($baseUploadDir, "/\\") . "/" . $feedbackId;
ensureDir($recordDir);

$savedNames = [];           // ✅ will be stored in uploaded_files (json)
$savedMeta  = [];           // optional response/debug

// IMPORTANT: must be files[] from front-end
if (!empty($_FILES["files"]) && is_array($_FILES["files"]["name"] ?? null)) {
  $count = min(5, count($_FILES["files"]["name"]));

  for ($i = 0; $i < $count; $i++) {
    $err = (int)($_FILES["files"]["error"][$i] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) continue;

    if ($err !== UPLOAD_ERR_OK) {
      // Don't fail whole submission for one file; skip and log
      error_log("[feedback_submit] upload error code={$err} file=" . ($_FILES["files"]["name"][$i] ?? ""));
      continue;
    }

    $tmp  = (string)($_FILES["files"]["tmp_name"][$i] ?? "");
    $size = (int)($_FILES["files"]["size"][$i] ?? 0);
    $orig = (string)($_FILES["files"]["name"][$i] ?? "file");

    if ($tmp === "" || !is_uploaded_file($tmp)) {
      error_log("[feedback_submit] invalid tmp file: {$tmp}");
      continue;
    }

    if ($size <= 0) continue;
    if ($size > $maxBytes) {
      error_log("[feedback_submit] file too large: {$orig} size={$size}");
      continue;
    }

    $mime = detectMime($tmp);
    if (!$mime || !in_array($mime, $allowedMimes, true)) {
      error_log("[feedback_submit] blocked mime: " . ($mime ?? "null") . " file={$orig}");
      continue;
    }

    $ext = $extMap[$mime] ?? "bin";

    // ✅ clean unique filename
    $stored = safeBasename($orig) . "_" . date("Ymd_His") . "_" . bin2hex(random_bytes(5)) . "." . $ext;

    $dest = $recordDir . "/" . $stored;

    if (!move_uploaded_file($tmp, $dest)) {
      error_log("[feedback_submit] move_uploaded_file failed: {$dest}");
      continue;
    }

    // ✅ Store only filename (because your read page uses /uploads/feedback/{id}/file)
    $savedNames[] = $stored;

    $savedMeta[] = [
      "orig_name" => $orig,
      "stored_name" => $stored,
      "mime" => $mime,
      "size_bytes" => filesize($dest) ?: $size,
      "rel_url" => "uploads/feedback/{$feedbackId}/{$stored}",
    ];
  }
}

/* =========================
   Save uploaded_files JSON into tourism_feedback
========================= */
try {
  $pdo = db();
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

  if (!empty($savedNames)) {
    $json = json_encode($savedNames, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $st = $pdo->prepare("UPDATE tourism_feedback SET uploaded_files=? WHERE id=?");
    $st->execute([$json, $feedbackId]);
  }
} catch (Throwable $e) {
  // non-fatal; files are already saved
  error_log("[feedback_submit] failed to update uploaded_files: " . $e->getMessage());
}

/* =========================
   Optional: insert into tourism_feedback_files if table exists
========================= */
try {
  $pdo = db();
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

  if (!empty($savedMeta) && tableExists($pdo, "tourism_feedback_files")) {
    $fs = $pdo->prepare("
      INSERT INTO tourism_feedback_files
        (feedback_id, orig_name, stored_name, mime, size_bytes)
      VALUES
        (:fid, :orig, :stored, :mime, :size)
    ");

    foreach ($savedMeta as $f) {
      $fs->execute([
        ":fid"    => $feedbackId,
        ":orig"   => $f["orig_name"],
        ":stored" => $f["stored_name"],
        ":mime"   => $f["mime"],
        ":size"   => (int)$f["size_bytes"],
      ]);
    }
  }
} catch (Throwable $e) {
  error_log("[feedback_submit] optional files table insert failed: " . $e->getMessage());
}

/* =========================
   Response
========================= */
out([
  "ok" => true,
  "message" => "Feedback submitted successfully.",
  "id" => $feedbackId,
  "files_saved" => count($savedNames),
  "files" => $savedNames, // filenames only
  "debug_files" => $DEBUG ? $savedMeta : null,
]);
