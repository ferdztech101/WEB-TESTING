<?php
declare(strict_types=1);

require __DIR__ . "/admin_guard.php";
require __DIR__ . "/../api/db.php";

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, "UTF-8"); }

// -------------------------
// CSRF (for delete)
// -------------------------
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
date_default_timezone_set("Asia/Manila");
if (empty($_SESSION["csrf_feedback_admin"])) {
  $_SESSION["csrf_feedback_admin"] = bin2hex(random_bytes(16));
}
$csrf = (string)$_SESSION["csrf_feedback_admin"];

// -------------------------
// Optional flash query flags
// -------------------------
$deletedFlag = ((string)($_GET["deleted"] ?? "") === "1");

// -------------------------
// Filters
// -------------------------
$q = trim((string)($_GET["q"] ?? ""));
$ratingFilter = trim((string)($_GET["rating"] ?? "all")); // all | none | 1..5
$statusFilter = trim((string)($_GET["status"] ?? "all")); // all | unread | read

$page = (int)($_GET["page"] ?? 1);
if ($page < 1) $page = 1;

$perPage = 12;
$offset = ($page - 1) * $perPage;

// Build WHERE
$where = [];
$args  = [];

if ($q !== "") {
  $where[] = "(email LIKE ? OR reviews LIKE ? OR suggestions LIKE ? OR comments LIKE ?)";
  $like = "%" . $q . "%";
  array_push($args, $like, $like, $like, $like);
}

if ($ratingFilter !== "" && $ratingFilter !== "all") {
  if ($ratingFilter === "none") {
    $where[] = "(rating IS NULL)";
  } else {
    $rf = (int)$ratingFilter;
    if ($rf >= 1 && $rf <= 5) {
      $where[] = "(rating = ?)";
      $args[] = $rf;
    }
  }
}

if ($statusFilter === "unread") {
  $where[] = "(is_read = 0)";
} elseif ($statusFilter === "read") {
  $where[] = "(is_read = 1)";
}

$whereSQL = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// -------------------------
// Count total
// -------------------------
$total = 0;
try{
  $st = db()->prepare("SELECT COUNT(*) FROM tourism_feedback $whereSQL");
  $st->execute($args);
  $total = (int)$st->fetchColumn();
}catch(Throwable $t){
  $total = 0;
}

$totalPages = (int)max(1, ceil($total / $perPage));
if ($page > $totalPages) { $page = $totalPages; $offset = ($page-1)*$perPage; }

// -------------------------
// Fetch rows
// -------------------------
$rows = [];
try{
  $sql = "
    SELECT id, email, rating, created_at, is_read
    FROM tourism_feedback
    $whereSQL
    ORDER BY is_read ASC, created_at DESC, id DESC
    LIMIT $perPage OFFSET $offset
  ";
  $st = db()->prepare($sql);
  $st->execute($args);
  $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}catch(Throwable $t){
  $rows = [];
}

