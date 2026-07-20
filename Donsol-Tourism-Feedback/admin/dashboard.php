<?php
require __DIR__ . "/admin_guard.php";
require __DIR__ . "/../api/db.php";

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, "UTF-8"); }

$stats = [
  "total" => 0,
  "avg" => null,
  "unread" => 0,
  "latest" => null,
];

$recent = [];

try{
  // Total + avg rating
  $row = db()->query("SELECT COUNT(*) c, AVG(rating) a FROM tourism_feedback")->fetch(PDO::FETCH_ASSOC);
  if($row){
    $stats["total"] = (int)($row["c"] ?? 0);
    $stats["avg"]   = ($row["a"] !== null) ? round((float)$row["a"], 2) : null;
  }

  // Unread count
  $row2 = db()->query("SELECT COUNT(*) c FROM tourism_feedback WHERE is_read=0")->fetch(PDO::FETCH_ASSOC);
  if($row2){
    $stats["unread"] = (int)($row2["c"] ?? 0);
  }

  // Latest record time
  $row3 = db()->query("SELECT created_at FROM tourism_feedback ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
  if($row3 && !empty($row3["created_at"])){
    $stats["latest"] = (string)$row3["created_at"];
  }

  // Recent records
  $st = db()->prepare("
  SELECT id, email, rating, created_at, is_read
  FROM tourism_feedback
  ORDER BY id DESC
  LIMIT 6
");

  $st->execute();
  $recent = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

}catch(Throwable $t){
  // keep defaults
}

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

function preview(?string $s, int $n=62): string {
  $s = trim((string)$s);
  if ($s === "") return "—";
  $s = preg_replace('/\s+/', ' ', $s);
  if (mb_strlen($s) <= $n) return $s;
  return mb_substr($s, 0, $n) . "…";
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Tourism Feedback Admin · Dashboard</title>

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
      --amber:#f59e0b;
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
    .nav-link{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:6px;text-decoration:none;font-weight:950;font-size:13px;color:var(--text)}
    .nav-link-logout{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:6px;text-decoration:none;font-weight:950;font-size:13px;color:#b91c1c}
    .nav-link span{font-size:20px;color:#334155}
    .nav-link:hover{background:rgba(37,99,235,.06);border:1px solid rgba(37,99,235,.12)}
    .nav-link-logout:hover{background:rgba(37,99,235,.06);border:1px solid rgba(37,99,235,.12)}
    .nav-link.active{background:rgba(37,99,235,.10);border:1px solid rgba(37,99,235,.18)}
    .sb-foot{margin-top:auto;font-size:11px;color:var(--muted);font-weight:800;padding:6px 4px}

    .main{flex:1;min-width:0;padding:18px}
    .topbar{
      display:flex;align-items:center;justify-content:space-between;gap:12px;
      background:#fff;border:1px solid var(--line);border-radius:7px;padding:12px 14px;
      box-shadow:0 12px 26px rgba(15,23,42,.06);position:sticky;top:12px;z-index:20
    }
    .top-left{display:flex;align-items:center;gap:12px;min-width:0}
    .top-title-main{font-weight:950;font-size:16px}
    .top-title-sub{font-size:11px;color:var(--muted);font-weight:800;margin-top:2px}
    .top-right{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
    .pill{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:6px;border:1px solid var(--line);font-weight:950;font-size:12px;background:#fff}
    .pill span{font-size:18px;color:var(--brand)}
    .btn-out{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:6px;border:1px solid rgba(239,68,68,.25);background:rgba(239,68,68,.10);color:#b91c1c;font-weight:950;text-decoration:none;font-size:12px}
    .btn-out:hover{background:rgba(239,68,68,.14)}

    #sbBtn{display:none}
    .iconbtn{width:42px;height:42px;border-radius:6px;border:1px solid var(--line);background:#fff;display:grid;place-items:center;cursor:pointer}
    .iconbtn:hover{background:rgba(37,99,235,.06)}

    .content{width:100%}
    .h1{margin:16px 0 4px;font-size:14px;font-weight:950}
    .p{margin:0 0 12px;color:var(--muted);font-weight:800;font-size:11.5px}

    .cards{
      display:grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap:12px;
      margin-top:12px;
    }
    .card{
      background:#fff;border:1px solid var(--line);border-radius:var(--radius);
      box-shadow:var(--shadow);padding:14px;min-width:0
    }
    .card-head{display:flex;gap:10px;align-items:center}
    .ic{
      width:42px;height:42px;border-radius:7px;display:grid;place-items:center;
      border:1px solid var(--line);background:rgba(37,99,235,.06)
    }
    .ic span{font-size:22px;color:var(--brand)}
    .card-title{font-weight:950;font-size:12.5px}
    .card-sub{font-size:11px;color:var(--muted);font-weight:800;margin-top:2px}
    .kpi{margin-top:12px;font-size:22px;font-weight:950;letter-spacing:.2px}
    .kpi small{font-size:12px;color:var(--muted);font-weight:900;margin-left:6px}

    .btn{
      display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:7px;
      border:1px solid rgba(37,99,235,.18);background:rgba(37,99,235,.10);color:#1d4ed8;
      font-weight:950;cursor:pointer;text-decoration:none;font-size:12px
    }
    .btn span{font-size:18px}
    .btn-secondary{border-color:var(--line);background:#fff;color:var(--text)}
    .badge{
      display:inline-flex;align-items:center;gap:6px;font-weight:950;font-size:11px;background:#fff;white-space:nowrap
    }
    .b-blue{color:#f59e0b;}
    .b-amber{border-color:rgba(245,158,11,.26);background:rgba(245,158,11,.10);color:#b45309}
    .b-gray{border-color:rgba(100,116,139,.20);background:rgba(100,116,139,.08);color:#475569}
    .muted{color:var(--muted);font-weight:800;font-size:11px}

    .table-wrap{
      margin-top:12px;
      width:100%;
      background:#fff;border:1px solid var(--line);border-radius:var(--radius);
      box-shadow:var(--shadow);overflow:auto
    }
    table{width:100%;border-collapse:collapse;min-width:980px}
    thead th{
      text-align:left;font-size:10.5px;letter-spacing:.25px;text-transform:uppercase;
      color:var(--muted);padding:12px;border-bottom:1px solid var(--line);
      background:rgba(37,99,235,.05);white-space:nowrap
    }
    tbody td{padding:11px 12px;border-bottom:1px solid rgba(15,23,42,.07);font-size:12px;font-weight:750;vertical-align:top}
    tbody tr:hover{background:rgba(37,99,235,.03)}
    .unread-row{background:rgba(37,99,235,.06)}
    .unread-row td{font-weight:900}

    /* Mobile drawer */
    .sb-dim{position:fixed;inset:0;background:rgba(15,23,42,.35);backdrop-filter:blur(2px);display:none;z-index:40}
    .sb-dim.show{display:block}

    @media (max-width: 1200px){
      .cards{grid-template-columns: repeat(2, minmax(0, 1fr));}
    }
    @media (max-width: 980px){
      #sbBtn{display:grid}
      .sidebar{
        position:fixed;left:-290px;top:0;height:100vh;z-index:50;
        box-shadow:0 30px 70px rgba(15,23,42,.25);transition:left .22s ease
      }
      .sidebar.open{left:0}
      .main{padding:12px}
      .cards{grid-template-columns:1fr}
    }
  </style>
</head>

<body>
<div class="layout">
  <div class="sb-dim" id="sbDim" aria-hidden="true"></div>

  <aside class="sidebar" id="sidebar" aria-label="Sidebar">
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
      <a class="nav-link active" href="dashboard.php"><span class="material-symbols-outlined">dashboard</span>Dashboard</a>
      <a class="nav-link" href="feedback_admin.php"><span class="material-symbols-outlined">rate_review</span>Feedback Records</a>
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
          <div class="top-title-main">Tourism Feedback Admin</div>
          <div class="top-title-sub">Dashboard · overview & recent activity</div>
        </div>
      </div>

      <div class="top-right">
        <div class="pill"><span class="material-symbols-outlined">person</span><?= e($_SESSION["feedback_admin"]["name"] ?? "Admin") ?></div>
      </div>
    </header>

    <section class="content">
      <h1 class="h1">Welcome 👋</h1>
      <p class="p">
        You’re logged in as <b><?= e($_SESSION["feedback_admin"]["username"] ?? "admin") ?></b>.
        Use the sidebar to view feedback submissions.
      </p>

      <div class="cards">
        <article class="card">
          <div class="card-head">
            <div class="ic"><span class="material-symbols-outlined">inbox</span></div>
            <div>
              <div class="card-title">Total Submissions</div>
              <div class="card-sub">All feedback records received</div>
            </div>
          </div>
          <div class="kpi"><?= (int)$stats["total"] ?></div>
        </article>

        <article class="card">
          <div class="card-head">
            <div class="ic"><span class="material-symbols-outlined">star</span></div>
            <div>
              <div class="card-title">Average Rating</div>
              <div class="card-sub">Average from submitted ratings</div>
            </div>
          </div>
          <div class="kpi">
            <?= $stats["avg"] !== null ? e($stats["avg"]) : "—" ?>
            <small>/ 5</small>
          </div>
        </article>

        <article class="card">
          <div class="card-head">
            <div class="ic"><span class="material-symbols-outlined">mark_email_unread</span></div>
            <div>
              <div class="card-title">Unread</div>
              <div class="card-sub">Needs review / follow-up</div>
            </div>
          </div>
          <div class="kpi"><?= (int)$stats["unread"] ?></div>
        </article>

        <article class="card">
          <div class="card-head">
            <div class="ic"><span class="material-symbols-outlined">schedule</span></div>
            <div>
              <div class="card-title">Latest Submission</div>
              <div class="card-sub">Most recent feedback time</div>
            </div>
          </div>
          <div class="kpi" style="font-size:14px;">
            <?php if($stats["latest"]): ?>
              <?= e(date("M d, Y h:i A", strtotime((string)$stats["latest"]))) ?>
            <?php else: ?>
              —
            <?php endif; ?>
          </div>
        </article>
      </div>

      <div style="margin-top:12px; display:flex; gap:10px; flex-wrap:wrap;">
        <a class="btn" href="feedback_admin.php">
          <span class="material-symbols-outlined">rate_review</span>
          View Feedback Records
        </a>

        <?php if($stats["unread"] > 0): ?>
          <a class="btn btn-secondary" href="feedback_admin.php?status=unread">
            <span class="material-symbols-outlined">mark_email_unread</span>
            View Unread Only
          </a>
        <?php endif; ?>
      </div>

      <h2 class="h1" style="margin-top:18px;">Recent Feedback</h2>
      <p class="p">Latest 6 submissions (click “Open” to read and mark as read automatically).</p>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th style="width:70px;">No.</th>
              <th style="width:320px;">Email</th>
              <th style="width:180px;">Rating</th>
              <th style="width:230px;">Date</th>
              <th style="width:160px;">Status</th>
            </tr>
          </thead>
          <tbody>
          <?php if(!$recent): ?>
            <tr>
              <td colspan="5" style="padding:16px;color:var(--muted);font-weight:900;">No records yet.</td>
            </tr>
          <?php else: ?>
            <?php foreach($recent as $i=>$r):
              // numbering: 1..6
              $no = $i + 1;

              $isRead = (int)($r["is_read"] ?? 0);
              $trClass = $isRead ? "" : "unread-row";

              $rating = $r["rating"] !== null ? (int)$r["rating"] : null;
              $badgeClass = $rating === null ? "b-gray" : ($rating >= 4 ? "b-blue" : "b-amber");
              $badgeText  = $rating === null ? "No rating" : ($rating . " · " . ratingLabel($rating));

              $created = (string)($r["created_at"] ?? "");
              $dateText = $created ? date("M d, Y h:i A", strtotime($created)) : "—";

              $statusIcon = $isRead ? "mark_email_read" : "mark_email_unread";
              $statusText = $isRead ? "Read" : "Unread";
            ?>
              <tr class="<?= e($trClass) ?>">
                <td><b><?= (int)$no ?></b></td>
                <td><?= e($r["email"] ?? "") ?></td>
                <td>
                  <span class="badge <?= e($badgeClass) ?>">
                    <span class="material-symbols-outlined" style="font-size:16px;">star</span>
                    <?= e($badgeText) ?>
                  </span>
                </td>
                <td><?= e($dateText) ?></td>
                <td class="muted">
                  <span class="material-symbols-outlined" style="font-size:18px;vertical-align:middle;color:<?= $isRead ? "#16a34a" : "#2563eb" ?>;">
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
