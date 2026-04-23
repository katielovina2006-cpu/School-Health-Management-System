<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

session_start();
require 'db.php';

// ── Admin-only gate ──
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
if (($_SESSION['role'] ?? 'student') !== 'admin') { header("Location: student_dashboard.php"); exit(); }

$user_id = $_SESSION['user_id'];

try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $admin = $stmt->fetch();
} catch (PDOException $e) {
    $admin = [];
}

$fullname = trim(($admin['first_name'] ?? '') . ' ' . ($admin['last_name'] ?? ''));
$initial  = strtoupper(substr($fullname ?: 'A', 0, 1));

$success = $error = "";

// ── Auto-create health_records table if it doesn't exist ──
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS health_records (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            record_date DATE NOT NULL,
            weight DECIMAL(5,2) DEFAULT NULL,
            height DECIMAL(5,2) DEFAULT NULL,
            bmi DECIMAL(5,2) DEFAULT NULL,
            blood_pressure VARCHAR(20) DEFAULT NULL,
            temperature DECIMAL(4,1) DEFAULT NULL,
            heart_rate INT DEFAULT NULL,
            oxygen_sat DECIMAL(4,1) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (PDOException $e) {
    // Already exists or no permission — safe to continue
}

// ── Detect the actual primary key column of health_records ──
// Strategy 1: DESCRIBE (fastest)
$pk_col = null;
try {
    $cols = $pdo->query("DESCRIBE health_records")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cols as $col) {
        if (strtoupper($col['Key'] ?? '') === 'PRI') {
            $pk_col = $col['Field'];
            break;
        }
    }
} catch (PDOException $e) {}

// Strategy 2: information_schema
if (!$pk_col) {
    try {
        $dbname = $pdo->query("SELECT DATABASE()")->fetchColumn();
        $stmt_pk = $pdo->prepare("
            SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'health_records'
            AND CONSTRAINT_NAME = 'PRIMARY' LIMIT 1
        ");
        $stmt_pk->execute([$dbname]);
        $pk_col = $stmt_pk->fetchColumn() ?: null;
    } catch (PDOException $e) {}
}

// Strategy 3: scan actual column names for common PK names
if (!$pk_col) {
    try {
        $cols = $pdo->query("DESCRIBE health_records")->fetchAll(PDO::FETCH_ASSOC);
        $col_names = array_column($cols, 'Field');
        foreach (['id', 'record_id', 'health_id', 'hr_id'] as $candidate) {
            if (in_array($candidate, $col_names, true)) {
                $pk_col = $candidate;
                break;
            }
        }
        // Last resort: use the very first column
        if (!$pk_col && !empty($col_names)) {
            $pk_col = $col_names[0];
        }
    } catch (PDOException $e) {}
}

if (!$pk_col) { $pk_col = 'id'; }

// ── Handle Add ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    $uid            = (int)($_POST['user_id'] ?? 0);
    $record_date    = $_POST['record_date'] ?? date('Y-m-d');
    $weight         = isset($_POST['weight'])      && $_POST['weight']      !== '' ? $_POST['weight']      : null;
    $height         = isset($_POST['height'])      && $_POST['height']      !== '' ? $_POST['height']      : null;
    $bmi            = null;
    if ($weight && $height && floatval($height) > 0) {
        $h_m = floatval($height) / 100;
        $bmi = round(floatval($weight) / ($h_m * $h_m), 2);
    }
    $blood_pressure = trim($_POST['blood_pressure'] ?? '') ?: null;
    $temperature    = isset($_POST['temperature'])  && $_POST['temperature']  !== '' ? $_POST['temperature']  : null;
    $heart_rate     = isset($_POST['heart_rate'])   && $_POST['heart_rate']   !== '' ? $_POST['heart_rate']   : null;
    $oxygen_sat     = isset($_POST['oxygen_sat'])   && $_POST['oxygen_sat']   !== '' ? $_POST['oxygen_sat']   : null;
    $notes          = trim($_POST['notes'] ?? '') ?: null;

    if (!$uid || empty($record_date)) {
        $error = "Student and date are required.";
    } else {
        try {
            $pdo->prepare("
                INSERT INTO health_records
                    (user_id, record_date, weight, height, bmi, blood_pressure, temperature, heart_rate, oxygen_sat, notes)
                VALUES (?,?,?,?,?,?,?,?,?,?)
            ")->execute([$uid, $record_date, $weight, $height, $bmi,
                         $blood_pressure, $temperature, $heart_rate, $oxygen_sat, $notes]);
            $success = "Health record added successfully!";
        } catch (PDOException $e) {
            $error = "Error saving record: " . $e->getMessage();
        }
    }
}

// ── Handle Delete ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $rid = (int)($_POST['record_id'] ?? 0);
    if ($rid) {
        try {
            $pdo->prepare("DELETE FROM health_records WHERE `$pk_col` = ?")->execute([$rid]);
            $success = "Health record deleted.";
        } catch (PDOException $e) {
            $error = "Error deleting record: " . $e->getMessage();
        }
    }
}