// Helpers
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
function buildUrl(array $overrides = []): string {
  $params = $_GET;
  foreach($overrides as $k=>$v){
    if ($v === null) unset($params[$k]);
    else $params[$k] = $v;
  }
  $qs = http_build_query($params);
  return "feedback_admin.php" . ($qs ? ("?" . $qs) : "");
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Feedback Records · Tourism Admin</title>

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
      --radius:7px;
      --shadow:0 16px 35px rgba(15,23,42,.08);
    }
    *{box-sizing:border-box}
    body{margin:0;font-family: system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;background:var(--bg);color:var(--text)}
    .layout{display:flex;min-height:100vh}
    .sidebar{
      width:270px;background:#fff;border-right:1px solid var(--line);
      padding:14px;display:flex;flex-direction:column;gap:12px;position:sticky;top:0;height:100vh
    }
    .brand{display:flex;gap:10px;align-items:center;padding:10px;border-radius:8px;background:rgba(37,99,235,.06);border:1px solid rgba(37,99,235,.10)}
    .brand-ic{width:44px;height:44px;border-radius:6px;display:grid;place-items:center;background:#fff;border:1px solid var(--line)}
    .brand-ic span{color:var(--brand);font-size:22px}
    .brand-title{font-weight:900;font-size:16px}
    .brand-sub{font-size:11px;color:var(--muted);font-weight:800;margin-top:2px}
    .who{padding:10px;border-radius:8px;border:1px solid var(--line);background:#fff}
    .who-label{font-size:11px;color:var(--muted);font-weight:800}
    .who-name{font-weight:950;margin-top:2px;font-size:16px}
    .who-user{font-size:11px;color:var(--muted);font-weight:800;margin-top:2px}
    .nav{display:flex;flex-direction:column;gap:8px;padding:6px 0}
    .nav-link{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:12px;text-decoration:none;font-weight:900;font-size:13px;color:var(--text)}
    .nav-link-logout{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:12px;text-decoration:none;font-weight:900;font-size:13px;color:#b91c1c}
    .nav-link span{font-size:20px;color:#334155}
    .nav-link:hover{background:rgba(37,99,235,.06);border:1px solid rgba(37,99,235,.12)}
    .nav-link-logout:hover{background:rgba(37,99,235,.06);border:1px solid rgba(37,99,235,.12)}
    .nav-link.active{background:rgba(37,99,235,.10);border:1px solid rgba(37,99,235,.18)}
    .sb-foot{margin-top:auto;font-size:11px;color:var(--muted);font-weight:800;padding:6px 4px}

    .main{flex:1;min-width:0;padding:18px}
    .topbar{
      display:flex;align-items:center;justify-content:space-between;gap:12px;
      background:#fff;border:1px solid var(--line);border-radius:8px;padding:12px 14px;
      box-shadow:0 12px 26px rgba(15,23,42,.06);position:sticky;top:12px;z-index:20
    }
    .top-left{display:flex;align-items:center;gap:12px;min-width:0}
    .top-title-main{font-weight:950;font-size:16px}
    .top-title-sub{font-size:11px;color:var(--muted);font-weight:800;margin-top:2px}
    .top-right{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
    .pill{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:7px;border:1px solid var(--line);font-weight:900;font-size:12px;background:#fff}
    .pill span{font-size:18px;color:var(--brand)}
    .btn-out{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:7px;border:1px solid rgba(239,68,68,.25);background:rgba(239,68,68,.10);color:#b91c1c;font-weight:950;text-decoration:none;font-size:12px}
    .btn-out:hover{background:rgba(239,68,68,.14)}

    #sbBtn{display:none}
    .iconbtn{width:42px;height:42px;border-radius:6px;border:1px solid var(--line);background:#fff;display:grid;place-items:center;cursor:pointer}
    .iconbtn:hover{background:rgba(37,99,235,.06)}

    .content{width:100%}
    .h1{margin:16px 0 4px;font-size:14px;font-weight:950}
    .p{margin:0 0 12px;color:var(--muted);font-weight:800;font-size:11.5px}

    .toolbar{display:flex;gap:10px;flex-wrap:wrap;margin:12px 0}
    .searchbar{display:flex;gap:10px;flex-wrap:wrap;width:100%}
    .input{min-width:100px;display:flex;align-items:center;gap:8px;background:#fff;border:1px solid var(--line);border-radius:6px;padding:8px 12px}
    .input input{width:100%;border:0;outline:none;font-size:12px;background:transparent}
    .select{display:flex;align-items:center;gap:8px;padding:8px 12px;border-radius:6px;border:1px solid var(--line);background:#fff;font-weight:900;font-size:12px}
    .select select{border:0;outline:none;background:transparent;font-weight:900;font-size:12px}
    .btn{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:6px;border:1px solid rgba(37,99,235,.18);background:rgba(37,99,235,.10);color:#1d4ed8;font-weight:950;cursor:pointer;text-decoration:none;font-size:12px}
    .btn-sm{display:inline-flex;align-items:center;gap:8px;padding:7px 10px;border-radius:5px;border:1px solid var(--line);background:#fff;font-weight:950;cursor:pointer;text-decoration:none;font-size:12px}

    .table-wrap{
      width:100%;
      background:#fff;border:1px solid var(--line);border-radius:var(--radius);
      box-shadow:var(--shadow);overflow:auto
    }
    table{width:100%;border-collapse:collapse;min-width:1050px}
    thead th{
      text-align:left;font-size:10.5px;letter-spacing:.25px;text-transform:uppercase;
      color:var(--muted);padding:12px;border-bottom:1px solid var(--line);
      background:rgba(37,99,235,.05);white-space:nowrap
    }
    tbody td{padding:11px 12px;border-bottom:1px solid rgba(15,23,42,.07);font-size:12px;font-weight:750;vertical-align:top}
    tbody tr:hover{background:rgba(37,99,235,.03)}
    .rowlink{cursor:pointer}
    .unread{background:rgba(37,99,235,.06)}
    .unread td{font-weight:900}
    .badge{display:inline-flex;align-items:center;gap:6px;font-weight:950;font-size:11px;background:#fff;white-space:nowrap}
    .b-blue{color:#f59e0b;}
    .b-amber{border-color:rgba(245,158,11,.26);background:rgba(245,158,11,.10);color:#b45309}
    .b-gray{border-color:rgba(100,116,139,.20);background:rgba(100,116,139,.08);color:#475569}
    .muted{color:var(--muted);font-weight:800;font-size:11px}

    .pager{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-top:12px}
    .nums{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
    .pagebtn{padding:7px 10px;border-radius:6px;border:1px solid var(--line);background:#fff;font-weight:950;text-decoration:none;color:var(--text);font-size:12px}
    .pagebtn.active{background:rgba(37,99,235,.12);border-color:rgba(37,99,235,.22);color:var(--brand)}

    /* Mobile drawer */
    .sb-dim{position:fixed;inset:0;background:rgba(15,23,42,.35);backdrop-filter:blur(2px);display:none;z-index:40}
    .sb-dim.show{display:block}

    @media (max-width: 980px){
      #sbBtn{display:grid}
      .sidebar{
        position:fixed;left:-290px;top:0;height:100vh;z-index:50;
        box-shadow:0 30px 70px rgba(15,23,42,.25);transition:left .22s ease
      }
      .sidebar.open{left:0}
      .main{padding:12px}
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
          <div class="top-title-main">Feedback Records</div>
          <div class="top-title-sub">Unread tracking + click to read</div>
        </div>
      </div>

      <div class="top-right">
        <div class="pill"><span class="material-symbols-outlined">person</span><?= e($_SESSION["feedback_admin"]["name"] ?? "Admin") ?></div>
      </div>
    </header>

    <section class="content">
      <h1 class="h1">Feedback Records</h1>
      <p class="p">Total found: <b><?= (int)$total ?></b></p>

      <?php if($deletedFlag): ?>
        <div class="p" style="color:#166534;font-weight:950;">✅ Deleted successfully.</div>
      <?php endif; ?>

      <div class="toolbar">
        <form class="searchbar" id="filterForm" method="get" action="feedback_admin.php">
          <div class="input">
            <span class="material-symbols-outlined" style="color:var(--muted);font-size:18px;">search</span>
            <input id="qInput" name="q" value="<?= e($q) ?>" placeholder="Search email, reviews, suggestions, comments..." />
          </div>

          <div class="select">
            <span class="material-symbols-outlined" style="font-size:18px;color:var(--muted);">star</span>
            <select id="ratingSelect" name="rating">
              <option value="all"  <?= $ratingFilter==="all" ? "selected":"" ?>>All ratings</option>
              <option value="none" <?= $ratingFilter==="none" ? "selected":"" ?>>No rating</option>
              <option value="5"    <?= $ratingFilter==="5" ? "selected":"" ?>>5 stars</option>
              <option value="4"    <?= $ratingFilter==="4" ? "selected":"" ?>>4 stars</option>
              <option value="3"    <?= $ratingFilter==="3" ? "selected":"" ?>>3 stars</option>
              <option value="2"    <?= $ratingFilter==="2" ? "selected":"" ?>>2 stars</option>
              <option value="1"    <?= $ratingFilter==="1" ? "selected":"" ?>>1 star</option>
            </select>
          </div>

          <div class="select">
            <span class="material-symbols-outlined" style="font-size:18px;color:var(--muted);">mark_email_unread</span>
            <select id="statusSelect" name="status">
              <option value="all"    <?= $statusFilter==="all" ? "selected":"" ?>>All</option>
              <option value="unread" <?= $statusFilter==="unread" ? "selected":"" ?>>Unread</option>
              <option value="read"   <?= $statusFilter==="read" ? "selected":"" ?>>Read</option>
            </select>
          </div>

          <a class="btn-sm" href="feedback_admin.php">
            <span class="material-symbols-outlined" style="font-size:18px;">refresh</span>
            Reset
          </a>
        </form>
      </div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th style="width:60px;">No.</th>
              <th style="width:230px;">Date</th>
              <th style="width:340px;">Email</th>
              <th style="width:190px;">Rating</th>
              <th style="width:180px;">Status</th>
            </tr>
          </thead>
          <tbody>
          <?php if(!$rows): ?>
            <tr><td colspan="5" style="padding:16px;color:var(--muted);font-weight:900;">No records found.</td></tr>
          <?php else: ?>
            <?php
              $rowNoStart = ($page - 1) * $perPage;
              foreach($rows as $idx=>$r):
                $id = (int)$r["id"];
                $rowNo = $rowNoStart + $idx + 1;

                $rating = $r["rating"] !== null ? (int)$r["rating"] : null;
                $badgeClass = $rating === null ? "b-gray" : ($rating >= 4 ? "b-blue" : "b-amber");
                $badgeText  = $rating === null ? "No rating" : ($rating . " · " . ratingLabel($rating));

                $created = (string)($r["created_at"] ?? "");
                $dateText = "—";
                  if ($created) {
                    $dt = new DateTime($created, new DateTimeZone("UTC")); // DB time
                    $dt->setTimezone(new DateTimeZone("Asia/Manila"));     // display time
                    $dateText = $dt->format("M d, Y h:i A");
                  }

                $isRead = (int)($r["is_read"] ?? 0);
                $statusText = $isRead ? "Read" : "Unread";
                $statusIcon = $isRead ? "mark_email_read" : "mark_email_unread";

                $trClass = $isRead ? "" : "unread";
                $readUrl = "feedback_read.php?id=" . $id;
            ?>
              <tr class="rowlink <?= $trClass ?>" onclick="window.location.href='<?= e($readUrl) ?>'">
                <td><b><?= (int)$rowNo ?></b></td>
                <td><?= e($dateText) ?></td>
                <td><?= e($r["email"] ?? "") ?></td>
                <td>
                  <span class="badge <?= e($badgeClass) ?>">
                    <span class="material-symbols-outlined" style="font-size:16px;">star</span>
                    <?= e($badgeText) ?>
                  </span>
                </td>
                <td class="muted">
                  <span class="material-symbols-outlined"
                        style="font-size:18px;vertical-align:middle;color:<?= $isRead ? "#16a34a" : "#2563eb" ?>;">
                    <?= e($statusIcon) ?>
                  </span>
                  <?= e($statusText) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
          </tbody>
        </table>
      </div>

      <div class="pager">
        <div class="p" style="margin:0;">Page <b><?= (int)$page ?></b> of <b><?= (int)$totalPages ?></b></div>
        <div class="nums">
          <?php $prevP=max(1,$page-1); $nextP=min($totalPages,$page+1); ?>
          <a class="pagebtn" href="<?= e(buildUrl(["page"=>$prevP])) ?>">← Prev</a>

          <?php
            $start = max(1, $page - 2);
            $end   = min($totalPages, $page + 2);
            if ($start > 1){
              echo '<a class="pagebtn" href="'.e(buildUrl(["page"=>1])).'">1</a>';
              if ($start > 2) echo '<span class="p" style="margin:0">…</span>';
            }
            for($i=$start;$i<=$end;$i++){
              $cls = $i===$page ? "pagebtn active" : "pagebtn";
              echo '<a class="'.$cls.'" href="'.e(buildUrl(["page"=>$i])).'">'.(int)$i.'</a>';
            }
            if ($end < $totalPages){
              if ($end < $totalPages - 1) echo '<span class="p" style="margin:0">…</span>';
              echo '<a class="pagebtn" href="'.e(buildUrl(["page"=>$totalPages])).'">'.(int)$totalPages.'</a>';
            }
          ?>

          <a class="pagebtn" href="<?= e(buildUrl(["page"=>$nextP])) ?>">Next →</a>
        </div>
      </div>

    </section>
  </main>
</div>

<script>
  // =========================
  // SIDEBAR (MOBILE DRAWER)
  // =========================
  const sb = document.getElementById("sidebar");
  const sbBtn = document.getElementById("sbBtn");
  const sbDim = document.getElementById("sbDim");

  function openSB(){
    if (!sb || !sbDim) return;
    sb.classList.add("open");
    sbDim.classList.add("show");
    document.body.style.overflow = "hidden"; // prevent background scroll
  }

  function closeSB(){
    if (!sb || !sbDim) return;
    sb.classList.remove("open");
    sbDim.classList.remove("show");
    document.body.style.overflow = ""; // restore scroll
  }

  if (sbBtn) {
    sbBtn.addEventListener("click", (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (sb.classList.contains("open")) closeSB();
      else openSB();
    });
  }

  if (sbDim) sbDim.addEventListener("click", closeSB);

  // close when pressing ESC
  window.addEventListener("keydown", (e) => {
    if (e.key === "Escape") closeSB();
  });

  // close when resizing back to desktop
  window.addEventListener("resize", () => {
    if (window.innerWidth >= 980) closeSB();
  });

  // =========================
  // AUTO FILTER SUBMIT
  // =========================
  const form = document.getElementById("filterForm");
  const qInput = document.getElementById("qInput");
  const ratingSelect = document.getElementById("ratingSelect");
  const statusSelect = document.getElementById("statusSelect");

  function setPageToOne() {
    const url = new URL(window.location.href);
    url.searchParams.delete("page");
    window.history.replaceState({}, "", url.toString());
  }

  function submitForm() {
    if (!form) return;
    form.submit();
  }

  let t = null;
  if (qInput) {
    qInput.addEventListener("input", () => {
      clearTimeout(t);
      t = setTimeout(() => {
        setPageToOne();
        submitForm();
      }, 350);
    });

    qInput.addEventListener("keydown", (e) => {
      if (e.key === "Enter") {
        e.preventDefault();
        setPageToOne();
        submitForm();
      }
    });
  }

  if (ratingSelect) {
    ratingSelect.addEventListener("change", () => {
      setPageToOne();
      submitForm();
    });
  }

  if (statusSelect) {
    statusSelect.addEventListener("change", () => {
      setPageToOne();
      submitForm();
    });
  }
</script>



</body>
</html>
