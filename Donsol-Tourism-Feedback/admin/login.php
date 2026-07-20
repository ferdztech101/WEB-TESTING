<?php
session_start();
require __DIR__ . "/../api/db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $username = trim($_POST["username"] ?? "");
  $password = $_POST["password"] ?? "";

  $stmt = db()->prepare("SELECT * FROM tourism_feedback_admin WHERE username=? LIMIT 1");
  $stmt->execute([$username]);
  $admin = $stmt->fetch(PDO::FETCH_ASSOC);

  if (!$admin || !password_verify($password, $admin["password_hash"])) {
    $error = "Invalid username or password.";
  } else {
    $_SESSION["feedback_admin"] = [
      "id" => $admin["id"],
      "username" => $admin["username"],
      "name" => $admin["full_name"]
    ];

    header("Location: dashboard.php");
    exit;
  }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Tourism Feedback Admin Login</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet">

  <style>
    :root{
      --bg1:#eaf2ff;
      --bg2:#eef6ff;
      --card:#ffffff;
      --text:#0f172a;
      --muted:#64748b;
      --brand:#2563eb;
      --brand2:#1d4ed8;
      --line:rgba(15,23,42,.12);
      --radius:9px;
      --shadow:0 22px 60px rgba(15,23,42,.12);
    }
    body{
      min-height:100vh;
      font-family: system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
      background: radial-gradient(1200px 800px at 10% 10%, rgba(37,99,235,.18), transparent 60%),
                  radial-gradient(900px 600px at 90% 15%, rgba(29,78,216,.12), transparent 55%),
                  linear-gradient(120deg, var(--bg1), var(--bg2));
      color:var(--text);
    }
    .shell{
      min-height:100vh;
      display:grid;
      place-items:center;
      padding:22px 14px;
    }
    .login-card{
      width:min(420px, 100%);
      background:var(--card);
      border:1px solid var(--line);
      border-radius:var(--radius);
      box-shadow:var(--shadow);
      overflow:hidden;
    }
    .topbar{
      display:flex;
      gap:12px;
      align-items:center;
      padding:16px 18px;
      background: rgba(37,99,235,.06);
      border-bottom:1px solid rgba(37,99,235,.12);
    }
    .logo{
      width:44px;height:44px;border-radius:7px;
      display:grid;place-items:center;
      background:#fff;border:1px solid var(--line);
      box-shadow: 0 10px 22px rgba(15,23,42,.08);
    }
    .logo span{
      color:var(--brand);
      font-size:22px;
      font-variation-settings:'FILL' 1,'wght' 800,'GRAD' 0,'opsz' 24;
    }
    .titlebox{min-width:0}
    .titlebox .t1{
      font-weight:950;
      font-size:14px;
      margin:0;
      letter-spacing:.2px;
    }
    .titlebox .t2{
      margin:2px 0 0;
      color:var(--muted);
      font-weight:800;
      font-size:11.5px;
    }

    .body{
      padding:18px;
    }
    .welcome{
      margin: 4px 0 14px;
      font-weight:950;
      font-size:16px;
    }
    .hint{
      margin: -8px 0 16px;
      color:var(--muted);
      font-weight:800;
      font-size:12px;
      line-height:1.35;
    }

    .field{
      margin-bottom:12px;
    }
    .field label{
      font-size:12px;
      font-weight:900;
      color:var(--muted);
      margin-bottom:6px;
    }
    .input-group-text{
      background:#fff;
      border:1px solid var(--line);
      border-right:0;
      border-radius:var(--radius) 0 0 var(--radius);
    }
    .form-control{
      border:1px solid var(--line);
      border-left:0;
      border-radius:0 var(--radius) var(--radius) 0;
      padding:11px 12px;
      font-weight:800;
      font-size:13px;
    }

    .material-symbols-outlined{
      font-variation-settings:'FILL' 1,'wght' 700,'GRAD' 0,'opsz' 20;
      color:var(--muted);
      font-size:18px;
    }

    .btn-login{
      width:100%;
      border:0;
      border-radius:7px;
      padding:11px 12px;
      font-weight:950;
      font-size:13px;
      background: linear-gradient(135deg, rgba(11,58,119,.98), rgba(37,99,235,.96));
      box-shadow: 0 18px 35px rgba(37,99,235,.22);
    }
    .btn-login:hover{ filter: brightness(1.03); }

    .foot{
      display:flex;
      justify-content:space-between;
      align-items:center;
      gap:10px;
      margin-top:12px;
      padding-top:12px;
      border-top:1px solid rgba(15,23,42,.08);
      color:var(--muted);
      font-weight:800;
      font-size:11.5px;
      flex-wrap:wrap;
    }


    .alert{
      border-radius:7px;
      font-weight:800;
      font-size:12.5px;
      margin-bottom:12px;
    }

    /* Remove blue/violet focus highlight (Bootstrap + custom) */
    .form-control:focus,
    .form-select:focus,
    .input-group .form-control:focus,
    input:focus,
    textarea:focus,
    select:focus,
    .btn:focus,
    .btn:focus-visible {
      outline: none !important;
      box-shadow: none !important;
      border-color: rgba(15, 23, 42, 0.22) !important; /* neutral border */
    }

    /* Also remove Bootstrap focus ring variable */
    :root {
      --bs-focus-ring-color: transparent;
      --bs-focus-ring-width: 0;
    }

    /* Mobile tap highlight */
    * {
      -webkit-tap-highlight-color: transparent;
    }

  </style>
</head>

<body>
  <div class="shell">
    <div class="login-card">

      <div class="topbar">
        <div class="logo">
          <span class="material-symbols-outlined">shield</span>
        </div>
        <div class="titlebox">
          <p class="t1 mb-0">Tourism Feedback Admin</p>
          <p class="t2 mb-0">Secure sign-in · Donsol Tourism Office</p>
        </div>
      </div>

      <div class="body">
        <div class="welcome">Admin Login</div>
        <div class="hint">Please sign in using your admin credentials to access feedback records and dashboards.</div>

        <?php if($error): ?>
          <div class="alert alert-danger">
            <span class="material-symbols-outlined" style="color:#b91c1c;vertical-align:middle;">error</span>
            <span style="margin-left:6px;"><?= htmlspecialchars($error) ?></span>
          </div>
        <?php endif; ?>

        <form method="post" autocomplete="on">
          <div class="field">
            <label class="form-label">Username</label>
            <div class="input-group">
              <span class="input-group-text">
                <span class="material-symbols-outlined">person</span>
              </span>
              <input class="form-control" name="username" required placeholder="Enter username">
            </div>
          </div>

          <div class="field">
            <label class="form-label">Password</label>
            <div class="input-group">
              <span class="input-group-text">
                <span class="material-symbols-outlined">lock</span>
              </span>
              <input type="password" class="form-control" name="password" required placeholder="Enter password">
            </div>
          </div>

          <button class="btn btn-primary btn-login" type="submit">
            <span class="material-symbols-outlined" style="color:#fff;vertical-align:middle;">login</span>
            <span style="margin-left:6px;">Login</span>
          </button>

          <div class="foot">
            <div>© <?= date("Y") ?> · Donsol Tourism</div>
            <div>Developed by: </div>
          </div>
        </form>

      </div>
    </div>
  </div>
</body>
</html>
