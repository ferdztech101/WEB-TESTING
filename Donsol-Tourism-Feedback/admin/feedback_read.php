<?php
declare(strict_types=1);

require __DIR__ . "/admin_guard.php";
require __DIR__ . "/../api/db.php";

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, "UTF-8"); }

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
date_default_timezone_set("Asia/Manila");

// -------------------------
// CSRF
// -------------------------
if (empty($_SESSION["csrf_feedback_admin"])) {
  $_SESSION["csrf_feedback_admin"] = bin2hex(random_bytes(16));
}
$csrf = (string)$_SESSION["csrf_feedback_admin"];

// -------------------------
// Get ID
// -------------------------
$id = (int)($_GET["id"] ?? 0);
if ($id <= 0) {
  http_response_code(400);
  die("Invalid ID.");
}

// -------------------------
// Helpers
// -------------------------
function ratingLabel($r): string {
  $r = (int)$r;
  return match($r){
    1 => "Poor",
    2 => "Below Avg",
    3 => "Average",
    4 => "Good",
    5 => "Impressive",
    default => "—"
  };
}

/**
 * Interpret uploaded_files:
 * - JSON array (["a.jpg","b.png"])
 * - JSON object ({"0":"a.jpg","1":"b.png"}) -> values
 * - CSV ("a.jpg,b.png")
 * - plain string ("a.jpg")
 */
function parseUploads($raw): array {
  if ($raw === null) return [];

  // If BLOB comes as resource or binary, convert to string safely
  if (is_resource($raw)) {
    $raw = stream_get_contents($raw);
  }

  $raw = trim((string)$raw);
  if ($raw === "" || strtolower($raw) === "null") return [];

  // JSON array/object
  if (str_starts_with($raw, "[") || str_starts_with($raw, "{")) {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
      return array_values(array_filter(array_map("strval", array_values($decoded)), fn($x)=>trim($x)!==""));
    }
  }

  // CSV
  if (str_contains($raw, ",")) {
    $parts = array_map("trim", explode(",", $raw));
    return array_values(array_filter($parts, fn($x) => $x !== ""));
  }

  return [$raw];
}

/**
 * Hard sanitize filename/path.
 * - strips null bytes, backslashes
 * - blocks ".."
 */
function safePath(string $p): string {
  $p = str_replace(["\0", "\\", ".."], "", $p);
  $p = trim($p);
  // collapse double slashes
  $p = preg_replace('#/+#', '/', $p) ?? $p;
  return ltrim($p, "/");
}

function isImageFile(string $file): bool {
  $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
  return in_array($ext, ["jpg","jpeg","png","gif","webp"], true);
}

/**
 * Build possible URLs for a file:
 * 1) if DB already contains an absolute path (/Donsol.../uploads/feedback/x.jpg) -> use as-is
 * 2) if DB contains "uploads/feedback/x.jpg" -> prefix "/Donsol-Tourism-Feedback/"
 * 3) prefer per-id folder: /uploads/feedback/{id}/{file}
 * 4) fallback flat: /uploads/feedback/{file}
 */
function buildUploadCandidates(int $id, string $file): array {
  $file = safePath($file);
  if ($file === "") return [];

  // Base web root (project folder)
  // ✅ adjust if your project folder name changes
  $projectRoot = "/Donsol-Tourism-Feedback";

  // Standard upload base
  $webBase = $projectRoot . "/uploads/feedback";

  $candidates = [];

  // if already absolute web path
  if (str_starts_with($file, "http://") || str_starts_with($file, "https://")) {
    $candidates[] = $file;
    return $candidates;
  }
  if (str_starts_with($file, "/")) {
    $candidates[] = $file;
    return $candidates;
  }

  // if stored like "uploads/feedback/xx.jpg"
  if (str_starts_with($file, "uploads/")) {
    $candidates[] = $projectRoot . "/" . $file;
    $candidates[] = "/" . $file; // extra fallback if server is not inside folder
  }

  // per-id folder
  $candidates[] = $webBase . "/" . $id . "/" . $file;

  // flat folder
  $candidates[] = $webBase . "/" . $file;

  // if stored like "16/abc.jpg"
  if (str_contains($file, "/")) {
    $candidates[] = $webBase . "/" . $file;
  }

  // unique
  $candidates = array_values(array_unique($candidates));
  return $candidates;
}