// ── Fetch students for dropdown ──
$students = [];
try {
    $students = $pdo->query(
        "SELECT id, first_name, last_name FROM users WHERE role='student' ORDER BY last_name ASC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = $error ?: "Could not load students: " . $e->getMessage();
}

// ── Fetch records ──
$filter_student = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;

$sql = "
    SELECT
        h.`$pk_col`       AS hr_pk,
        h.user_id         AS hr_user_id,
        h.record_date,
        h.weight,
        h.height,
        h.bmi,
        h.blood_pressure,
        h.temperature,
        h.heart_rate,
        h.oxygen_sat,
        h.notes,
        u.id              AS uid,
        u.first_name,
        u.last_name
    FROM users u
    LEFT JOIN health_records h ON h.user_id = u.id
    WHERE u.role = 'student'
";

if ($filter_student) {
    $sql .= " AND u.id = " . (int)$filter_student;
}
$sql .= " ORDER BY u.last_name ASC, h.record_date DESC";

$records = [];
try {
    $records = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = $error ?: "Could not load records (detected PK: `$pk_col`): " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Health Records – Admin | HealthTrack</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--navy:#020c1b;--sky:#38bdf8;--blue:#3b82f6;--indigo:#6366f1;--cyan:#22d3ee;}
body{font-family:'DM Sans',sans-serif;background:var(--navy);color:#fff;min-height:100vh;display:flex;overflow-x:hidden;}
#c1,#c2,#c3{position:fixed;inset:0;width:100%;height:100%;pointer-events:none;}
#c1{z-index:0}#c2{z-index:1}#c3{z-index:2}
.hex{position:fixed;inset:0;z-index:3;pointer-events:none;background-image:repeating-linear-gradient(60deg,rgba(56,189,248,.030) 0,rgba(56,189,248,.030) 1px,transparent 0,transparent 50%),repeating-linear-gradient(120deg,rgba(56,189,248,.030) 0,rgba(56,189,248,.030) 1px,transparent 0,transparent 50%),repeating-linear-gradient(0deg,rgba(56,189,248,.012) 0,rgba(56,189,248,.012) 1px,transparent 0,transparent 50%);background-size:44px 76px;animation:hexDrift 50s linear infinite;}
@keyframes hexDrift{to{background-position:44px 76px}}
.ab{position:fixed;border-radius:50%;filter:blur(90px);pointer-events:none;animation:abDrift ease-in-out infinite alternate;}
.ab1{width:65vw;height:65vw;top:-22vw;left:-18vw;background:radial-gradient(circle,rgba(59,130,246,.22) 0%,transparent 70%);animation-duration:26s;z-index:0}
.ab2{width:55vw;height:55vw;bottom:-20vw;right:-14vw;background:radial-gradient(circle,rgba(99,102,241,.20) 0%,transparent 70%);animation-duration:32s;animation-direction:alternate-reverse;z-index:0}
.ab3{width:40vw;height:40vw;top:30%;left:42%;background:radial-gradient(circle,rgba(34,211,238,.14) 0%,transparent 70%);animation-duration:20s;z-index:0}
.ab4{width:28vw;height:28vw;top:60%;left:5%;background:radial-gradient(circle,rgba(56,189,248,.12) 0%,transparent 70%);animation-duration:16s;z-index:0}
@keyframes abDrift{0%{transform:translate(0,0) scale(1)}50%{transform:translate(5vw,6vw) scale(1.12)}100%{transform:translate(-4vw,2vw) scale(.90)}}
.son{position:fixed;z-index:3;pointer-events:none;border-radius:50%;transform:translate(-50%,-50%);animation:sonPulse ease-out infinite;}
.s1{width:140px;height:140px;top:20%;left:14%;animation-duration:5.5s;border:1.5px solid rgba(56,189,248,.35)}
.s2{width:90px;height:90px;top:20%;left:14%;animation-duration:5.5s;animation-delay:1.8s;border:1.5px solid rgba(56,189,248,.22)}
.s3{width:120px;height:120px;top:78%;left:86%;animation-duration:6s;animation-delay:.9s;border:1.5px solid rgba(99,102,241,.30)}
.s4{width:75px;height:75px;top:78%;left:86%;animation-duration:6s;animation-delay:2.7s;border:1.5px solid rgba(99,102,241,.18)}
.s5{width:150px;height:150px;top:48%;left:96%;animation-duration:7s;animation-delay:1.5s;border:1.5px solid rgba(34,211,238,.25)}
.s6{width:95px;height:95px;top:48%;left:96%;animation-duration:7s;animation-delay:3.5s;border:1.5px solid rgba(34,211,238,.15)}
@keyframes sonPulse{0%{transform:translate(-50%,-50%) scale(.12);opacity:1}100%{transform:translate(-50%,-50%) scale(3.2);opacity:0}}
.cw{position:fixed;inset:0;z-index:3;pointer-events:none;overflow:hidden}
.mc{position:absolute;opacity:0;animation:mcRise linear infinite;pointer-events:none}
.mc::before,.mc::after{content:'';position:absolute;background:rgba(56,189,248,.42);border-radius:1.5px}
.mc:nth-child(odd)::before{width:5px;height:16px;left:5.5px;top:0}.mc:nth-child(odd)::after{width:16px;height:5px;left:0;top:5.5px}
.mc:nth-child(even)::before{width:4px;height:12px;left:4px;top:0}.mc:nth-child(even)::after{width:12px;height:4px;left:0;top:4px}
@keyframes mcRise{0%{transform:translateY(108vh) rotate(0deg);opacity:0}7%{opacity:.9}90%{opacity:.4}100%{transform:translateY(-70px) rotate(200deg);opacity:0}}
.mc:nth-child(1){left:4%;animation-duration:22s;animation-delay:0s}.mc:nth-child(2){left:12%;animation-duration:29s;animation-delay:5s}
.mc:nth-child(3){left:20%;animation-duration:19s;animation-delay:11s}.mc:nth-child(4){left:30%;animation-duration:33s;animation-delay:2s}
.mc:nth-child(5){left:40%;animation-duration:24s;animation-delay:16s}.mc:nth-child(6){left:50%;animation-duration:21s;animation-delay:8s}
.mc:nth-child(7){left:60%;animation-duration:27s;animation-delay:13s}.mc:nth-child(8){left:70%;animation-duration:18s;animation-delay:3s}
.mc:nth-child(9){left:80%;animation-duration:31s;animation-delay:19s}.mc:nth-child(10){left:90%;animation-duration:25s;animation-delay:7s}
.mc:nth-child(11){left:7%;animation-duration:28s;animation-delay:26s}.mc:nth-child(12){left:55%;animation-duration:20s;animation-delay:14s}
.or{position:fixed;border-radius:50%;border:1px dashed;pointer-events:none;z-index:3;animation:orSpin linear infinite}
.or1{width:190px;height:190px;top:-55px;left:-55px;border-color:rgba(56,189,248,.16);animation-duration:28s}
.or2{width:120px;height:120px;top:-22px;left:-22px;border-color:rgba(99,102,241,.14);animation-duration:20s;animation-direction:reverse}
.or3{width:210px;height:210px;bottom:-65px;right:-65px;border-color:rgba(34,211,238,.13);animation-duration:34s}
.or4{width:135px;height:135px;bottom:-33px;right:-33px;border-color:rgba(56,189,248,.11);animation-duration:22s;animation-direction:reverse}
@keyframes orSpin{to{transform:rotate(360deg)}}
.vig{position:fixed;inset:0;z-index:4;pointer-events:none;background:radial-gradient(ellipse 78% 72% at 50% 50%,transparent 28%,rgba(2,8,22,.72) 100%),linear-gradient(180deg,rgba(2,10,28,.22) 0%,transparent 18%,transparent 82%,rgba(2,10,28,.24) 100%);}
.sidebar{width:240px;min-height:100vh;background:rgba(4,15,44,0.72);border-right:1px solid rgba(56,189,248,.18);backdrop-filter:blur(22px);display:flex;flex-direction:column;padding:28px 0;position:fixed;top:0;left:0;bottom:0;z-index:200;}
.sidebar::before{content:'';position:absolute;top:0;right:0;width:1px;height:100%;background:linear-gradient(180deg,transparent,rgba(56,189,248,.5),rgba(99,102,241,.4),transparent);pointer-events:none;}
.sidebar-logo{text-align:center;padding:0 20px 28px;border-bottom:1px solid rgba(56,189,248,.12);}
.sidebar-logo h2{font-family:'Playfair Display',serif;font-size:1.2rem;color:#fff;}
.sidebar-logo p{font-size:.70rem;letter-spacing:.12em;text-transform:uppercase;color:rgba(255,255,255,.45);margin-top:4px;}
.avatar{width:52px;height:52px;border-radius:50%;background:linear-gradient(135deg,#7c3aed,#6366f1);display:flex;align-items:center;justify-content:center;font-size:1.3rem;font-weight:700;color:#fff;margin:20px auto 10px;box-shadow:0 0 0 3px rgba(99,102,241,.30),0 0 20px rgba(99,102,241,.20);}
.sidebar-name{text-align:center;font-size:.85rem;font-weight:600;color:#e2e8f0;padding:0 16px;}
.sidebar-role{text-align:center;font-size:.70rem;color:rgba(167,139,250,.85);letter-spacing:.10em;text-transform:uppercase;margin-top:3px;}
nav{margin-top:28px;flex:1;}
nav a{display:flex;align-items:center;gap:10px;padding:11px 24px;font-size:.88rem;color:rgba(255,255,255,.60);text-decoration:none;transition:all .2s;border-left:3px solid transparent;position:relative;z-index:1;}
nav a:hover,nav a.active{color:#fff;background:rgba(99,102,241,.15);border-left-color:#6366f1;}
.sidebar-footer{padding:20px 24px 0;border-top:1px solid rgba(56,189,248,.10);margin-top:auto;}
.logout-btn{display:block;width:100%;padding:10px;background:rgba(220,50,50,.15);border:1px solid rgba(255,100,100,.25);color:#fca5a5;border-radius:9px;font-size:.85rem;text-align:center;text-decoration:none;transition:background .2s;position:relative;z-index:1;}
.logout-btn:hover{background:rgba(220,50,50,.28);}
.main{margin-left:240px;flex:1;padding:36px 32px;min-height:100vh;position:relative;z-index:10;}
.topbar{display:flex;align-items:center;justify-content:space-between;margin-bottom:32px;animation:fadeUp .7s cubic-bezier(.22,.68,0,1.2) both;}
.topbar h1{font-family:'Playfair Display',serif;font-size:1.6rem;color:#fff;}
.admin-tag{background:rgba(99,102,241,.2);border:1px solid rgba(99,102,241,.4);color:#a5b4fc;border-radius:20px;padding:4px 14px;font-size:.75rem;font-weight:600;letter-spacing:.08em;}
@keyframes fadeUp{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:translateY(0)}}
.section{background:rgba(4,18,46,0.65);border:1px solid rgba(56,189,248,.18);border-radius:14px;padding:24px;margin-bottom:24px;backdrop-filter:blur(16px);position:relative;overflow:hidden;isolation:isolate;box-shadow:0 4px 30px rgba(0,0,0,.35),inset 0 1px 0 rgba(56,189,248,.08);animation:fadeUp .7s cubic-bezier(.22,.68,0,1.2) both;animation-delay:.15s;transition:border-color .2s;}
.section:hover{border-color:rgba(56,189,248,.30);}
.section::before{content:'';position:absolute;top:0;left:0;right:0;height:1px;background:linear-gradient(90deg,transparent,rgba(99,102,241,.6),rgba(56,189,248,.4),transparent);pointer-events:none;z-index:0;}
.section-title{font-family:'Playfair Display',serif;font-size:1.05rem;color:#fff;margin-bottom:18px;display:flex;align-items:center;gap:8px;position:relative;z-index:1;}
.section-title::after{content:'';flex:1;height:1px;background:linear-gradient(90deg,rgba(99,102,241,.3),transparent);}
.form-grid{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px;position:relative;z-index:1;}
.form-group{display:flex;flex-direction:column;gap:6px;}
.form-group.full{grid-column:1/-1;}
.sub-label{font-size:.62rem;letter-spacing:.08em;text-transform:uppercase;color:rgba(34,211,238,.60);margin:10px 0 6px;grid-column:1/-1;}
label{font-size:.72rem;letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.50);}
.unit{font-size:.62rem;color:rgba(255,255,255,.28);margin-top:2px;}
input,select,textarea{width:100%;padding:10px 14px;background:rgba(255,255,255,.07);border:1px solid rgba(56,189,248,.20);border-radius:9px;color:#fff;font-size:.88rem;outline:none;transition:border .2s,background .2s;font-family:'DM Sans',sans-serif;}
input:focus,select:focus,textarea:focus{border-color:#6366f1;background:rgba(99,102,241,.06);}
input[readonly]{opacity:.55;cursor:default;}
select option{background:#020c1b;}
textarea{resize:vertical;min-height:70px;}
.bmi-preview{background:rgba(34,211,238,.07);border:1px solid rgba(34,211,238,.18);border-radius:8px;padding:8px 13px;font-size:.82rem;color:#67e8f9;display:flex;align-items:center;gap:8px;margin:4px 0 10px;grid-column:1/-1;min-height:36px;}
.bmi-preview span{font-weight:700;}
.btn{padding:11px 24px;background:linear-gradient(135deg,#4f46e5,#6366f1);border:none;border-radius:9px;color:#fff;font-size:.90rem;font-weight:600;cursor:pointer;transition:opacity .2s,transform .15s;box-shadow:0 4px 20px rgba(99,102,241,.25);position:relative;z-index:1;}
.btn:hover{opacity:.88;transform:translateY(-1px);}
.filter-bar{display:flex;gap:12px;margin-bottom:18px;align-items:center;position:relative;z-index:1;flex-wrap:wrap;}
.filter-bar select{width:auto;min-width:220px;}
.filter-bar .btn-sm{padding:8px 16px;border:none;border-radius:8px;font-size:.82rem;font-weight:600;cursor:pointer;transition:all .18s;}
.btn-filter{background:rgba(99,102,241,.25);color:#a5b4fc;border:1px solid rgba(99,102,241,.35);}
.btn-filter:hover{background:rgba(99,102,241,.45);color:#fff;}
.btn-clear{background:rgba(255,255,255,.08);color:rgba(255,255,255,.6);border:1px solid rgba(255,255,255,.12);text-decoration:none;display:inline-flex;align-items:center;}
.btn-clear:hover{background:rgba(255,255,255,.14);color:#fff;}
.table-wrap{overflow-x:auto;position:relative;z-index:1;}
table{width:100%;border-collapse:collapse;min-width:800px;}
thead th{font-size:.68rem;letter-spacing:.10em;text-transform:uppercase;color:rgba(255,255,255,.45);padding:10px 12px;border-bottom:1px solid rgba(56,189,248,.15);text-align:left;white-space:nowrap;}
tbody tr{transition:background .15s;}
tbody tr:hover{background:rgba(99,102,241,.10);}
tbody td{padding:10px 12px;font-size:.84rem;color:rgba(255,255,255,.80);border-bottom:1px solid rgba(255,255,255,.05);vertical-align:middle;}
.empty-row td{text-align:center;color:rgba(255,255,255,.30);font-style:italic;padding:28px;}
tbody tr.no-record td{color:rgba(255,255,255,.32);}
tbody tr.no-record td:first-child{color:rgba(255,255,255,.65);}
.badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:.70rem;font-weight:600;}
.badge-blue{background:rgba(59,130,246,.2);color:#93c5fd;border:1px solid rgba(59,130,246,.25);}
.badge-purple{background:rgba(99,102,241,.2);color:#a5b4fc;border:1px solid rgba(99,102,241,.25);}
.badge-green{background:rgba(34,197,94,.18);color:#86efac;border:1px solid rgba(34,197,94,.22);}
.badge-yellow{background:rgba(234,179,8,.18);color:#fde047;border:1px solid rgba(234,179,8,.22);}
.badge-red{background:rgba(239,68,68,.18);color:#fca5a5;border:1px solid rgba(239,68,68,.22);}
.badge-gray{background:rgba(255,255,255,.07);color:rgba(255,255,255,.38);border:1px solid rgba(255,255,255,.10);font-style:italic;}
.alert{padding:12px 16px;border-radius:9px;font-size:.87rem;margin-bottom:20px;position:relative;z-index:1;}
.alert-success{background:rgba(34,197,94,.15);border:1px solid rgba(34,197,94,.30);color:#86efac;}
.alert-error{background:rgba(220,50,50,.15);border:1px solid rgba(255,100,100,.25);color:#fca5a5;}
.btn-delete{padding:5px 12px;background:rgba(220,50,50,.15);border:1px solid rgba(255,100,100,.25);color:#fca5a5;border-radius:7px;font-size:.75rem;font-weight:600;cursor:pointer;transition:all .18s;position:relative;z-index:2;}
.btn-delete:hover{background:rgba(220,50,50,.35);color:#fff;}
@media(max-width:900px){.main{margin-left:0;padding:20px 14px;}.sidebar{display:none;}.form-grid{grid-template-columns:1fr 1fr;}}
@media(max-width:560px){.form-grid{grid-template-columns:1fr;}}
</style>
</head>
<body>

<div class="ab ab1"></div><div class="ab ab2"></div><div class="ab ab3"></div><div class="ab ab4"></div>
<canvas id="c1"></canvas><canvas id="c2"></canvas><canvas id="c3"></canvas>
<div class="hex"></div><div class="vig"></div>
<div class="son s1"></div><div class="son s2"></div><div class="son s3"></div>
<div class="son s4"></div><div class="son s5"></div><div class="son s6"></div>
<div class="cw">
  <div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div>
  <div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div>
  <div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div>
</div>
<div class="or or1"></div><div class="or or2"></div><div class="or or3"></div><div class="or or4"></div>

<aside class="sidebar">
  <div class="sidebar-logo"><h2>HealthTrack</h2><p>ICAS Admin Panel</p></div>
  <div class="avatar"><?= htmlspecialchars($initial) ?></div>
  <div class="sidebar-name"><?= htmlspecialchars($fullname) ?></div>
  <div class="sidebar-role">Administrator</div>
  <nav>
    <a href="admin_dashboard.php">🏠 Dashboard</a>
    <a href="admin_health.php" class="active">🩺 Health Records</a>
    <a href="admin_vaccinations.php">💉 Vaccinations</a>
    <a href="admin_appointments.php">📅 Appointments</a>
    <a href="admin_announcements.php">📢 Announcements</a>
  </nav>
  <div class="sidebar-footer"><a href="logout.php" class="logout-btn">🚪 Logout</a></div>
</aside>

<main class="main">
  <div class="topbar">
    <h1>🩺 Health Records</h1>
    <span class="admin-tag">ADMINISTRATOR</span>
  </div>

  <!-- ADD FORM -->
  <div class="section">
    <div class="section-title">➕ Add Health Record</div>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST">
      <input type="hidden" name="action" value="add">
      <div class="form-grid">

        <div class="form-group">
          <label>Student *</label>
          <select name="user_id" required>
            <option value="">— Select a student —</option>
            <?php foreach ($students as $s): ?>
              <option value="<?= (int)$s['id'] ?>"><?= htmlspecialchars(($s['last_name'] ?? '') . ', ' . ($s['first_name'] ?? '')) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Record Date *</label>
          <input type="date" name="record_date" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="form-group"></div>

        <div class="sub-label">⚖️ Body Measurements</div>

        <div class="form-group">
          <label>Weight</label>
          <input type="number" name="weight" id="w_weight" placeholder="e.g. 58.5" step="0.1" min="1" max="300" oninput="calcBMI()">
          <div class="unit">kilograms (kg)</div>
        </div>
        <div class="form-group">
          <label>Height</label>
          <input type="number" name="height" id="w_height" placeholder="e.g. 160" step="0.1" min="50" max="250" oninput="calcBMI()">
          <div class="unit">centimeters (cm)</div>
        </div>
        <div class="form-group">
          <label>BMI (auto-calculated)</label>
          <input type="text" id="w_bmi_display" placeholder="Auto" readonly>
          <div class="unit">from weight &amp; height</div>
        </div>

        <div class="bmi-preview" id="w_bmi_badge">
          <span id="w_bmi_val">—</span>
          <span id="w_bmi_cat" style="color:rgba(255,255,255,.40);font-size:.76rem;font-weight:400;">Enter weight &amp; height to compute BMI</span>
        </div>

        <div class="sub-label">❤️ Vital Signs</div>

        <div class="form-group">
          <label>Blood Pressure</label>
          <input type="text" name="blood_pressure" placeholder="e.g. 120/80">
          <div class="unit">mmHg (systolic/diastolic)</div>
        </div>
        <div class="form-group">
          <label>Temperature</label>
          <input type="number" name="temperature" placeholder="e.g. 36.6" step="0.1" min="30" max="45">
          <div class="unit">degrees Celsius (°C)</div>
        </div>
        <div class="form-group">
          <label>Heart Rate</label>
          <input type="number" name="heart_rate" placeholder="e.g. 72" min="20" max="300">
          <div class="unit">beats per minute (bpm)</div>
        </div>
        <div class="form-group">
          <label>Oxygen Saturation</label>
          <input type="number" name="oxygen_sat" placeholder="e.g. 98" step="0.1" min="50" max="100">
          <div class="unit">percentage (%)</div>
        </div>
        <div class="form-group full">
          <label>Notes / Remarks</label>
          <textarea name="notes" placeholder="Additional clinical notes..."></textarea>
        </div>
      </div>
      <br>
      <button class="btn" type="submit">💾 Save Health Record</button>
    </form>
  </div>

  <!-- RECORDS TABLE -->
  <div class="section" style="animation-delay:.28s">
    <div class="section-title">📋 All Students &amp; Health Records</div>

    <form method="GET" class="filter-bar">
      <select name="student_id">
        <option value="">All Students</option>
        <?php foreach ($students as $s): ?>
          <option value="<?= (int)$s['id'] ?>" <?= $filter_student === (int)$s['id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars(($s['last_name'] ?? '') . ', ' . ($s['first_name'] ?? '')) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn-sm btn-filter">🔍 Filter</button>
      <?php if ($filter_student): ?>
        <a href="admin_health.php" class="btn-sm btn-clear">✕ Clear</a>
      <?php endif; ?>
    </form>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Student</th>
            <th>Date</th>
            <th>Weight (kg)</th>
            <th>Height (cm)</th>
            <th>BMI</th>
            <th>Blood Pressure</th>
            <th>Temp (°C)</th>
            <th>Heart Rate</th>
            <th>O₂ Sat (%)</th>
            <th>Notes</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($records)): ?>
            <tr class="empty-row"><td colspan="11">No students found.</td></tr>
          <?php else: ?>
            <?php foreach ($records as $rec): ?>
              <?php
                $has_record = isset($rec['hr_pk']) && $rec['hr_pk'] !== null && $rec['hr_pk'] !== '';
                $rec_id     = $has_record ? (int)$rec['hr_pk'] : 0;
                $bmi        = ($has_record && isset($rec['bmi']) && $rec['bmi'] !== '') ? $rec['bmi'] : null;
                $bmi_badge  = '';
                if ($bmi !== null) {
                  if ($bmi < 18.5)   $bmi_badge = 'badge-blue';
                  elseif ($bmi < 25) $bmi_badge = 'badge-green';
                  elseif ($bmi < 30) $bmi_badge = 'badge-yellow';
                  else               $bmi_badge = 'badge-red';
                }
              ?>
              <tr class="<?= $has_record ? '' : 'no-record' ?>">
                <td>
                  <span class="badge <?= $has_record ? 'badge-purple' : 'badge-gray' ?>">
                    <?= htmlspecialchars(($rec['last_name'] ?? '') . ', ' . ($rec['first_name'] ?? '')) ?>
                  </span>
                </td>
                <td><?= $has_record ? htmlspecialchars($rec['record_date'] ?? '—') : '—' ?></td>
                <td><?= $has_record ? htmlspecialchars($rec['weight']      ?? '—') : '—' ?></td>
                <td><?= $has_record ? htmlspecialchars($rec['height']      ?? '—') : '—' ?></td>
                <td>
                  <?php if ($bmi !== null): ?>
                    <span class="badge <?= $bmi_badge ?>"><?= htmlspecialchars($bmi) ?></span>
                  <?php else: ?>—<?php endif; ?>
                </td>
                <td><?= $has_record ? htmlspecialchars($rec['blood_pressure'] ?? '—') : '—' ?></td>
                <td><?= $has_record ? htmlspecialchars($rec['temperature']    ?? '—') : '—' ?></td>
                <td><?= ($has_record && !empty($rec['heart_rate']))  ? htmlspecialchars($rec['heart_rate'])  . ' bpm' : '—' ?></td>
                <td><?= ($has_record && !empty($rec['oxygen_sat']))  ? htmlspecialchars($rec['oxygen_sat'])  . '%'    : '—' ?></td>
                <td style="max-width:160px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"
                    title="<?= htmlspecialchars($rec['notes'] ?? '') ?>">
                  <?= $has_record ? htmlspecialchars($rec['notes'] ?? '—') : '—' ?>
                </td>
                <td>
                  <?php if ($rec_id): ?>
                    <form method="POST" onsubmit="return confirm('Delete this record?');" style="display:inline;">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="record_id" value="<?= $rec_id ?>">
                      <button type="submit" class="btn-delete">🗑 Delete</button>
                    </form>
                  <?php else: ?>
                    <span style="font-size:.72rem;color:rgba(255,255,255,.22);font-style:italic;">No record yet</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<script>
function calcBMI(){
  var w=parseFloat(document.getElementById('w_weight').value);
  var h=parseFloat(document.getElementById('w_height').value);
  var disp=document.getElementById('w_bmi_display');
  var val=document.getElementById('w_bmi_val');
  var cat=document.getElementById('w_bmi_cat');
  if(w>0&&h>0){
    var hm=h/100,bmi=Math.round((w/(hm*hm))*100)/100;
    disp.value=bmi;val.textContent=bmi;
    var label,color;
    if(bmi<18.5){label='Underweight';color='#7dd3fc';}
    else if(bmi<25){label='Normal weight ✓';color='#86efac';}
    else if(bmi<30){label='Overweight';color='#fde047';}
    else{label='Obese';color='#fca5a5';}
    cat.textContent=label;cat.style.color=color;
  } else {
    disp.value='';val.textContent='—';
    cat.textContent='Enter weight & height to compute BMI';
    cat.style.color='rgba(255,255,255,.40)';
  }
}

(function(){
var c1=document.getElementById('c1'),x1=c1.getContext('2d');
var c2=document.getElementById('c2'),x2=c2.getContext('2d');
var c3=document.getElementById('c3'),x3=c3.getContext('2d');
var W,H,T=0,lastT=performance.now();
function resize(){W=c1.width=c2.width=c3.width=innerWidth;H=c1.height=c2.height=c3.height=innerHeight;buildNet();buildVessels();}
window.addEventListener('resize',resize);
var auroras=[{x:.15,y:.18,r:.48,ph:0.0,sp:.00016,col:'rgba(59,130,246,'},{x:.78,y:.12,r:.42,ph:1.5,sp:.00013,col:'rgba(99,102,241,'},{x:.55,y:.68,r:.55,ph:2.8,sp:.00019,col:'rgba(56,189,248,'},{x:.90,y:.80,r:.38,ph:4.0,sp:.00015,col:'rgba(34,211,238,'},{x:.08,y:.82,r:.32,ph:5.2,sp:.00011,col:'rgba(96,165,250,'},{x:.65,y:.32,r:.28,ph:1.1,sp:.00021,col:'rgba(129,140,248,'}];
function drawAurora(ts){x1.clearRect(0,0,W,H);x1.fillStyle='#020c1b';x1.fillRect(0,0,W,H);var cg=x1.createRadialGradient(W*.5,H*.42,0,W*.5,H*.42,W*.68);cg.addColorStop(0,'rgba(59,130,246,.07)');cg.addColorStop(.6,'rgba(99,102,241,.03)');cg.addColorStop(1,'transparent');x1.fillStyle=cg;x1.fillRect(0,0,W,H);auroras.forEach(function(a){var dx=Math.sin(ts*a.sp+a.ph)*.07,dy=Math.cos(ts*a.sp*.7+a.ph)*.055,ox=(a.x+dx)*W,oy=(a.y+dy)*H,pulse=1+.09*Math.sin(ts*a.sp*1.4+a.ph),r=a.r*Math.min(W,H)*pulse,g=x1.createRadialGradient(ox,oy,0,ox,oy,r);g.addColorStop(0,a.col+'.22)');g.addColorStop(.45,a.col+'.09)');g.addColorStop(1,'transparent');x1.fillStyle=g;x1.fillRect(0,0,W,H);});var horizon=H*.46,scroll=(T*.055)%(H/15);x1.save();for(var i=0;i<=22;i++){var bx=i/22*W;x1.beginPath();x1.moveTo(W*.5+(bx-W*.5)*.004,horizon);x1.lineTo(bx,H);x1.strokeStyle='rgba(56,189,248,'+(.018+.038*(i/22))+')';x1.lineWidth=.65;x1.stroke();}for(var j=0;j<=18;j++){var fr=j/18,py=horizon+(H-horizon)*Math.pow(fr,1.65)+scroll*Math.pow(fr,1.65);if(py>H)continue;var hw=W*.5+W*.5*fr;x1.beginPath();x1.moveTo(W*.5-hw,py);x1.lineTo(W*.5+hw,py);x1.strokeStyle='rgba(56,189,248,'+(fr*.13)+')';x1.lineWidth=.6;x1.stroke();}x1.restore();}
var net=[];
function buildNet(){net=[];var n=Math.min(85,Math.floor(W*H/15000)),cols=['#38bdf8','#3b82f6','#6366f1','#22d3ee','#818cf8','#60a5fa'];for(var i=0;i<n;i++)net.push({x:Math.random()*W,y:Math.random()*H,vx:(Math.random()-.5)*.32,vy:(Math.random()-.5)*.32,r:.7+Math.random()*2.0,col:cols[Math.floor(Math.random()*cols.length)],ph:Math.random()*Math.PI*2,sp:.5+Math.random()*.9});}
function hexToRgba(hex,a){var r=parseInt(hex.slice(1,3),16),g=parseInt(hex.slice(3,5),16),b=parseInt(hex.slice(5,7),16);return'rgba('+r+','+g+','+b+','+a+')';}
function drawNet(dt){x2.save();net.forEach(function(p){p.x+=p.vx;p.y+=p.vy;if(p.x<0)p.x=W;if(p.x>W)p.x=0;if(p.y<0)p.y=H;if(p.y>H)p.y=0;p.ph+=dt*p.sp;});var maxD=168;for(var i=0;i<net.length;i++)for(var j=i+1;j<net.length;j++){var dx=net[i].x-net[j].x,dy=net[i].y-net[j].y,d=Math.sqrt(dx*dx+dy*dy);if(d<maxD){x2.beginPath();x2.moveTo(net[i].x,net[i].y);x2.lineTo(net[j].x,net[j].y);x2.strokeStyle=hexToRgba(net[i].col,(1-d/maxD)*.22);x2.lineWidth=.55;x2.stroke();}}net.forEach(function(p){var g=(Math.sin(p.ph)+1)*.5,a=.30+g*.58;x2.beginPath();x2.arc(p.x,p.y,p.r+g*1.4,0,Math.PI*2);x2.fillStyle=hexToRgba(p.col,a);x2.shadowColor=p.col;x2.shadowBlur=9;x2.fill();x2.shadowBlur=0;});x2.restore();}
var vessels=[];
function buildVessels(){vessels=[];function branch(x,y,angle,len,depth){if(depth<0||len<8)return;var ex=x+Math.cos(angle)*len,ey=y+Math.sin(angle)*len,cp1x=x+Math.cos(angle-.25)*len*.5,cp1y=y+Math.sin(angle-.25)*len*.5;vessels.push({x1:x,y1:y,x2:ex,y2:ey,cp1x:cp1x,cp1y:cp1y,a:.10+depth*.09,w:.4+depth*.5,phase:Math.random()*Math.PI*2});branch(ex,ey,angle-.38,len*.68,depth-1);branch(ex,ey,angle+.35,len*.62,depth-1);if(depth>2)branch(ex,ey,angle+.08,len*.55,depth-2);}branch(W*.02,H*.3,-.18,H*.18,5);branch(W*.02,H*.6,.22,H*.16,4);branch(W*.02,H*.8,-.10,H*.12,4);}
function drawVessels(){x2.save();vessels.forEach(function(v){var pulse=.7+.3*Math.sin(T*1.8+v.phase);x2.beginPath();x2.moveTo(v.x1,v.y1);x2.quadraticCurveTo(v.cp1x,v.cp1y,v.x2,v.y2);x2.strokeStyle='rgba(56,189,248,'+(v.a*pulse)+')';x2.lineWidth=v.w;x2.stroke();var frac=((T*.3+v.phase)%1),tx=v.x1+(v.x2-v.x1)*frac,ty=v.y1+(v.y2-v.y1)*frac;x2.beginPath();x2.arc(tx,ty,2.2,0,Math.PI*2);x2.fillStyle='rgba(96,165,250,'+(v.a*2.2)+')';x2.fill();});x2.restore();}
function drawDNA(){var hx=W*.88,ht=H*.04,hl=H*.92,amp=30,steps=110,ph=T*.95;x2.save();var p1=null,p2=null;for(var i=0;i<=steps;i++){var fr=i/steps,y=ht+fr*hl,a1=fr*Math.PI*9+ph,a2=a1+Math.PI,x1v=hx+Math.sin(a1)*amp,x2v=hx+Math.sin(a2)*amp,d1=(Math.sin(a1)+1)*.5,d2=(Math.sin(a2)+1)*.5;if(p1){x2.beginPath();x2.moveTo(p1.x,p1.y);x2.lineTo(x1v,y);x2.strokeStyle='rgba(56,189,248,'+(.16+d1*.55)+')';x2.lineWidth=1.7;x2.stroke();}if(p2){x2.beginPath();x2.moveTo(p2.x,p2.y);x2.lineTo(x2v,y);x2.strokeStyle='rgba(99,102,241,'+(.16+d2*.55)+')';x2.lineWidth=1.7;x2.stroke();}if(i%10===0){x2.beginPath();x2.moveTo(x1v,y);x2.lineTo(x2v,y);x2.strokeStyle='rgba(34,211,238,'+(Math.min(d1,d2)*.55)+')';x2.lineWidth=.9;x2.stroke();x2.beginPath();x2.arc(x1v,y,2.3,0,Math.PI*2);x2.fillStyle='rgba(56,189,248,'+(d1*.8+.14)+')';x2.fill();x2.beginPath();x2.arc(x2v,y,2.3,0,Math.PI*2);x2.fillStyle='rgba(99,102,241,'+(d2*.8+.14)+')';x2.fill();}p1={x:x1v,y:y};p2={x:x2v,y:y};}x2.restore();}
function ecg(p){p=((p%1)+1)%1;if(p<.10)return 0;if(p<.17)return Math.sin((p-.10)/.07*Math.PI)*.14;if(p<.28)return 0;if(p<.305)return-.09;if(p<.340)return 1.0;if(p<.368)return-.43;if(p<.400)return 0;if(p<.510)return Math.sin((p-.400)/.11*Math.PI)*.25;return 0;}
var ecgR=[{yF:.20,amp:82,spd:.32,off:0.00,a:.72,w:2.1,col:'rgba(56,189,248,',core:'rgba(186,230,253,'},{yF:.52,amp:60,spd:.24,off:0.35,a:.48,w:1.6,col:'rgba(99,102,241,',core:'rgba(199,210,254,'},{yF:.80,amp:44,spd:.18,off:0.68,a:.30,w:1.2,col:'rgba(34,211,238,',core:'rgba(165,243,252,'}];
function drawECG(){var period=W*.50;x3.save();ecgR.forEach(function(ln){var bY=H*ln.yF;x3.beginPath();x3.lineJoin='round';x3.lineCap='round';x3.shadowColor=ln.col+'1)';x3.shadowBlur=11;x3.strokeStyle=ln.col+ln.a+')';x3.lineWidth=ln.w;for(var px=0;px<=W;px+=1.5){var py=bY-ecg(px/period-T*ln.spd*.10+ln.off)*ln.amp;if(px===0)x3.moveTo(px,py);else x3.lineTo(px,py);}x3.stroke();x3.shadowBlur=0;x3.beginPath();x3.strokeStyle=ln.core+(ln.a*.52)+')';x3.lineWidth=ln.w*.38;for(var px2=0;px2<=W;px2+=1.5){var py2=bY-ecg(px2/period-T*ln.spd*.10+ln.off)*ln.amp;if(px2===0)x3.moveTo(px2,py2);else x3.lineTo(px2,py2);}x3.stroke();});x3.restore();}
var mri=[{cx:.14,cy:.22,r:62,spd:.50,a:.38,col:'rgba(56,189,248,'},{cx:.86,cy:.78,r:50,spd:-.40,a:.30,col:'rgba(99,102,241,'},{cx:.92,cy:.35,r:40,spd:.65,a:.24,col:'rgba(34,211,238,'}];
function drawMRI(){x3.save();mri.forEach(function(m){var rx=m.cx*W,ry=m.cy*H,ang=T*m.spd;x3.beginPath();x3.arc(rx,ry,m.r,0,Math.PI*2);x3.strokeStyle=m.col+m.a+')';x3.lineWidth=.9;x3.setLineDash([5,8]);x3.stroke();x3.setLineDash([]);x3.beginPath();x3.arc(rx,ry,m.r*.55,0,Math.PI*2);x3.strokeStyle=m.col+(m.a*.5)+')';x3.lineWidth=.6;x3.setLineDash([3,7]);x3.stroke();x3.setLineDash([]);var bx=rx+Math.cos(ang)*m.r,by=ry+Math.sin(ang)*m.r,g=x3.createLinearGradient(rx,ry,bx,by);g.addColorStop(0,m.col+'0)');g.addColorStop(1,m.col+(m.a*1.5)+')');x3.beginPath();x3.moveTo(rx,ry);x3.lineTo(bx,by);x3.strokeStyle=g;x3.lineWidth=1.8;x3.stroke();x3.beginPath();x3.arc(rx,ry,m.r,ang-.9,ang);x3.strokeStyle=m.col+(m.a*.38)+')';x3.lineWidth=m.r*.65;x3.stroke();x3.strokeStyle=m.col+(m.a*1.4)+')';x3.lineWidth=1.0;x3.beginPath();x3.moveTo(rx-10,ry);x3.lineTo(rx+10,ry);x3.moveTo(rx,ry-10);x3.lineTo(rx,ry+10);x3.stroke();x3.beginPath();x3.arc(bx,by,4,0,Math.PI*2);x3.fillStyle=m.col+(m.a*2.4)+')';x3.shadowColor=m.col+'1)';x3.shadowBlur=12;x3.fill();x3.shadowBlur=0;});x3.restore();}
var cells=[{cx:.28,cy:.76,r:52,pts:8,ph:0,sp:.28,col:'rgba(56,189,248,'},{cx:.70,cy:.22,r:40,pts:7,ph:1.8,sp:.36,col:'rgba(99,102,241,'},{cx:.48,cy:.55,r:32,pts:9,ph:3.2,sp:.42,col:'rgba(34,211,238,'},{cx:.82,cy:.52,r:26,pts:6,ph:0.8,sp:.55,col:'rgba(96,165,250,'}];
function drawCells(){x3.save();cells.forEach(function(c){x3.beginPath();for(var k=0;k<=c.pts;k++){var ang=k/c.pts*Math.PI*2,w=1+.20*Math.sin(c.ph+T*c.sp+k*1.4),rx=c.cx*W+Math.cos(ang)*c.r*w,ry=c.cy*H+Math.sin(ang)*c.r*w;if(k===0)x3.moveTo(rx,ry);else x3.lineTo(rx,ry);}x3.closePath();x3.strokeStyle=c.col+'.30)';x3.lineWidth=1.2;x3.stroke();x3.beginPath();x3.arc(c.cx*W,c.cy*H,4.5,0,Math.PI*2);x3.fillStyle=c.col+'.58)';x3.fill();x3.beginPath();x3.arc(c.cx*W,c.cy*H,c.r*.45,0,Math.PI*2);x3.strokeStyle=c.col+'.18)';x3.lineWidth=.7;x3.setLineDash([3,5]);x3.stroke();x3.setLineDash([]);});x3.restore();}
var rain=[];for(var ri=0;ri<22;ri++)rain.push({x:0,y:Math.random()*500,spd:.55+Math.random()*1.5,len:16+Math.random()*58,a:.06+Math.random()*.16});
function initRain(){rain.forEach(function(r){r.x=W*.58+Math.random()*W*.44;});}
function drawRain(dt){x3.save();rain.forEach(function(r){r.y+=r.spd*dt*60;if(r.y-r.len>H){r.y=-r.len;r.x=W*.58+Math.random()*W*.44;}var g=x3.createLinearGradient(r.x,r.y-r.len,r.x,r.y);g.addColorStop(0,'rgba(56,189,248,0)');g.addColorStop(1,'rgba(56,189,248,'+r.a+')');x3.beginPath();x3.moveTo(r.x,r.y-r.len);x3.lineTo(r.x,r.y);x3.strokeStyle=g;x3.lineWidth=.9;x3.stroke();});x3.restore();}
function frame(now){var dt=Math.min((now-lastT)/1000,.05);lastT=now;T+=dt;drawAurora(now);x2.clearRect(0,0,W,H);drawNet(dt);drawVessels();drawDNA();x3.clearRect(0,0,W,H);drawECG();drawMRI();drawCells();drawRain(dt);requestAnimationFrame(frame);}
resize();initRain();requestAnimationFrame(frame);
})();
</script>
</body>
</html>