<?php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Sat, 01 Jan 2000 00:00:00 GMT");

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit();
}

$host     = "localhost";
$dbname   = "shms";
$username = "root";
$password = "";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

$user_id  = $_SESSION['user_id'];
$adminQ   = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$adminQ->execute([$user_id]);
$admin    = $adminQ->fetch();
$fullname = trim(($admin['first_name'] ?? 'Admin') . ' ' . ($admin['last_name'] ?? ''));
$initial  = strtoupper(substr($fullname, 0, 1)) ?: 'A';

// --- Stats ---
$total_students     = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
$total_records      = $pdo->query("SELECT COUNT(*) FROM health_records")->fetchColumn();
$total_vax          = $pdo->query("SELECT COUNT(*) FROM vaccinations")->fetchColumn();
$total_pending      = $pdo->query("SELECT COUNT(*) FROM appointments WHERE status = 'Pending'")->fetchColumn();
try {
    $this_month_records = $pdo->query("SELECT COUNT(*) FROM health_records WHERE MONTH(record_date)=MONTH(NOW()) AND YEAR(record_date)=YEAR(NOW())")->fetchColumn();
} catch (PDOException $e) {
    $this_month_records = $pdo->query("SELECT COUNT(*) FROM health_records")->fetchColumn();
}

// --- Student Directory ---
$students = $pdo->query("SELECT u.id, u.first_name, u.last_name, u.username, u.course, u.email,
    (SELECT COUNT(*) FROM health_records WHERE user_id = u.id) AS rec_count,
    (SELECT COUNT(*) FROM vaccinations WHERE user_id = u.id) AS vax_count,
    (SELECT COUNT(*) FROM appointments WHERE user_id = u.id) AS apt_count
    FROM users u
    WHERE u.role = 'student'
    ORDER BY u.last_name ASC")->fetchAll(PDO::FETCH_ASSOC);

// --- AJAX: fetch single student detail for modal ---
if (isset($_GET['ajax_student']) && is_numeric($_GET['ajax_student'])) {
    header('Content-Type: application/json');
    $sid = (int)$_GET['ajax_student'];
    $st = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'student'");
    $st->execute([$sid]);
    $stu = $st->fetch(PDO::FETCH_ASSOC);
    if (!$stu) { echo json_encode(['error'=>'Student not found']); exit; }
    try { $hrQ = $pdo->prepare("SELECT * FROM health_records WHERE user_id = ? ORDER BY record_date DESC LIMIT 10"); $hrQ->execute([$sid]); $hrecs = $hrQ->fetchAll(PDO::FETCH_ASSOC); } catch(PDOException $e) { $hrecs = []; }
    try { $vxQ = $pdo->prepare("SELECT * FROM vaccinations WHERE user_id = ? ORDER BY date_administered DESC LIMIT 10"); $vxQ->execute([$sid]); $vaxs = $vxQ->fetchAll(PDO::FETCH_ASSOC); } catch(PDOException $e) { $vaxs = []; }
    try { $apQ = $pdo->prepare("SELECT * FROM appointments WHERE user_id = ? ORDER BY appointment_date DESC LIMIT 10"); $apQ->execute([$sid]); $apts = $apQ->fetchAll(PDO::FETCH_ASSOC); } catch(PDOException $e) { $apts = []; }
    // FIX: use consistent keys that JS expects
    echo json_encode([
        'student'      => $stu,
        'health'       => $hrecs,
        'vaccinations' => $vaxs,
        'appointments' => $apts
    ]);
    exit;
}

// --- AJAX: Edit student ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_student') {
    header('Content-Type: application/json');
    $sid        = (int)($_POST['id'] ?? 0);
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name  = trim($_POST['last_name'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $course     = trim($_POST['course'] ?? '');
    $username   = trim($_POST['username'] ?? '');

    if (!$sid || !$first_name || !$last_name) {
        echo json_encode(['success' => false, 'message' => 'Name fields are required.']);
        exit;
    }
    try {
        $upd = $pdo->prepare("UPDATE users SET first_name=?, last_name=?, email=?, course=?, username=? WHERE id=? AND role='student'");
        $upd->execute([$first_name, $last_name, $email, $course, $username, $sid]);
        echo json_encode([
            'success'    => true,
            'message'    => 'Student updated successfully.',
            'student'    => [
                'id'         => $sid,
                'first_name' => $first_name,
                'last_name'  => $last_name,
                'email'      => $email,
                'course'     => $course,
                'username'   => $username
            ]
        ]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}

// --- AJAX: Delete student ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_student') {
    header('Content-Type: application/json');
    $sid = (int)($_POST['id'] ?? 0);
    if (!$sid) { echo json_encode(['success' => false, 'message' => 'Invalid student ID.']); exit; }
    try {
        $pdo->prepare("DELETE FROM health_records WHERE user_id = ?")->execute([$sid]);
        $pdo->prepare("DELETE FROM vaccinations WHERE user_id = ?")->execute([$sid]);
        $pdo->prepare("DELETE FROM appointments WHERE user_id = ?")->execute([$sid]);
        $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'student'")->execute([$sid]);
        echo json_encode(['success' => true, 'message' => 'Student deleted successfully.']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard – HealthTrack</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;1,400&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --navy:#020c1b;--sky:#38bdf8;--blue:#3b82f6;--cyan:#22d3ee;--indigo:#6366f1;
  --text:#e2e8f0;--muted:rgba(255,255,255,.45);
  --border:rgba(56,189,248,.18);--border-i:rgba(99,102,241,.22);
  --card:rgba(4,18,46,0.82);--sidebar:240px;
}
html,body{height:100%;}
body{font-family:'DM Sans',sans-serif;background:var(--navy);color:var(--text);min-height:100vh;display:flex;overflow-x:hidden;}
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
.s1{width:140px;height:140px;top:20%;left:14%;animation-duration:5.5s;animation-delay:0s;border:1.5px solid rgba(56,189,248,.35)}
.s2{width:90px;height:90px;top:20%;left:14%;animation-duration:5.5s;animation-delay:1.8s;border:1.5px solid rgba(56,189,248,.22)}
.s3{width:120px;height:120px;top:78%;left:86%;animation-duration:6.0s;animation-delay:0.9s;border:1.5px solid rgba(99,102,241,.30)}
.s4{width:75px;height:75px;top:78%;left:86%;animation-duration:6.0s;animation-delay:2.7s;border:1.5px solid rgba(99,102,241,.18)}
.s5{width:150px;height:150px;top:48%;left:96%;animation-duration:7.0s;animation-delay:1.5s;border:1.5px solid rgba(34,211,238,.25)}
.s6{width:95px;height:95px;top:48%;left:96%;animation-duration:7.0s;animation-delay:3.5s;border:1.5px solid rgba(34,211,238,.15)}
@keyframes sonPulse{0%{transform:translate(-50%,-50%) scale(.12);opacity:1}100%{transform:translate(-50%,-50%) scale(3.2);opacity:0}}
.cw{position:fixed;inset:0;z-index:3;pointer-events:none;overflow:hidden}
.mc{position:absolute;opacity:0;animation:mcRise linear infinite}
.mc::before,.mc::after{content:'';position:absolute;background:rgba(56,189,248,.42);border-radius:1.5px}
.mc:nth-child(odd)::before{width:5px;height:16px;left:5.5px;top:0}.mc:nth-child(odd)::after{width:16px;height:5px;left:0;top:5.5px}
.mc:nth-child(even)::before{width:4px;height:12px;left:4px;top:0}.mc:nth-child(even)::after{width:12px;height:4px;left:0;top:4px}
@keyframes mcRise{0%{transform:translateY(108vh) rotate(0deg);opacity:0}7%{opacity:.9}90%{opacity:.4}100%{transform:translateY(-70px) rotate(200deg);opacity:0}}
.mc:nth-child(1){left:4%;animation-duration:22s;animation-delay:0s}.mc:nth-child(2){left:12%;animation-duration:29s;animation-delay:5s}.mc:nth-child(3){left:20%;animation-duration:19s;animation-delay:11s}.mc:nth-child(4){left:30%;animation-duration:33s;animation-delay:2s}.mc:nth-child(5){left:40%;animation-duration:24s;animation-delay:16s}.mc:nth-child(6){left:50%;animation-duration:21s;animation-delay:8s}.mc:nth-child(7){left:60%;animation-duration:27s;animation-delay:13s}.mc:nth-child(8){left:70%;animation-duration:18s;animation-delay:3s}.mc:nth-child(9){left:80%;animation-duration:31s;animation-delay:19s}.mc:nth-child(10){left:90%;animation-duration:25s;animation-delay:7s}.mc:nth-child(11){left:7%;animation-duration:28s;animation-delay:26s}.mc:nth-child(12){left:55%;animation-duration:20s;animation-delay:14s}
.or{position:fixed;border-radius:50%;border:1px dashed;pointer-events:none;z-index:3;animation:orSpin linear infinite}
.or1{width:190px;height:190px;top:-55px;left:-55px;border-color:rgba(56,189,248,.16);animation-duration:28s}
.or2{width:120px;height:120px;top:-22px;left:-22px;border-color:rgba(99,102,241,.14);animation-duration:20s;animation-direction:reverse}
.or3{width:210px;height:210px;bottom:-65px;right:-65px;border-color:rgba(34,211,238,.13);animation-duration:34s}
.or4{width:135px;height:135px;bottom:-33px;right:-33px;border-color:rgba(56,189,248,.11);animation-duration:22s;animation-direction:reverse}
@keyframes orSpin{to{transform:rotate(360deg)}}
.vig{position:fixed;inset:0;z-index:4;pointer-events:none;background:radial-gradient(ellipse 78% 72% at 50% 50%,transparent 28%,rgba(2,8,22,.72) 100%),linear-gradient(180deg,rgba(2,10,28,.22) 0%,transparent 18%,transparent 82%,rgba(2,10,28,.24) 100%);}

/* ── Sidebar ── */
.sidebar{width:var(--sidebar);min-height:100vh;background:rgba(4,15,44,0.88);border-right:1px solid var(--border-i);backdrop-filter:blur(22px);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:200;overflow-y:auto;}
.sidebar-header{text-align:center;padding:22px 20px 18px;border-bottom:1px solid rgba(99,102,241,.15);}
.sidebar-header h2{font-family:'Playfair Display',serif;font-size:1.15rem;color:#fff;}
.sidebar-header p{font-size:.68rem;letter-spacing:.12em;text-transform:uppercase;color:var(--muted);margin-top:3px;}
.user-block{display:flex;flex-direction:column;align-items:center;padding:18px 16px 14px;border-bottom:1px solid rgba(99,102,241,.12);}
.avatar{width:52px;height:52px;border-radius:50%;background:linear-gradient(135deg,#7c3aed,#6366f1);display:flex;align-items:center;justify-content:center;font-size:1.3rem;font-weight:700;color:#fff;margin-bottom:10px;box-shadow:0 0 0 3px rgba(99,102,241,.30);}
.sidebar-name{font-size:.84rem;font-weight:600;color:var(--text);text-align:center;}
.sidebar-role{font-size:.68rem;color:rgba(167,139,250,.85);letter-spacing:.10em;text-transform:uppercase;margin-top:4px;}
nav{flex:1;padding:12px 0;}
nav a{display:flex;align-items:center;gap:10px;padding:10px 22px;font-size:.86rem;color:rgba(255,255,255,.60);text-decoration:none;transition:all .2s;border-left:3px solid transparent;white-space:nowrap;}
nav a:hover,nav a.active{color:#fff;background:rgba(99,102,241,.15);border-left-color:#6366f1;}
.sidebar-footer{padding:14px 20px;border-top:1px solid rgba(99,102,241,.12);margin-top:auto;}
.logout-btn{display:block;width:100%;padding:9px;background:rgba(220,50,50,.14);border:1px solid rgba(255,100,100,.22);color:#fca5a5;border-radius:8px;font-size:.84rem;text-align:center;text-decoration:none;transition:background .2s;}
.logout-btn:hover{background:rgba(220,50,50,.28);}
.hamburger{display:none;position:fixed;top:14px;left:14px;z-index:500;background:rgba(4,18,46,.9);border:1px solid rgba(99,102,241,.3);border-radius:8px;padding:8px 10px;cursor:pointer;flex-direction:column;gap:4px;}
.hamburger span{display:block;width:20px;height:2px;background:#a5b4fc;border-radius:2px;}

/* ── Main content ── */
.main{margin-left:var(--sidebar);flex:1;padding:28px 28px 40px;min-height:100vh;overflow-y:auto;position:relative;z-index:10;}
.topbar{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:22px;flex-wrap:wrap;gap:10px;}
.topbar-left h1{font-family:'Playfair Display',serif;font-size:1.55rem;color:#fff;line-height:1.2;}
.topbar-left .sub{font-size:.78rem;color:var(--muted);margin-top:3px;}
.topbar-right{display:flex;align-items:center;gap:10px;}
.admin-tag{background:rgba(99,102,241,.18);border:1px solid rgba(99,102,241,.35);color:#a5b4fc;border-radius:20px;padding:4px 12px;font-size:.72rem;font-weight:600;letter-spacing:.08em;}
.date-tag{font-size:.78rem;color:var(--muted);background:rgba(99,102,241,.08);border:1px solid var(--border-i);border-radius:8px;padding:6px 12px;}
.section-label{font-size:.68rem;letter-spacing:.12em;text-transform:uppercase;color:rgba(99,102,241,.65);display:flex;align-items:center;gap:8px;margin:18px 0 10px;}
.section-label::after{content:'';flex:1;height:1px;background:linear-gradient(90deg,rgba(99,102,241,.25),transparent);}

/* ── Stat cards ── */
.stat-row{display:grid;grid-template-columns:repeat(5,1fr);gap:12px;margin-bottom:18px;}
.stat-card{background:var(--card);border:1px solid var(--border-i);border-radius:13px;padding:16px 18px;position:relative;overflow:hidden;backdrop-filter:blur(16px);}
.stat-card::before{content:'';position:absolute;top:0;left:0;right:0;height:1px;background:linear-gradient(90deg,transparent,rgba(56,189,248,.9),rgba(34,211,238,.9),rgba(99,102,241,.9),transparent);background-size:200% 100%;animation:shimmer 4s linear infinite;}
@keyframes shimmer{0%{background-position:200% 0}100%{background-position:-200% 0}}
.stat-label{font-size:.68rem;letter-spacing:.10em;text-transform:uppercase;color:var(--muted);margin-bottom:6px;}
.stat-value{font-size:1.8rem;font-weight:700;background:linear-gradient(135deg,#fff,#a5b4fc);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;}
.stat-sub{font-size:.70rem;color:rgba(255,255,255,.32);margin-top:2px;}

/* ── Cards ── */
.card{background:var(--card);border:1px solid var(--border-i);border-radius:13px;padding:20px 22px;position:relative;overflow:hidden;backdrop-filter:blur(16px);margin-bottom:16px;}
.card::before{content:'';position:absolute;top:0;left:0;right:0;height:1px;background:linear-gradient(90deg,transparent,rgba(99,102,241,.6),rgba(56,189,248,.4),transparent);}
.card-title{font-family:'Playfair Display',serif;font-size:.98rem;color:#fff;display:flex;align-items:center;gap:8px;margin-bottom:16px;padding-bottom:11px;border-bottom:1px solid rgba(99,102,241,.12);}
.card-title::after{content:'';flex:1;height:1px;background:linear-gradient(90deg,rgba(99,102,241,.25),transparent);}

/* ── Table ── */
.table-wrap{overflow-x:auto;}
table{width:100%;border-collapse:collapse;min-width:600px;}
thead th{font-size:.68rem;letter-spacing:.10em;text-transform:uppercase;color:var(--muted);padding:9px 12px;border-bottom:1px solid rgba(99,102,241,.15);text-align:left;white-space:nowrap;}
thead th:last-child{min-width:180px;}
tbody tr{transition:background .15s;}
tbody tr:hover{background:rgba(99,102,241,.08);}
tbody td{padding:10px 12px;font-size:.84rem;color:rgba(255,255,255,.80);border-bottom:1px solid rgba(255,255,255,.04);vertical-align:middle;}
tbody td:last-child{white-space:nowrap;}
.empty-row td{text-align:center;color:rgba(255,255,255,.28);font-style:italic;padding:28px;}
.badge{display:inline-block;padding:2px 9px;border-radius:20px;font-size:.70rem;font-weight:600;}
.badge-blue{background:rgba(59,130,246,.18);color:#93c5fd;border:1px solid rgba(59,130,246,.22);}
.badge-green{background:rgba(34,197,94,.18);color:#86efac;border:1px solid rgba(34,197,94,.22);}
.badge-yellow{background:rgba(234,179,8,.18);color:#fde047;border:1px solid rgba(234,179,8,.22);}
.btn-sm{padding:5px 10px;border:none;border-radius:6px;font-size:.72rem;font-weight:600;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:4px;transition:all .15s;white-space:nowrap;line-height:1.3;}
.btn-view{background:rgba(59,130,246,.18);color:#93c5fd;border:1px solid rgba(59,130,246,.28);}
.btn-view:hover{background:rgba(59,130,246,.38);color:#fff;}
.btn-edit{background:rgba(234,179,8,.16);color:#fde047;border:1px solid rgba(234,179,8,.28);}
.btn-edit:hover{background:rgba(234,179,8,.34);color:#fff;}
.btn-delete{background:rgba(239,68,68,.16);color:#fca5a5;border:1px solid rgba(239,68,68,.28);}
.btn-delete:hover{background:rgba(239,68,68,.34);color:#fff;}
.action-btns{display:flex;gap:5px;flex-wrap:nowrap;align-items:center;}
.search-bar{width:100%;padding:9px 13px;background:rgba(255,255,255,.05);border:1px solid var(--border-i);border-radius:8px;color:#fff;font-size:.88rem;outline:none;margin-bottom:14px;transition:border-color .2s;font-family:'DM Sans',sans-serif;}
.search-bar::placeholder{color:rgba(255,255,255,.32);}
.search-bar:focus{border-color:#6366f1;background:rgba(99,102,241,.06);}

/* ── Toast notification ── */
.toast{position:fixed;bottom:28px;right:28px;z-index:9999;padding:12px 20px;border-radius:10px;font-size:.85rem;font-weight:600;display:flex;align-items:center;gap:10px;box-shadow:0 8px 32px rgba(0,0,0,.4);transform:translateY(80px);opacity:0;transition:all .35s cubic-bezier(.34,1.56,.64,1);pointer-events:none;}
.toast.show{transform:translateY(0);opacity:1;}
.toast-success{background:rgba(34,197,94,.18);border:1px solid rgba(34,197,94,.35);color:#86efac;}
.toast-error{background:rgba(239,68,68,.18);border:1px solid rgba(239,68,68,.35);color:#fca5a5;}

/* ── MODAL ── */
.modal-bg{display:none;position:fixed;inset:0;z-index:900;background:rgba(2,8,22,.78);backdrop-filter:blur(6px);align-items:center;justify-content:center;}
.modal-bg.show{display:flex;}
.modal{background:rgba(4,15,44,.97);border:1px solid rgba(99,102,241,.35);border-radius:16px;width:min(860px,94vw);max-height:88vh;overflow-y:auto;position:relative;box-shadow:0 0 60px rgba(99,102,241,.25),0 0 120px rgba(56,189,248,.10);}
.modal::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,transparent,rgba(56,189,248,.9),rgba(99,102,241,.9),rgba(34,211,238,.9),transparent);border-radius:16px 16px 0 0;}
.modal-head{display:flex;align-items:center;justify-content:space-between;padding:20px 24px 16px;border-bottom:1px solid rgba(99,102,241,.15);}
.modal-head h2{font-family:'Playfair Display',serif;font-size:1.15rem;color:#fff;display:flex;align-items:center;gap:10px;}
.modal-close{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);color:rgba(255,255,255,.6);border-radius:8px;width:32px;height:32px;font-size:1.1rem;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .15s;flex-shrink:0;}
.modal-close:hover{background:rgba(220,50,50,.2);border-color:rgba(255,100,100,.3);color:#fca5a5;}
.modal-body{padding:20px 24px 24px;}
.modal-loading{text-align:center;padding:48px 0;color:var(--muted);font-size:.88rem;}
.modal-error{text-align:center;padding:32px 0;color:#fca5a5;font-size:.88rem;}
.stu-profile{display:grid;grid-template-columns:auto 1fr;gap:18px;align-items:center;margin-bottom:20px;padding:16px 18px;background:rgba(99,102,241,.07);border:1px solid rgba(99,102,241,.16);border-radius:12px;}
.stu-avatar{width:60px;height:60px;border-radius:50%;background:linear-gradient(135deg,#3b82f6,#6366f1);display:flex;align-items:center;justify-content:center;font-size:1.5rem;font-weight:700;color:#fff;box-shadow:0 0 0 3px rgba(99,102,241,.3);}
.stu-info h3{font-size:1.05rem;font-weight:600;color:#fff;margin-bottom:4px;}
.stu-meta{display:flex;flex-wrap:wrap;gap:8px;margin-top:6px;}
.stu-meta span{font-size:.72rem;color:rgba(255,255,255,.55);background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.10);border-radius:20px;padding:2px 10px;}
.modal-tabs{display:flex;gap:6px;margin-bottom:16px;border-bottom:1px solid rgba(99,102,241,.14);padding-bottom:0;}
.tab-btn{padding:8px 16px;font-size:.78rem;font-weight:600;background:none;border:none;color:rgba(255,255,255,.45);cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-1px;transition:all .2s;font-family:'DM Sans',sans-serif;}
.tab-btn.active{color:#a5b4fc;border-bottom-color:#6366f1;}
.tab-btn:hover{color:rgba(255,255,255,.75);}
.tab-pane{display:none;}
.tab-pane.active{display:block;}
.mini-table{width:100%;border-collapse:collapse;font-size:.81rem;}
.mini-table th{font-size:.65rem;letter-spacing:.09em;text-transform:uppercase;color:var(--muted);padding:7px 10px;border-bottom:1px solid rgba(99,102,241,.13);text-align:left;}
.mini-table td{padding:8px 10px;color:rgba(255,255,255,.78);border-bottom:1px solid rgba(255,255,255,.04);vertical-align:top;}
.mini-table tr:last-child td{border-bottom:none;}
.mini-table tr:hover td{background:rgba(99,102,241,.07);}
.no-data{text-align:center;padding:28px;color:rgba(255,255,255,.28);font-size:.82rem;font-style:italic;}
.pill{display:inline-block;padding:2px 8px;border-radius:20px;font-size:.68rem;font-weight:600;}
.pill-pending{background:rgba(234,179,8,.16);color:#fde047;border:1px solid rgba(234,179,8,.22);}
.pill-approved,.pill-completed{background:rgba(34,197,94,.16);color:#86efac;border:1px solid rgba(34,197,94,.22);}
.pill-cancelled,.pill-rejected{background:rgba(239,68,68,.16);color:#fca5a5;border:1px solid rgba(239,68,68,.22);}

/* ── Edit Modal ── */
.edit-modal{background:rgba(4,15,44,.98);border:1px solid rgba(234,179,8,.30);border-radius:16px;width:min(520px,94vw);position:relative;box-shadow:0 0 60px rgba(234,179,8,.15);}
.edit-modal::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,transparent,rgba(234,179,8,.9),rgba(251,191,36,.9),transparent);border-radius:16px 16px 0 0;}
.form-group{margin-bottom:14px;}
.form-label{display:block;font-size:.72rem;letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.55);margin-bottom:6px;font-weight:600;}
.form-input{width:100%;padding:9px 13px;background:rgba(255,255,255,.06);border:1px solid rgba(99,102,241,.25);border-radius:8px;color:#fff;font-size:.88rem;font-family:'DM Sans',sans-serif;outline:none;transition:border-color .2s;}
.form-input:focus{border-color:#fde047;background:rgba(234,179,8,.05);}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
.modal-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:20px;padding-top:16px;border-top:1px solid rgba(99,102,241,.12);}
.btn-save{padding:9px 22px;background:linear-gradient(135deg,rgba(234,179,8,.25),rgba(251,191,36,.18));border:1px solid rgba(234,179,8,.40);color:#fde047;border-radius:8px;font-size:.84rem;font-weight:700;cursor:pointer;font-family:'DM Sans',sans-serif;transition:all .2s;}
.btn-save:hover{background:linear-gradient(135deg,rgba(234,179,8,.40),rgba(251,191,36,.30));color:#fff;}
.btn-save:disabled{opacity:.5;cursor:not-allowed;}
.btn-cancel{padding:9px 18px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);color:rgba(255,255,255,.55);border-radius:8px;font-size:.84rem;font-weight:600;cursor:pointer;font-family:'DM Sans',sans-serif;transition:all .2s;}
.btn-cancel:hover{background:rgba(255,255,255,.12);color:#fff;}

/* ── Confirm Delete Modal ── */
.confirm-modal{background:rgba(4,15,44,.98);border:1px solid rgba(239,68,68,.30);border-radius:16px;width:min(420px,94vw);position:relative;box-shadow:0 0 60px rgba(239,68,68,.15);}
.confirm-modal::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,transparent,rgba(239,68,68,.9),rgba(248,113,113,.9),transparent);border-radius:16px 16px 0 0;}
.confirm-body{padding:28px 26px 24px;text-align:center;}
.confirm-icon{font-size:2.8rem;margin-bottom:12px;}
.confirm-title{font-family:'Playfair Display',serif;font-size:1.1rem;color:#fff;margin-bottom:8px;}
.confirm-text{font-size:.84rem;color:rgba(255,255,255,.55);line-height:1.55;margin-bottom:22px;}
.confirm-name{color:#fca5a5;font-weight:600;}
.btn-confirm-delete{padding:10px 26px;background:linear-gradient(135deg,rgba(239,68,68,.28),rgba(220,38,38,.20));border:1px solid rgba(239,68,68,.45);color:#fca5a5;border-radius:8px;font-size:.86rem;font-weight:700;cursor:pointer;font-family:'DM Sans',sans-serif;transition:all .2s;}
.btn-confirm-delete:hover{background:linear-gradient(135deg,rgba(239,68,68,.45),rgba(220,38,38,.35));color:#fff;}
.btn-confirm-delete:disabled{opacity:.5;cursor:not-allowed;}

/* ── Responsive ── */
@media(max-width:1200px){.stat-row{grid-template-columns:repeat(3,1fr);}}
@media(max-width:900px){.stat-row{grid-template-columns:repeat(2,1fr);}.sidebar{transform:translateX(-100%);}.sidebar.open{transform:translateX(0);}.main{margin-left:0;padding:20px 14px;padding-top:60px;}.hamburger{display:flex;}.stu-profile{grid-template-columns:1fr;}.form-row{grid-template-columns:1fr;}}
@media(max-width:560px){.stat-row{grid-template-columns:1fr 1fr;}.modal-tabs{flex-wrap:wrap;}}
</style>
</head>
<body>

<div class="ab ab1"></div><div class="ab ab2"></div><div class="ab ab3"></div><div class="ab ab4"></div>
<canvas id="c1"></canvas><canvas id="c2"></canvas><canvas id="c3"></canvas>
<div class="hex"></div><div class="vig"></div>
<div class="son s1"></div><div class="son s2"></div><div class="son s3"></div><div class="son s4"></div><div class="son s5"></div><div class="son s6"></div>
<div class="cw"><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div></div>
<div class="or or1"></div><div class="or or2"></div><div class="or or3"></div><div class="or or4"></div>

<!-- Toast -->
<div class="toast" id="toast"></div>

<button class="hamburger" id="hamburger" onclick="toggleSidebar()"><span></span><span></span><span></span></button>

<aside class="sidebar" id="sidebar">
  <div class="sidebar-header"><h2>HealthTrack</h2><p>ICAS Admin Panel</p></div>
  <div class="user-block">
    <div class="avatar"><?= htmlspecialchars($initial) ?></div>
    <div class="sidebar-name"><?= htmlspecialchars($fullname) ?></div>
    <div class="sidebar-role">Administrator</div>
  </div>
  <nav>
    <a href="admin_dashboard.php" class="active">🏠 Dashboard</a>
    <a href="admin_health.php">🩺 Health Records</a>
    <a href="admin_vaccinations.php">💉 Vaccinations</a>
    <a href="admin_appointments.php">📅 Appointments</a>
    <a href="admin_announcements.php">📢 Announcements</a>
  </nav>
  <div class="sidebar-footer"><a href="logout.php" class="logout-btn">🚪 Logout</a></div>
</aside>

<main class="main">

  <div class="topbar">
    <div class="topbar-left">
      <h1>Admin Dashboard 🛡️</h1>
      <div class="sub">Logged in as <strong><?= htmlspecialchars($fullname) ?></strong> — Overview of all student health activity</div>
    </div>
    <div class="topbar-right">
      <span class="date-tag"><?= date('l, F j, Y') ?></span>
      <span class="admin-tag">ADMINISTRATOR</span>
    </div>
  </div>

  <div class="section-label">📊 System Overview</div>
  <div class="stat-row">
    <div class="stat-card"><div class="stat-label">Total Students</div><div class="stat-value" id="stat-students"><?= $total_students ?></div><div class="stat-sub">Registered</div></div>
    <div class="stat-card"><div class="stat-label">Health Records</div><div class="stat-value"><?= $total_records ?></div><div class="stat-sub">All records</div></div>
    <div class="stat-card"><div class="stat-label">Vaccinations</div><div class="stat-value"><?= $total_vax ?></div><div class="stat-sub">On file</div></div>
    <div class="stat-card"><div class="stat-label">Pending Appts.</div><div class="stat-value"><?= $total_pending ?></div><div class="stat-sub">Awaiting action</div></div>
    <div class="stat-card"><div class="stat-label">This Month</div><div class="stat-value"><?= $this_month_records ?></div><div class="stat-sub">New records</div></div>
  </div>

  <!-- Student Directory -->
  <div class="section-label">👨‍🎓 All Students</div>
  <div class="card" style="margin-bottom:0;">
    <div class="card-title">Student Directory <span id="student-count-label" style="font-size:.80rem;font-weight:400;color:var(--muted);font-family:'DM Sans',sans-serif;">(<?= count($students) ?> registered)</span></div>
    <input class="search-bar" type="text" id="studentSearch" placeholder="🔍 Search by name, course, username..." onkeyup="filterStudents()">
    <div class="table-wrap">
      <table id="studentTable">
        <thead>
          <tr>
            <th>Name</th>
            <th>Course</th>
            <th>Username</th>
            <th>Email</th>
            <th>Records</th>
            <th>Vaccinations</th>
            <th>Appointments</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($students)): ?>
            <tr class="empty-row"><td colspan="8">No students registered yet.</td></tr>
          <?php else: foreach ($students as $s): ?>
            <tr id="row-<?= (int)$s['id'] ?>"
                data-id="<?= (int)$s['id'] ?>"
                data-first="<?= htmlspecialchars($s['first_name'], ENT_QUOTES) ?>"
                data-last="<?= htmlspecialchars($s['last_name'], ENT_QUOTES) ?>"
                data-email="<?= htmlspecialchars($s['email'] ?? '', ENT_QUOTES) ?>"
                data-course="<?= htmlspecialchars($s['course'] ?? '', ENT_QUOTES) ?>"
                data-username="<?= htmlspecialchars($s['username'] ?? '', ENT_QUOTES) ?>">
              <td class="col-name"><?= htmlspecialchars($s['first_name'] . ' ' . $s['last_name']) ?></td>
              <td class="col-course"><?= htmlspecialchars($s['course'] ?? '—') ?></td>
              <td class="col-username"><?= htmlspecialchars($s['username'] ?? '—') ?></td>
              <td class="col-email"><?= htmlspecialchars($s['email'] ?? '—') ?></td>
              <td><span class="badge badge-blue"><?= $s['rec_count'] ?></span></td>
              <td><span class="badge badge-green"><?= $s['vax_count'] ?></span></td>
              <td><span class="badge badge-yellow"><?= $s['apt_count'] ?></span></td>
              <td>
                <div class="action-btns">
                  <button class="btn-sm btn-view" onclick="openStudent(this)">👁 View</button>
                  <button class="btn-sm btn-edit" onclick="openEdit(this)">✏️ Edit</button>
                  <button class="btn-sm btn-delete" onclick="openDelete(this)">🗑 Del</button>
                </div>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</main>

<!-- ── View Student Modal ── -->
<div class="modal-bg" id="studentModal" onclick="closeOnBg(event,'studentModal')">
  <div class="modal" id="modalBox">
    <div class="modal-head">
      <h2>👤 <span id="modalTitle">Student Profile</span></h2>
      <button class="modal-close" onclick="closeModal('studentModal')">✕</button>
    </div>
    <div class="modal-body" id="modalBody">
      <div class="modal-loading">Loading student data…</div>
    </div>
  </div>
</div>

<!-- ── Edit Student Modal ── -->
<div class="modal-bg" id="editModal" onclick="closeOnBg(event,'editModal')">
  <div class="edit-modal">
    <div class="modal-head">
      <h2>✏️ Edit Student</h2>
      <button class="modal-close" onclick="closeModal('editModal')">✕</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="edit_id">
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">First Name</label>
          <input type="text" class="form-input" id="edit_first_name" placeholder="First name">
        </div>
        <div class="form-group">
          <label class="form-label">Last Name</label>
          <input type="text" class="form-input" id="edit_last_name" placeholder="Last name">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Username</label>
        <input type="text" class="form-input" id="edit_username" placeholder="Username">
      </div>
      <div class="form-group">
        <label class="form-label">Email</label>
        <input type="email" class="form-input" id="edit_email" placeholder="Email address">
      </div>
      <div class="form-group">
        <label class="form-label">Course</label>
        <input type="text" class="form-input" id="edit_course" placeholder="Course / program">
      </div>
      <div class="modal-actions">
        <button class="btn-cancel" onclick="closeModal('editModal')">Cancel</button>
        <button class="btn-save" id="btn-save-edit" onclick="saveEdit()">💾 Save Changes</button>
      </div>
    </div>
  </div>
</div>

<!-- ── Confirm Delete Modal ── -->
<div class="modal-bg" id="deleteModal" onclick="closeOnBg(event,'deleteModal')">
  <div class="confirm-modal">
    <div class="confirm-body">
      <div class="confirm-icon">⚠️</div>
      <div class="confirm-title">Delete Student?</div>
      <div class="confirm-text">
        You are about to permanently delete<br>
        <span class="confirm-name" id="deleteName"></span><br><br>
        This will also remove all their health records, vaccinations, and appointments. This action <strong>cannot be undone</strong>.
      </div>
      <input type="hidden" id="delete_id">
      <div style="display:flex;gap:10px;justify-content:center;">
        <button class="btn-cancel" onclick="closeModal('deleteModal')">Cancel</button>
        <button class="btn-confirm-delete" id="btn-confirm-del" onclick="confirmDelete()">🗑️ Yes, Delete</button>
      </div>
    </div>
  </div>
</div>

<script>
/* ── Sidebar ── */
function toggleSidebar(){document.getElementById('sidebar').classList.toggle('open');}
document.addEventListener('click',function(e){
  var s=document.getElementById('sidebar'),h=document.getElementById('hamburger');
  if(window.innerWidth<=900&&!s.contains(e.target)&&!h.contains(e.target))s.classList.remove('open');
});

/* ── Search ── */
function filterStudents(){
  var v=document.getElementById('studentSearch').value.toLowerCase();
  document.querySelectorAll('#studentTable tbody tr').forEach(function(r){
    r.style.display=r.textContent.toLowerCase().includes(v)?'':'none';
  });
}

/* ── Toast ── */
var toastTimer=null;
function showToast(msg, type) {
  var t = document.getElementById('toast');
  t.textContent = (type === 'success' ? '✅ ' : '❌ ') + msg;
  t.className = 'toast toast-' + type + ' show';
  if(toastTimer) clearTimeout(toastTimer);
  toastTimer = setTimeout(function(){ t.classList.remove('show'); }, 3500);
}

/* ── Modal helpers ── */
function closeModal(id) {
  document.getElementById(id).classList.remove('show');
  document.body.style.overflow = '';
}
function openModalBg(id) {
  document.getElementById(id).classList.add('show');
  document.body.style.overflow = 'hidden';
}
function closeOnBg(e, id) {
  if (e.target === document.getElementById(id)) closeModal(id);
}
document.addEventListener('keydown', function(e){
  if (e.key === 'Escape') {
    ['studentModal','editModal','deleteModal'].forEach(function(id){ closeModal(id); });
  }
});

/* ── Get row data from data attributes (avoids escaping bugs) ── */
function getRowData(btn) {
  return btn.closest('tr');
}

/* ── VIEW Modal ── */
function openStudent(btn) {
  var row = getRowData(btn);
  var id   = row.dataset.id;
  var name = row.dataset.first + ' ' + row.dataset.last;
  document.getElementById('modalTitle').textContent = name;
  document.getElementById('modalBody').innerHTML = '<div class="modal-loading">⏳ Loading student data…</div>';
  openModalBg('studentModal');

  fetch('admin_dashboard.php?ajax_student=' + id)
    .then(function(r){ return r.json(); })
    .then(function(d){
      if (d.error) {
        document.getElementById('modalBody').innerHTML = '<div class="modal-error">⚠️ ' + esc(d.error) + '</div>';
        return;
      }
      renderModal(d);
    })
    .catch(function(){
      document.getElementById('modalBody').innerHTML = '<div class="modal-error">⚠️ Failed to load student data.</div>';
    });
}

/* ── Tab switching (works on dynamically created tabs) ── */
function switchTab(name) {
  document.querySelectorAll('#modalBody .tab-btn').forEach(function(b){
    b.classList.toggle('active', b.dataset.tab === name);
  });
  document.querySelectorAll('#modalBody .tab-pane').forEach(function(p){
    p.classList.toggle('active', p.id === 'tab-' + name);
  });
}

/* ── HTML escape helper ── */
function esc(v) {
  if (v === null || v === undefined || v === '') return '—';
  return String(v)
    .replace(/&/g,'&amp;')
    .replace(/</g,'&lt;')
    .replace(/>/g,'&gt;')
    .replace(/"/g,'&quot;')
    .replace(/'/g,'&#039;');
}

function statusPill(s) {
  if (!s) return '—';
  var cls = s.toLowerCase().replace(/\s+/g,'-');
  return '<span class="pill pill-'+cls+'">'+esc(s)+'</span>';
}

function renderModal(d) {
  var stu = d.student;
  var initials = ((stu.first_name||'')[0]||'').toUpperCase() + ((stu.last_name||'')[0]||'').toUpperCase();

  var profile = '<div class="stu-profile">'
    + '<div class="stu-avatar">' + esc(initials) + '</div>'
    + '<div class="stu-info">'
    + '<h3>' + esc((stu.first_name||'') + ' ' + (stu.last_name||'')) + '</h3>'
    + '<div style="font-size:.80rem;color:var(--muted);">' + esc(stu.email||'No email') + '</div>'
    + '<div class="stu-meta">'
    + (stu.course          ? '<span>📚 ' + esc(stu.course) + '</span>'          : '')
    + (stu.username        ? '<span>👤 ' + esc(stu.username) + '</span>'        : '')
    + (stu.gender          ? '<span>' + esc(stu.gender) + '</span>'              : '')
    + (stu.birthdate       ? '<span>🎂 ' + esc(stu.birthdate) + '</span>'       : '')
    + (stu.contact_number  ? '<span>📞 ' + esc(stu.contact_number) + '</span>'  : '')
    + (stu.address         ? '<span>📍 ' + esc(stu.address) + '</span>'         : '')
    + '</div></div></div>';

  // FIX: use correct JSON keys returned by PHP
  var healthRows = d.health        || [];
  var vaxRows    = d.vaccinations  || [];
  var aptRows    = d.appointments  || [];

  var tabs = '<div class="modal-tabs">'
    + '<button class="tab-btn active" data-tab="health"  onclick="switchTab(\'health\')">🩺 Health Records (' + healthRows.length + ')</button>'
    + '<button class="tab-btn"        data-tab="vax"     onclick="switchTab(\'vax\')">💉 Vaccinations (' + vaxRows.length + ')</button>'
    + '<button class="tab-btn"        data-tab="apts"    onclick="switchTab(\'apts\')">📅 Appointments (' + aptRows.length + ')</button>'
    + '</div>';

  // FIX: buildTable now takes explicit isFirst flag so only health tab starts active
  function buildTable(rows, tabId, isFirst) {
    var activeClass = isFirst ? ' active' : '';
    if (!rows || rows.length === 0) {
      return '<div id="tab-' + tabId + '" class="tab-pane' + activeClass + '">'
           + '<div class="no-data">No records on file.</div></div>';
    }
    var keys = Object.keys(rows[0]).filter(function(k){ return k !== 'id' && k !== 'user_id'; });
    var h = '<div id="tab-' + tabId + '" class="tab-pane' + activeClass + '">'
          + '<table class="mini-table"><thead><tr>';
    keys.forEach(function(k){
      h += '<th>' + esc(k.replace(/_/g,' ')) + '</th>';
    });
    h += '</tr></thead><tbody>';
    rows.forEach(function(r){
      h += '<tr>';
      keys.forEach(function(k){
        h += (k === 'status')
          ? '<td>' + statusPill(r[k]) + '</td>'
          : '<td>' + esc(r[k]) + '</td>';
      });
      h += '</tr>';
    });
    h += '</tbody></table></div>';
    return h;
  }

  document.getElementById('modalBody').innerHTML =
    profile + tabs
    + buildTable(healthRows, 'health', true)
    + buildTable(vaxRows,    'vax',    false)
    + buildTable(aptRows,    'apts',   false);
}

/* ── EDIT Modal ── */
function openEdit(btn) {
  var row = getRowData(btn);
  document.getElementById('edit_id').value         = row.dataset.id;
  document.getElementById('edit_first_name').value = row.dataset.first;
  document.getElementById('edit_last_name').value  = row.dataset.last;
  document.getElementById('edit_email').value      = row.dataset.email;
  document.getElementById('edit_course').value     = row.dataset.course;
  document.getElementById('edit_username').value   = row.dataset.username;
  openModalBg('editModal');
}

function saveEdit() {
  var saveBtn    = document.getElementById('btn-save-edit');
  var id         = document.getElementById('edit_id').value;
  var first_name = document.getElementById('edit_first_name').value.trim();
  var last_name  = document.getElementById('edit_last_name').value.trim();
  var email      = document.getElementById('edit_email').value.trim();
  var course     = document.getElementById('edit_course').value.trim();
  var username   = document.getElementById('edit_username').value.trim();

  if (!first_name || !last_name) {
    showToast('First and last name are required.', 'error');
    return;
  }

  saveBtn.disabled = true;
  saveBtn.textContent = '⏳ Saving…';

  var fd = new FormData();
  fd.append('action',     'edit_student');
  fd.append('id',         id);
  fd.append('first_name', first_name);
  fd.append('last_name',  last_name);
  fd.append('email',      email);
  fd.append('course',     course);
  fd.append('username',   username);

  fetch('admin_dashboard.php', { method: 'POST', body: fd })
    .then(function(r){ return r.json(); })
    .then(function(d){
      saveBtn.disabled = false;
      saveBtn.innerHTML = '💾 Save Changes';

      if (d.success) {
        closeModal('editModal');
        showToast(d.message, 'success');

        // FIX: update ALL visible cells AND data-attributes so future edits/views reflect new values
        var row = document.getElementById('row-' + id);
        if (row) {
          // Update displayed cells
          row.querySelector('.col-name').textContent     = first_name + ' ' + last_name;
          row.querySelector('.col-course').textContent   = course    || '—';
          row.querySelector('.col-username').textContent = username  || '—';
          row.querySelector('.col-email').textContent    = email     || '—';

          // Update data-attributes so next Edit/View reads fresh values
          row.dataset.first    = first_name;
          row.dataset.last     = last_name;
          row.dataset.email    = email;
          row.dataset.course   = course;
          row.dataset.username = username;
        }
      } else {
        showToast(d.message || 'Failed to update.', 'error');
      }
    })
    .catch(function(){
      saveBtn.disabled = false;
      saveBtn.innerHTML = '💾 Save Changes';
      showToast('Network error. Please try again.', 'error');
    });
}

/* ── DELETE Modal ── */
function openDelete(btn) {
  var row = getRowData(btn);
  document.getElementById('delete_id').value  = row.dataset.id;
  document.getElementById('deleteName').textContent = row.dataset.first + ' ' + row.dataset.last;
  openModalBg('deleteModal');
}

function confirmDelete() {
  var delBtn = document.getElementById('btn-confirm-del');
  var id     = document.getElementById('delete_id').value;

  delBtn.disabled = true;
  delBtn.textContent = '⏳ Deleting…';

  var fd = new FormData();
  fd.append('action', 'delete_student');
  fd.append('id',     id);

  fetch('admin_dashboard.php', { method: 'POST', body: fd })
    .then(function(r){ return r.json(); })
    .then(function(d){
      delBtn.disabled = false;
      delBtn.innerHTML = '🗑️ Yes, Delete';

      if (d.success) {
        closeModal('deleteModal');
        showToast(d.message, 'success');

        // Remove row from DOM
        var row = document.getElementById('row-' + id);
        if (row) row.remove();

        // FIX: count only real data rows (not the empty placeholder)
        var remaining = document.querySelectorAll('#studentTable tbody tr:not(.empty-row)').length;

        // Update counter label using the dedicated id
        var label = document.getElementById('student-count-label');
        if (label) label.textContent = '(' + remaining + ' registered)';

        // Update stat card
        var statEl = document.getElementById('stat-students');
        if (statEl) statEl.textContent = remaining;

        // Show empty state if no students left
        if (remaining === 0) {
          document.querySelector('#studentTable tbody').innerHTML =
            '<tr class="empty-row"><td colspan="8">No students registered yet.</td></tr>';
        }
      } else {
        showToast(d.message || 'Failed to delete.', 'error');
      }
    })
    .catch(function(){
      delBtn.disabled = false;
      delBtn.innerHTML = '🗑️ Yes, Delete';
      showToast('Network error. Please try again.', 'error');
    });
}

/* ── Canvas Animation ── */
(function(){
var c1=document.getElementById('c1'),x1=c1.getContext('2d');
var c2=document.getElementById('c2'),x2=c2.getContext('2d');
var c3=document.getElementById('c3'),x3=c3.getContext('2d');
var W,H,T=0,lastT=performance.now();
function resize(){W=c1.width=c2.width=c3.width=innerWidth;H=c1.height=c2.height=c3.height=innerHeight;buildNet();buildVessels();}
window.addEventListener('resize',resize);
var auroras=[{x:.15,y:.18,r:.48,ph:0.0,sp:.00016,col:'rgba(59,130,246,'},{x:.78,y:.12,r:.42,ph:1.5,sp:.00013,col:'rgba(99,102,241,'},{x:.55,y:.68,r:.55,ph:2.8,sp:.00019,col:'rgba(56,189,248,'},{x:.90,y:.80,r:.38,ph:4.0,sp:.00015,col:'rgba(34,211,238,'},{x:.08,y:.82,r:.32,ph:5.2,sp:.00011,col:'rgba(96,165,250,'},{x:.65,y:.32,r:.28,ph:1.1,sp:.00021,col:'rgba(129,140,248,'}];
function drawAurora(ts){x1.clearRect(0,0,W,H);x1.fillStyle='#020c1b';x1.fillRect(0,0,W,H);var cg=x1.createRadialGradient(W*.5,H*.42,0,W*.5,H*.42,W*.68);cg.addColorStop(0,'rgba(59,130,246,.07)');cg.addColorStop(.6,'rgba(99,102,241,.03)');cg.addColorStop(1,'transparent');x1.fillStyle=cg;x1.fillRect(0,0,W,H);auroras.forEach(function(a){var dx=Math.sin(ts*a.sp+a.ph)*.07,dy=Math.cos(ts*a.sp*.7+a.ph)*.055;var ox=(a.x+dx)*W,oy=(a.y+dy)*H;var pulse=1+.09*Math.sin(ts*a.sp*1.4+a.ph);var r=a.r*Math.min(W,H)*pulse;var g=x1.createRadialGradient(ox,oy,0,ox,oy,r);g.addColorStop(0,a.col+'.22)');g.addColorStop(.45,a.col+'.09)');g.addColorStop(1,'transparent');x1.fillStyle=g;x1.fillRect(0,0,W,H);});var horizon=H*.46,scroll=(T*.055)%(H/15);x1.save();for(var i=0;i<=22;i++){var bx=i/22*W;x1.beginPath();x1.moveTo(W*.5+(bx-W*.5)*.004,horizon);x1.lineTo(bx,H);x1.strokeStyle='rgba(56,189,248,'+(.018+.038*(i/22))+')';x1.lineWidth=.65;x1.stroke();}for(var j=0;j<=18;j++){var fr=j/18,py=horizon+(H-horizon)*Math.pow(fr,1.65)+scroll*Math.pow(fr,1.65);if(py>H)continue;var hw=W*.5+W*.5*fr;x1.beginPath();x1.moveTo(W*.5-hw,py);x1.lineTo(W*.5+hw,py);x1.strokeStyle='rgba(56,189,248,'+(fr*.13)+')';x1.lineWidth=.6;x1.stroke();}x1.restore();}
var net=[];
function buildNet(){net=[];var n=Math.min(85,Math.floor(W*H/15000));var cols=['#38bdf8','#3b82f6','#6366f1','#22d3ee','#818cf8','#60a5fa'];for(var i=0;i<n;i++){net.push({x:Math.random()*W,y:Math.random()*H,vx:(Math.random()-.5)*.32,vy:(Math.random()-.5)*.32,r:.7+Math.random()*2.0,col:cols[Math.floor(Math.random()*cols.length)],ph:Math.random()*Math.PI*2,sp:.5+Math.random()*.9});}}
function h2r(hex,a){var r=parseInt(hex.slice(1,3),16),g=parseInt(hex.slice(3,5),16),b=parseInt(hex.slice(5,7),16);return 'rgba('+r+','+g+','+b+','+a+')';}
function drawNet(dt){x2.save();net.forEach(function(p){p.x+=p.vx;p.y+=p.vy;if(p.x<0)p.x=W;if(p.x>W)p.x=0;if(p.y<0)p.y=H;if(p.y>H)p.y=0;p.ph+=dt*p.sp;});var maxD=168;for(var i=0;i<net.length;i++){for(var j=i+1;j<net.length;j++){var dx=net[i].x-net[j].x,dy=net[i].y-net[j].y,d=Math.sqrt(dx*dx+dy*dy);if(d<maxD){x2.beginPath();x2.moveTo(net[i].x,net[i].y);x2.lineTo(net[j].x,net[j].y);x2.strokeStyle=h2r(net[i].col,(1-d/maxD)*.22);x2.lineWidth=.55;x2.stroke();}}}net.forEach(function(p){var g=(Math.sin(p.ph)+1)*.5,a=.30+g*.58;x2.beginPath();x2.arc(p.x,p.y,p.r+g*1.4,0,Math.PI*2);x2.fillStyle=h2r(p.col,a);x2.shadowColor=p.col;x2.shadowBlur=9;x2.fill();x2.shadowBlur=0;});x2.restore();}
var vessels=[];
function buildVessels(){vessels=[];function branch(x,y,angle,len,depth){if(depth<0||len<8)return;var ex=x+Math.cos(angle)*len,ey=y+Math.sin(angle)*len,cp1x=x+Math.cos(angle-.25)*len*.5,cp1y=y+Math.sin(angle-.25)*len*.5;vessels.push({x1:x,y1:y,x2:ex,y2:ey,cp1x:cp1x,cp1y:cp1y,a:.10+depth*.09,w:.4+depth*.5,phase:Math.random()*Math.PI*2});branch(ex,ey,angle-.38,len*.68,depth-1);branch(ex,ey,angle+.35,len*.62,depth-1);if(depth>2)branch(ex,ey,angle+.08,len*.55,depth-2);}branch(W*.02,H*.3,-.18,H*.18,5);branch(W*.02,H*.6,.22,H*.16,4);branch(W*.02,H*.8,-.10,H*.12,4);}
function drawVessels(){x2.save();vessels.forEach(function(v){var pulse=.7+.3*Math.sin(T*1.8+v.phase);x2.beginPath();x2.moveTo(v.x1,v.y1);x2.quadraticCurveTo(v.cp1x,v.cp1y,v.x2,v.y2);x2.strokeStyle='rgba(56,189,248,'+(v.a*pulse)+')';x2.lineWidth=v.w;x2.stroke();var frac=((T*.3+v.phase)%1),tx=v.x1+(v.x2-v.x1)*frac,ty=v.y1+(v.y2-v.y1)*frac;x2.beginPath();x2.arc(tx,ty,2.2,0,Math.PI*2);x2.fillStyle='rgba(96,165,250,'+(v.a*2.2)+')';x2.fill();});x2.restore();}
function drawDNA(){var hx=W*.90,ht=H*.04,hl=H*.92,amp=28,steps=108,ph=T*.90;x2.save();var p1=null,p2=null;for(var i=0;i<=steps;i++){var fr=i/steps,y=ht+fr*hl,a1=fr*Math.PI*9+ph,a2=a1+Math.PI;var x1v=hx+Math.sin(a1)*amp,x2v=hx+Math.sin(a2)*amp;var d1=(Math.sin(a1)+1)*.5,d2=(Math.sin(a2)+1)*.5;if(p1){x2.beginPath();x2.moveTo(p1.x,p1.y);x2.lineTo(x1v,y);x2.strokeStyle='rgba(56,189,248,'+(.16+d1*.55)+')';x2.lineWidth=1.7;x2.stroke();}if(p2){x2.beginPath();x2.moveTo(p2.x,p2.y);x2.lineTo(x2v,y);x2.strokeStyle='rgba(99,102,241,'+(.16+d2*.55)+')';x2.lineWidth=1.7;x2.stroke();}if(i%10===0){x2.beginPath();x2.moveTo(x1v,y);x2.lineTo(x2v,y);x2.strokeStyle='rgba(34,211,238,'+(Math.min(d1,d2)*.55)+')';x2.lineWidth=.9;x2.stroke();x2.beginPath();x2.arc(x1v,y,2.3,0,Math.PI*2);x2.fillStyle='rgba(56,189,248,'+(d1*.8+.14)+')';x2.fill();x2.beginPath();x2.arc(x2v,y,2.3,0,Math.PI*2);x2.fillStyle='rgba(99,102,241,'+(d2*.8+.14)+')';x2.fill();}p1={x:x1v,y:y};p2={x:x2v,y:y};}x2.restore();}
function ecg(p){p=((p%1)+1)%1;if(p<.10)return 0;if(p<.17)return Math.sin((p-.10)/.07*Math.PI)*.14;if(p<.28)return 0;if(p<.305)return-.09;if(p<.340)return 1.0;if(p<.368)return-.43;if(p<.400)return 0;if(p<.510)return Math.sin((p-.400)/.11*Math.PI)*.25;return 0;}
var ecgR=[{yF:.18,amp:82,spd:.32,off:0.00,a:.72,w:2.1,col:'rgba(56,189,248,',core:'rgba(186,230,253,'},{yF:.50,amp:60,spd:.24,off:0.35,a:.48,w:1.6,col:'rgba(99,102,241,',core:'rgba(199,210,254,'},{yF:.78,amp:44,spd:.18,off:0.68,a:.30,w:1.2,col:'rgba(34,211,238,',core:'rgba(165,243,252,'}];
function drawECG(){var period=W*.50;x3.save();ecgR.forEach(function(ln){var bY=H*ln.yF;x3.beginPath();x3.lineJoin='round';x3.lineCap='round';x3.shadowColor=ln.col+'1)';x3.shadowBlur=11;x3.strokeStyle=ln.col+ln.a+')';x3.lineWidth=ln.w;for(var px=0;px<=W;px+=1.5){var py=bY-ecg(px/period-T*ln.spd*.10+ln.off)*ln.amp;if(px===0)x3.moveTo(px,py);else x3.lineTo(px,py);}x3.stroke();x3.shadowBlur=0;x3.beginPath();x3.strokeStyle=ln.core+(ln.a*.52)+')';x3.lineWidth=ln.w*.38;for(var px2=0;px2<=W;px2+=1.5){var py2=bY-ecg(px2/period-T*ln.spd*.10+ln.off)*ln.amp;if(px2===0)x3.moveTo(px2,py2);else x3.lineTo(px2,py2);}x3.stroke();});x3.restore();}
var mri=[{cx:.14,cy:.22,r:62,spd:.50,a:.38,col:'rgba(56,189,248,'},{cx:.86,cy:.78,r:50,spd:-.40,a:.30,col:'rgba(99,102,241,'},{cx:.92,cy:.35,r:40,spd:.65,a:.24,col:'rgba(34,211,238,'}];
function drawMRI(){x3.save();mri.forEach(function(m){var rx=m.cx*W,ry=m.cy*H,ang=T*m.spd;x3.beginPath();x3.arc(rx,ry,m.r,0,Math.PI*2);x3.strokeStyle=m.col+m.a+')';x3.lineWidth=.9;x3.setLineDash([5,8]);x3.stroke();x3.setLineDash([]);x3.beginPath();x3.arc(rx,ry,m.r*.55,0,Math.PI*2);x3.strokeStyle=m.col+(m.a*.5)+')';x3.lineWidth=.6;x3.setLineDash([3,7]);x3.stroke();x3.setLineDash([]);var bx=rx+Math.cos(ang)*m.r,by=ry+Math.sin(ang)*m.r;var g=x3.createLinearGradient(rx,ry,bx,by);g.addColorStop(0,m.col+'0)');g.addColorStop(1,m.col+(m.a*1.5)+')');x3.beginPath();x3.moveTo(rx,ry);x3.lineTo(bx,by);x3.strokeStyle=g;x3.lineWidth=1.8;x3.stroke();x3.beginPath();x3.arc(rx,ry,m.r,ang-.9,ang);x3.strokeStyle=m.col+(m.a*.38)+')';x3.lineWidth=m.r*.65;x3.stroke();x3.strokeStyle=m.col+(m.a*1.4)+')';x3.lineWidth=1.0;x3.beginPath();x3.moveTo(rx-10,ry);x3.lineTo(rx+10,ry);x3.moveTo(rx,ry-10);x3.lineTo(rx,ry+10);x3.stroke();x3.beginPath();x3.arc(bx,by,4,0,Math.PI*2);x3.fillStyle=m.col+(m.a*2.4)+')';x3.shadowColor=m.col+'1)';x3.shadowBlur=12;x3.fill();x3.shadowBlur=0;});x3.restore();}
var cells=[{cx:.28,cy:.76,r:52,pts:8,ph:0,sp:.28,col:'rgba(56,189,248,'},{cx:.70,cy:.22,r:40,pts:7,ph:1.8,sp:.36,col:'rgba(99,102,241,'},{cx:.48,cy:.55,r:32,pts:9,ph:3.2,sp:.42,col:'rgba(34,211,238,'},{cx:.82,cy:.52,r:26,pts:6,ph:.8,sp:.55,col:'rgba(96,165,250,'}];
function drawCells(){x3.save();cells.forEach(function(c){x3.beginPath();for(var k=0;k<=c.pts;k++){var ang=k/c.pts*Math.PI*2,w=1+.20*Math.sin(c.ph+T*c.sp+k*1.4);var rx=c.cx*W+Math.cos(ang)*c.r*w,ry=c.cy*H+Math.sin(ang)*c.r*w;if(k===0)x3.moveTo(rx,ry);else x3.lineTo(rx,ry);}x3.closePath();x3.strokeStyle=c.col+'.30)';x3.lineWidth=1.2;x3.stroke();x3.beginPath();x3.arc(c.cx*W,c.cy*H,4.5,0,Math.PI*2);x3.fillStyle=c.col+'.58)';x3.fill();x3.beginPath();x3.arc(c.cx*W,c.cy*H,c.r*.45,0,Math.PI*2);x3.strokeStyle=c.col+'.18)';x3.lineWidth=.7;x3.setLineDash([3,5]);x3.stroke();x3.setLineDash([]);});x3.restore();}
var rain=[];for(var ri=0;ri<22;ri++){rain.push({x:0,y:Math.random()*500,spd:.55+Math.random()*1.5,len:16+Math.random()*58,a:.06+Math.random()*.16});}
function initRain(){rain.forEach(function(r){r.x=W*.55+Math.random()*W*.46;});}
function drawRain(dt){x3.save();rain.forEach(function(r){r.y+=r.spd*dt*60;if(r.y-r.len>H){r.y=-r.len;r.x=W*.55+Math.random()*W*.46;}var g=x3.createLinearGradient(r.x,r.y-r.len,r.x,r.y);g.addColorStop(0,'rgba(56,189,248,0)');g.addColorStop(1,'rgba(56,189,248,'+r.a+')');x3.beginPath();x3.moveTo(r.x,r.y-r.len);x3.lineTo(r.x,r.y);x3.strokeStyle=g;x3.lineWidth=.9;x3.stroke();});x3.restore();}
function frame(now){var dt=Math.min((now-lastT)/1000,.05);lastT=now;T+=dt;drawAurora(now);x2.clearRect(0,0,W,H);drawNet(dt);drawVessels();drawDNA();x3.clearRect(0,0,W,H);drawECG();drawMRI();drawCells();drawRain(dt);requestAnimationFrame(frame);}
resize();initRain();requestAnimationFrame(frame);
})();
</script>
</body>
</html>