// -------------------------
// Handle POST actions
// -------------------------
$flashOk = "";
$flashErr = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $token = (string)($_POST["csrf"] ?? "");
  if (!hash_equals($csrf, $token)) {
    $flashErr = "Invalid CSRF token.";
  } else {
    $action = (string)($_POST["action"] ?? "");

    if ($action === "delete_feedback") {
      try {
        $st = db()->prepare("DELETE FROM tourism_feedback WHERE id=?");
        $st->execute([$id]);
        header("Location: feedback_admin.php?deleted=1");
        exit;
      } catch (Throwable $t) {
        $flashErr = "Delete failed.";
      }
    }

    if ($action === "mark_unread") {
      try{
        $st = db()->prepare("UPDATE tourism_feedback SET is_read=0 WHERE id=?");
        $st->execute([$id]);
        $flashOk = "Marked as UNREAD.";
      }catch(Throwable $t){
        $flashErr = "Update failed.";
      }
    }
  }
}

// -------------------------
// Fetch record
// -------------------------
$row = null;

try{
  $st = db()->prepare("
    SELECT id, email, reviews, suggestions, comments, rating, uploaded_files, created_at, is_read
    FROM tourism_feedback
    WHERE id=?
    LIMIT 1
  ");
  $st->execute([$id]);
  $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}catch(Throwable $t){
  $row = null;
}

if (!$row) {
  http_response_code(404);
  die("Record not found.");
}

// -------------------------
// Mark as read (auto)
// -------------------------
$isRead = (int)($row["is_read"] ?? 0);
if ($isRead === 0) {
  try{
    $st = db()->prepare("UPDATE tourism_feedback SET is_read=1 WHERE id=?");
    $st->execute([$id]);
    $row["is_read"] = 1;
    $isRead = 1;
  }catch(Throwable $t){
    // non-fatal
  }
}

// Data formatting
$email = (string)($row["email"] ?? "");
$reviews = trim((string)($row["reviews"] ?? ""));
$suggestions = trim((string)($row["suggestions"] ?? ""));
$comments = trim((string)($row["comments"] ?? ""));
$rating = $row["rating"] !== null ? (int)$row["rating"] : null;
$created = (string)($row["created_at"] ?? "");
$dateText = "—";
if ($created) {
  $dt = new DateTime($created, new DateTimeZone("UTC")); // DB is UTC
  $dt->setTimezone(new DateTimeZone("Asia/Manila"));
  $dateText = $dt->format("M d, Y h:i A");
}

$uploads = parseUploads($row["uploaded_files"] ?? "");
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Read Feedback · Tourism Admin</title>

  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet">

  <style>
    :root{
      --bg:#f3f6fb;
      --card:#ffffff;
      --text:#0f172a;
      --muted:#64748b;
      --line:rgba(15,23,42,.10);
      --brand:#2563eb;
      --danger:#ef4444;
      --ok:#16a34a;
      --radius:9px;
      --shadow:0 16px 35px rgba(15,23,42,.08);
    }
    *{box-sizing:border-box}
    body{margin:0;font-family: system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;background:var(--bg);color:var(--text)}
    .layout{display:flex;min-height:100vh}
    .sidebar{
      width:270px;background:#fff;border-right:1px solid var(--line);
      padding:14px;display:flex;flex-direction:column;gap:12px;position:sticky;top:0;height:100vh
    }
    .brand{display:flex;gap:10px;align-items:center;padding:10px;border-radius:12px;background:rgba(37,99,235,.06);border:1px solid rgba(37,99,235,.10)}
    .brand-ic{width:44px;height:44px;border-radius:12px;display:grid;place-items:center;background:#fff;border:1px solid var(--line)}
    .brand-ic span{color:var(--brand);font-size:22px}
    .brand-title{font-weight:900;font-size:16px}
    .brand-sub{font-size:11px;color:var(--muted);font-weight:800;margin-top:2px}
    .who{padding:10px;border-radius:6px;border:1px solid var(--line);background:#fff}
    .who-label{font-size:11px;color:var(--muted);font-weight:800}
    .who-name{font-weight:950;margin-top:2px;font-size:16px}
    .who-user{font-size:11px;color:var(--muted);font-weight:800;margin-top:2px}
    .nav{display:flex;flex-direction:column;gap:8px;padding:6px 0}
    .nav-link{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:6px;text-decoration:none;font-weight:950;font-size:13px;color:var(--text)}
    .nav-link-logout{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:12px;text-decoration:none;font-weight:950;font-size:13px;color:#b91c1c}
    .nav-link span{font-size:20px;color:#334155}
    .nav-link:hover{background:rgba(37,99,235,.06);border:1px solid rgba(37,99,235,.12)}
    .nav-link-logout:hover{background:rgba(37,99,235,.06);border:1px solid rgba(37,99,235,.12)}
    .nav-link.active{background:rgba(37,99,235,.10);border:1px solid rgba(37,99,235,.18)}
    .sb-foot{margin-top:auto;font-size:11px;color:var(--muted);font-weight:800;padding:6px 4px}

    .main{flex:1;min-width:0;padding:18px}
    .topbar{
      display:flex;align-items:center;justify-content:space-between;gap:12px;
      background:#fff;border:1px solid var(--line);border-radius:18px;padding:12px 14px;
      box-shadow:0 12px 26px rgba(15,23,42,.06);position:sticky;top:12px;z-index:20
    }
    .top-left{display:flex;align-items:center;gap:12px;min-width:0}
    .top-title-main{font-weight:950;font-size:16px}
    .top-title-sub{font-size:11px;color:var(--muted);font-weight:800;margin-top:2px}
    .top-right{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
    .pill{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:6px;border:1px solid var(--line);font-weight:900;font-size:12px;background:#fff}
    .pill span{font-size:18px;color:var(--brand)}
    .btn-out{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:6px;border:1px solid rgba(239,68,68,.25);background:rgba(239,68,68,.10);color:#b91c1c;font-weight:950;text-decoration:none;font-size:12px}
    .btn-out:hover{background:rgba(239,68,68,.14)}
    #sbBtn{display:none}
    .iconbtn{width:42px;height:42px;border-radius:7px;border:1px solid var(--line);background:#fff;display:grid;place-items:center;cursor:pointer}
    .iconbtn:hover{background:rgba(37,99,235,.06)}
    .content{width:100%}
    .h1{margin:16px 0 4px;font-size:14px;font-weight:950}
    .p{margin:0 0 12px;color:var(--muted);font-weight:800;font-size:11.5px}

    .card{
      background:#fff;border:1px solid var(--line);border-radius:var(--radius);
      box-shadow:var(--shadow);padding:14px
    }
    .grid{
      display:grid;
      grid-template-columns: 1.1fr .9fr;
      gap:12px;
      margin-top:12px;
    }
    .badge{
      display:inline-flex;align-items:center;gap:6px;padding:6px 10px;border-radius:6px;
      border:1px solid var(--line);font-weight:950;font-size:11px;background:#fff;white-space:nowrap
    }
    .b-blue{border-color:rgba(37,99,235,.22);background:rgba(37,99,235,.08);color:var(--brand)}
    .b-amber{border-color:rgba(245,158,11,.26);background:rgba(245,158,11,.10);color:#b45309}
    .b-gray{border-color:rgba(100,116,139,.20);background:rgba(100,116,139,.08);color:#475569}
    .actions{
      display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:2px
    }
    .btn{
      display:inline-flex;align-items:center;gap:8px;padding: 2px 9px;border-radius:6px;
      border:1px solid rgba(37,99,235,.18);background:rgba(37,99,235,.10);color:#1d4ed8;
      font-weight:950;cursor:pointer;text-decoration:none;font-size:12px
    }
    .btn-secondary{ border-color:var(--line);background:#fff;color:var(--text) }
    .btn-danger{ border-color:rgba(239,68,68,.25);background:rgba(239,68,68,.08);color:#b91c1c }

    .flash-ok{margin-top:10px;color:#166534;font-weight:950}
    .flash-err{margin-top:10px;color:#991b1b;font-weight:950}

    .uploads{ margin-top:10px; display:flex;flex-direction:column;gap:10px }
    .file{
      border:1px solid var(--line);border-radius:14px;background:#fff;padding:12px;
      display:flex;flex-direction:column;gap:10px
    }
    .file-top{display:flex;align-items:center;gap:10px}
    .file-top .ic{color:var(--brand)}
    .file-name{font-weight:950;font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .file-links{font-size:11.5px;color:var(--muted);font-weight:850}
    .file-links a{color:var(--brand);text-decoration:none;font-weight:950}
    .file-links a:hover{text-decoration:underline}

    .rightbox{display:flex;flex-direction:column;gap:12px}

    .status-pill .ic{font-size:18px}
    .ok{color:var(--ok)}
    .unread{color:var(--brand)}

    .sb-dim{position:fixed;inset:0;background:rgba(15,23,42,.35);backdrop-filter:blur(2px);display:none;z-index:40}
    .sb-dim.show{display:block}

    /* SIMPLE MODE DISPLAY */

.field{
  padding:5px 0;
  border:0;
  border-bottom:1px solid var(--line);
  border-radius:0;
  background:transparent;
}

.label{
  font-size:11px;
  color:var(--muted);
  font-weight:900;
  text-transform:uppercase;
  letter-spacing:.25px;
}

.value{
  margin-top:6px;
  font-size:14px;
  font-weight:900; /* ✅ bold email/date */
  color:var(--text);
}

.value.small{
  margin-top:6px;
  font-size:12px;
  font-weight:900;  /* ✅ bold status */
  color:var(--ok);  /* green read */
}

/* ✅ Simple status with icon (keep icon + text, no pill) */
.status-pill{
  display:inline-flex;
  align-items:center;
  gap:6px;
  padding:0;          /* no pill padding */
  border:0;           /* no border */
  border-radius:0;    /* no rounded */
  background:transparent;
  font-weight:900;
  font-size:12px;
  line-height:1;
}

.status-pill .ic{
  font-size:18px;
  line-height:1;
}

.status-pill .ok{ color:var(--ok); }
.status-pill .unread{ color:var(--brand); }


/* message blocks: plain text */
.msg{margin-top:14px}
.msg h3{
  margin:0 0 6px;
  font-size:14px;
  font-weight:950;
  color:var(--text);
  text-decoration: underline;
}

.box{
  border:0;
  border-radius:0;
  background:transparent;
  padding:0;
  font-size:13px;
  font-weight:800;
  color:var(--text);
  line-height:1.5;
  white-space:pre-wrap;
  word-break:break-word;
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
}

.box.empty{
  color:var(--muted);
  font-weight:800;
}

/* ✅ smaller preview images */
.preview-img{
  width:100%;
  max-width:360px;       /* control how small */
  max-height:200px;      /* control height */
  object-fit:contain;
  border-radius:10px;
  border:1px solid rgba(15,23,42,.10);
  background:#f8fafc;
  display:block;
  margin-top:8px;
}

.file img.preview-img{ margin-left:auto; margin-right:auto; }




    @media (max-width: 980px){
      #sbBtn{display:grid}
      .sidebar{
        position:fixed;left:-290px;top:0;height:100vh;z-index:50;
        box-shadow:0 30px 70px rgba(15,23,42,.25);transition:left .22s ease
      }
      .sidebar.open{left:0}
      .main{padding:12px}
      .grid{grid-template-columns:1fr}
    }
  </style>
</head>

<body>
<div class="layout">
  <div class="sb-dim" id="sbDim" aria-hidden="true"></div>

  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <div class="brand-ic"><span class="material-symbols-outlined">shield</span></div>
      <div>
        <div class="brand-title">Tourism Admin</div>
        <div class="brand-sub">Feedback System</div>
      </div>
    </div>

    <div class="who">
      <div class="who-label">Logged in as</div>
      <div class="who-name"><?= e($_SESSION["feedback_admin"]["name"] ?? "Admin") ?></div>
      <div class="who-user"><?= e($_SESSION["feedback_admin"]["username"] ?? "admin") ?></div>
    </div>

    <nav class="nav">
      <a class="nav-link" href="dashboard.php"><span class="material-symbols-outlined">dashboard</span>Dashboard</a>
      <a class="nav-link active" href="feedback_admin.php"><span class="material-symbols-outlined">rate_review</span>Feedback Records</a>
      <a class="nav-link" href="faq_admin.php"><span class="material-symbols-outlined">help</span>FAQ Messages</a>
      <a class="nav-link-logout" href="logout.php"><span class="material-symbols-outlined">logout</span>Logout</a>
    </nav>

    <div class="sb-foot">© <?= date("Y") ?> · Donsol Tourism Office</div>
  </aside>

  <main class="main">
    <header class="topbar">
      <div class="top-left">
        <button class="iconbtn" id="sbBtn" type="button" aria-label="Open menu">
          <span class="material-symbols-outlined">menu</span>
        </button>
        <div>
          <div class="top-title-main">Read Feedback</div>
          <div class="top-title-sub">Full message view + attachment links</div>
        </div>
      </div>

      <div class="top-right">
        <div class="pill"><span class="material-symbols-outlined">person</span><?= e($_SESSION["feedback_admin"]["name"] ?? "Admin") ?></div>
      </div>
    </header>

    <section class="content">
      <h1 class="h1">Feedback #<?= (int)$id ?></h1>
      <p class="p">Opened record is automatically marked as <b>READ</b>.</p>

      <?php if($flashOk !== ""): ?>
        <div class="flash-ok">✅ <?= e($flashOk) ?></div>
      <?php elseif($flashErr !== ""): ?>
        <div class="flash-err">⚠ <?= e($flashErr) ?></div>
      <?php endif; ?>

      <div class="grid">
        <!-- LEFT: main card -->
        <div class="card">
          <div class="actions">
            <a class="btn btn-secondary" href="feedback_admin.php">
              <span class="material-symbols-outlined">arrow_back</span>
              Back to Records
            </a>

            <form method="post" style="margin:0">
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
              <input type="hidden" name="action" value="mark_unread">
              <button class="btn btn-secondary" type="submit" title="Mark as unread so it appears on top again">
                <span class="material-symbols-outlined">mark_email_unread</span>
                Mark Unread
              </button>
            </form>

            <form method="post" style="margin:0" onsubmit="return confirm('Delete this record? This cannot be undone.');">
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
              <input type="hidden" name="action" value="delete_feedback">
              <button class="btn btn-danger" type="submit">
                <span class="material-symbols-outlined">delete</span>
                Delete
              </button>
            </form>
          </div>

          <div class="grid" style="grid-template-columns: 1fr 1fr; margin-top:12px;">
            <div class="field">
              <div class="label">Email</div>
              <div class="value"><?= e($email) ?></div>
            </div>

            <div class="field">
              <div class="label">Date</div>
              <div class="value"><?= e($dateText) ?></div>
              <div class="value small">
                <?= $isRead
                    ? '<span class="status-pill"><span class="material-symbols-outlined ic ok">mark_email_read</span><span class="ok">Read</span></span>'
                    : '<span class="status-pill"><span class="material-symbols-outlined ic unread">mark_email_unread</span><span class="unread">Unread</span></span>' ?>
              </div>
            </div>

            <div class="field" style="grid-column:1 / -1;">
              <div class="label">Rating</div>
              <?php
                $badgeClass = $rating === null ? "b-gray" : ($rating >= 4 ? "b-blue" : "b-amber");
                $badgeText  = $rating === null ? "No rating" : ($rating . " · " . ratingLabel($rating));
              ?>
              <div class="value">
                <span class="badge <?= e($badgeClass) ?>">
                  <span class="material-symbols-outlined" style="font-size:16px;">star</span>
                  <?= e($badgeText) ?>
                </span>
              </div>
            </div>
          </div>

          <div class="msg">
            <h3>Reviews:</h3>
            <div class="box <?= $reviews==="" ? "empty":"" ?>"><?= $reviews==="" ? "—" : e($reviews) ?></div>
          </div>

          <div class="msg">
            <h3>Suggestions:</h3>
            <div class="box <?= $suggestions==="" ? "empty":"" ?>"><?= $suggestions==="" ? "—" : e($suggestions) ?></div>
          </div>

          <div class="msg">
            <h3>Comments:</h3>
            <div class="box <?= $comments==="" ? "empty":"" ?>"><?= $comments==="" ? "—" : e($comments) ?></div>
          </div>
        </div>

        <!-- RIGHT: uploads -->
        <div class="rightbox">
          <div class="card">
            <div class="label">Uploaded Files</div>
            <div class="p" style="margin-top:8px;">Folder: <b>/uploads/feedback/</b> (supports per-id folder & flat)</div>

            <?php if(!$uploads): ?>
              <div class="p" style="margin-top:10px;"><span style="color:var(--muted);font-weight:950;">No uploads.</span></div>
            <?php else: ?>
              <div class="uploads">
                <?php foreach($uploads as $f):
                  $file = trim((string)$f);
                  if ($file === "") continue;

                  $cands = buildUploadCandidates($id, $file);
                  if (!$cands) continue;

                  $mainUrl = $cands[0];
                  $fallbackUrl = $cands[1] ?? $mainUrl;
                  $img = isImageFile($file);
                ?>
                  <div class="file">
                    <div class="file-top">
                      <span class="material-symbols-outlined ic">attach_file</span>
                      <div style="min-width:0;flex:1;">
                        <div class="file-name"><?= e($file) ?></div>
                        <div class="file-links">
                          <a href="<?= e($mainUrl) ?>" target="_blank" rel="noopener">Open</a>
                          <?php if($fallbackUrl !== $mainUrl): ?>
                            <span style="margin:0 6px;">•</span>
                            <a href="<?= e($fallbackUrl) ?>" target="_blank" rel="noopener">Open fallback</a>
                          <?php endif; ?>
                        </div>
                      </div>
                    </div>

                    <?php if($img): ?>
                      <img
                          class="preview-img"
                          src="<?= e($mainUrl) ?>"
                          alt="<?= e($file) ?>"
                          loading="lazy"
                          onerror="this.onerror=null; this.src='<?= e($fallbackUrl) ?>';"
                        />
                      <div class="p" style="margin:0">
                        If preview fails, it automatically tries the fallback path.
                      </div>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>

          <div class="card">
            <div class="label">Record Notes</div>
            <div class="p" style="margin-top:8px;">
              This view marks the record as <b>READ</b> automatically. If you want it to return on top as pending follow-up,
              use <b>Mark Unread</b>.
            </div>
          </div>
        </div>

      </div>

    </section>
  </main>
</div>

<script>
  const sb = document.getElementById("sidebar");
  const sbBtn = document.getElementById("sbBtn");
  const sbDim = document.getElementById("sbDim");

  function openSB(){ sb.classList.add("open"); sbDim.classList.add("show"); }
  function closeSB(){ sb.classList.remove("open"); sbDim.classList.remove("show"); }

  if(sbBtn) sbBtn.addEventListener("click", () => sb.classList.contains("open") ? closeSB() : openSB());
  if(sbDim) sbDim.addEventListener("click", closeSB);
  window.addEventListener("resize", () => { if(window.innerWidth >= 980) closeSB(); });
</script>
</body>
</html>
