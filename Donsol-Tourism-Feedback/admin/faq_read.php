<?php
declare(strict_types=1);

require __DIR__ . "/admin_guard.php";
require __DIR__ . "/../api/db.php";

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, "UTF-8"); }

$id = (int)($_GET["id"] ?? 0);
if ($id <= 0) { http_response_code(400); die("Invalid ID"); }

// Mark as read
try{
  $st = db()->prepare("UPDATE faq_questions SET status='read' WHERE id=?");
  $st->execute([$id]);
}catch(Throwable $t){ /* ignore */ }

// Fetch row
$row = null;
try{
  $st = db()->prepare("SELECT * FROM faq_questions WHERE id=? LIMIT 1");
  $st->execute([$id]);
  $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}catch(Throwable $t){
  $row = null;
}

if (!$row) { http_response_code(404); die("Message not found"); }

date_default_timezone_set("Asia/Manila");
$created = (string)($row["created_at"] ?? "");
$dateText = "—";
if ($created) {
  $dt = new DateTime($created, new DateTimeZone("UTC"));
  $dt->setTimezone(new DateTimeZone("Asia/Manila"));
  $dateText = $dt->format("M d, Y h:i A");
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Read FAQ Message · Tourism Admin</title>

  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet">

  <style>
    :root{
      --bg:#f3f6fb;
      --text:#0f172a;
      --muted:#64748b;
      --brand:#2563eb;
    }
    *{box-sizing:border-box}
    body{
      margin:0;
      font-family: system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
      background:var(--bg);
      color:var(--text);
      font-size:13px;
      line-height:1.65;
    }
    .wrap{max-width:980px;margin:18px auto;padding:0 14px;}
    .top{
      display:flex;align-items:center;justify-content:space-between;gap:10px;
      padding-bottom:10px;margin-bottom:12px;border-bottom:1px dashed rgba(15,23,42,.25);
    }
    .title{font-weight:900;font-size:14px;}
    .sub{font-size:11px;color:var(--muted);font-weight:800;margin-top:2px;}
    .actions{display:flex;gap:8px;flex-wrap:wrap}
    .btn{
      display:inline-flex;align-items:center;gap:6px;
      padding:6px 10px;border:1px solid rgba(15,23,42,.2);
      background:#fff;border-radius:4px;
      text-decoration:none;color:var(--text);font-weight:800;font-size:12px;
    }
    .btn span{font-size:18px;color:var(--brand);}
    .k{color:var(--muted);font-weight:900;text-transform:uppercase;font-size:11px;letter-spacing:.25px}
    .sep{border-bottom: 1px dashed rgba(15, 23, 42, .25);margin:10px 0}
    .msg{margin-top:8px;white-space:pre-wrap;font-weight:800}
  </style>
</head>
<body>
  <div class="wrap">

    <div class="top">
      <div>
        <div class="title">Read FAQ Message</div>
        <div class="sub">Marked as Read</div>
      </div>
      <div class="actions">
        <?php
          $to = trim((string)($row["email"] ?? ""));
          $subject = rawurlencode("Re: Donsol Tourism FAQ - " . ($row["topic"] ?? "Inquiry"));
          $quoted = rawurlencode("\n\n--- Original Message ---\n" . ($row["message"] ?? ""));
          $mailto = "mailto:" . rawurlencode($to) . "?subject={$subject}&body={$quoted}";
        ?>
        <a class="btn" href="faq_admin.php">
          <span class="material-symbols-outlined">arrow_back</span> Back
        </a>
        <a class="btn" href="<?= e($mailto) ?>">
          <span class="material-symbols-outlined">reply</span> Reply
        </a>
      </div>
    </div>

    <div class="meta">
      <div><span class="k">Date:</span> <?= e($dateText) ?></div>
      <div><span class="k">Topic:</span> <?= e($row["topic"] ?? "") ?></div>
      <div><span class="k">Name:</span> <?= e($row["name"] ?? "") ?></div>
      <div><span class="k">Email:</span> <?= e($row["email"] ?? "") ?></div>
      <div><span class="k">IP / UA:</span> <?= e(($row["ip_address"] ?? "") . " · " . ($row["user_agent"] ?? "")) ?></div>

      <div class="sep"></div>

      <div class="k">Message:</div>
      <div class="msg"><?= e($row["message"] ?? "") ?></div>
    </div>

  </div>
</body>
</html>


