<?php
session_start();
require 'db.php';

// ── Admin-only gate ──
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
if (($_SESSION['role'] ?? 'student') !== 'admin') { header("Location: student_dashboard.php"); exit(); }

$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$admin    = $stmt->fetch();
$fullname = trim(($admin['first_name'] ?? '') . ' ' . ($admin['last_name'] ?? ''));
$initial  = strtoupper(substr($fullname ?: 'A', 0, 1));

// ══════════════════════════════════════════════════════════════════
//  AJAX HANDLER
// ══════════════════════════════════════════════════════════════════
$is_ajax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
            strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
           || isset($_POST['ajax']);

if ($is_ajax && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = trim($_POST['action'] ?? '');

    function fetchVaxRow($pdo, $vid) {
        $q = $pdo->prepare(
            "SELECT v.id AS vax_id, v.user_id, v.vaccine_name, v.date_given,
                    v.administered_by, v.status, v.notes,
                    u.first_name, u.last_name
             FROM vaccinations v
             JOIN users u ON u.id = v.user_id
             WHERE v.id = ?"
        );
        $q->execute([$vid]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $row['id'] = $row['vax_id'];
        }
        return $row;
    }

    // ── ADD ──
    if ($action === 'add') {
        $uid      = (int)($_POST['user_id'] ?? 0);
        $vaccine  = trim($_POST['vaccine_name'] ?? '');
        $date     = trim($_POST['date_given'] ?? '');
        $admin_by = trim($_POST['administered_by'] ?? '');
        $status   = trim($_POST['status'] ?? 'Done');
        $notes    = trim($_POST['notes'] ?? '');

        if (!$uid || $vaccine === '') {
            echo json_encode(['ok' => false, 'msg' => 'Student and vaccine name are required.']);
            exit();
        }

        try {
            $pdo->prepare(
                "INSERT INTO vaccinations (user_id, vaccine_name, date_given, administered_by, status, notes)
                 VALUES (?, ?, ?, ?, ?, ?)"
            )->execute([
                $uid,
                $vaccine,
                $date     !== '' ? $date     : null,
                $admin_by !== '' ? $admin_by : null,
                $status,
                $notes    !== '' ? $notes    : null,
            ]);
            $new_id = $pdo->lastInsertId();
            $row    = fetchVaxRow($pdo, $new_id);
            echo json_encode(['ok' => true, 'msg' => 'Vaccination record added successfully!', 'row' => $row]);
        } catch (PDOException $e) {
            echo json_encode(['ok' => false, 'msg' => 'Database error: ' . $e->getMessage()]);
        }
        exit();
    }

    // ── EDIT ──
    if ($action === 'edit') {
        $vid      = (int)($_POST['vax_id'] ?? 0);
        $vaccine  = trim($_POST['vaccine_name'] ?? '');
        $date     = trim($_POST['date_given'] ?? '');
        $admin_by = trim($_POST['administered_by'] ?? '');
        $status   = trim($_POST['status'] ?? 'Done');
        $notes    = trim($_POST['notes'] ?? '');

        if (!$vid || $vaccine === '') {
            echo json_encode(['ok' => false, 'msg' => 'Vaccine name is required.']);
            exit();
        }

        try {
            $pdo->prepare(
                "UPDATE vaccinations
                 SET vaccine_name=?, date_given=?, administered_by=?, status=?, notes=?
                 WHERE id=?"
            )->execute([
                $vaccine,
                $date     !== '' ? $date     : null,
                $admin_by !== '' ? $admin_by : null,
                $status,
                $notes    !== '' ? $notes    : null,
                $vid,
            ]);
            $row = fetchVaxRow($pdo, $vid);
            echo json_encode(['ok' => true, 'msg' => 'Vaccination record updated successfully!', 'row' => $row]);
        } catch (PDOException $e) {
            echo json_encode(['ok' => false, 'msg' => 'Database error: ' . $e->getMessage()]);
        }
        exit();
    }

    // ── DELETE ──
    if ($action === 'delete') {
        $vid = (int)($_POST['vax_id'] ?? 0);
        if (!$vid) {
            echo json_encode(['ok' => false, 'msg' => 'Invalid ID.']);
            exit();
        }
        try {
            $pdo->prepare("DELETE FROM vaccinations WHERE id = ?")->execute([$vid]);
            echo json_encode(['ok' => true, 'msg' => 'Vaccination record deleted.', 'vax_id' => $vid]);
        } catch (PDOException $e) {
            echo json_encode(['ok' => false, 'msg' => 'Database error: ' . $e->getMessage()]);
        }
        exit();
    }

    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
    exit();
}

// ── Fetch students for dropdown ──
$students = $pdo->query(
    "SELECT id, first_name, last_name FROM users WHERE role='student' ORDER BY last_name ASC, first_name ASC"
)->fetchAll(PDO::FETCH_ASSOC);

// ── Fetch ALL vaccinations ──
$filter_student = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$today_php = date('Y-m-d');

try {
    if ($filter_student) {
        $vax_stmt = $pdo->prepare(
            "SELECT v.id AS vax_id, v.user_id, v.vaccine_name, v.date_given,
                    v.administered_by, v.status, v.notes,
                    u.first_name, u.last_name
             FROM vaccinations v
             JOIN users u ON u.id = v.user_id
             WHERE v.user_id = :uid
             ORDER BY v.date_given DESC"
        );
        $vax_stmt->execute([':uid' => $filter_student]);
    } else {
        $vax_stmt = $pdo->prepare(
            "SELECT v.id AS vax_id, v.user_id, v.vaccine_name, v.date_given,
                    v.administered_by, v.status, v.notes,
                    u.first_name, u.last_name
             FROM vaccinations v
             JOIN users u ON u.id = v.user_id
             ORDER BY v.date_given DESC"
        );
        $vax_stmt->execute();
    }
    $all_rows = $vax_stmt->fetchAll(PDO::FETCH_ASSOC);

    // ── Split into ACTIVE (current/future/null date) vs PAST ──
    $active_rows = [];
    $past_rows   = [];

    foreach ($all_rows as $row) {
        $date   = $row['date_given'] ?? null;
        $status = $row['status'];

        // PAST: has a date that is strictly before today
        if (!empty($date) && $date < $today_php) {
            $past_rows[] = $row;
        } else {
            // ACTIVE: no date, or date is today/future
            $active_rows[] = $row;
        }
    }

} catch (PDOException $e) {
    $active_rows = [];
    $past_rows   = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Vaccinations – Admin | HealthTrack</title>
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

/* ── Sidebar ── */
.sidebar{width:240px;min-height:100vh;background:rgba(4,15,44,0.72);border-right:1px solid rgba(56,189,248,.18);backdrop-filter:blur(22px);-webkit-backdrop-filter:blur(22px);display:flex;flex-direction:column;padding:28px 0;position:fixed;top:0;left:0;bottom:0;z-index:200;}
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

/* ── Main ── */
.main{margin-left:240px;flex:1;padding:36px 32px;min-height:100vh;position:relative;z-index:10;}
.topbar{display:flex;align-items:center;justify-content:space-between;margin-bottom:32px;animation:fadeUp .7s cubic-bezier(.22,.68,0,1.2) both;}
.topbar h1{font-family:'Playfair Display',serif;font-size:1.6rem;color:#fff;}
.admin-tag{background:rgba(99,102,241,.2);border:1px solid rgba(99,102,241,.4);color:#a5b4fc;border-radius:20px;padding:4px 14px;font-size:.75rem;font-weight:600;letter-spacing:.08em;}
@keyframes fadeUp{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:translateY(0)}}

/* ── Section ── */
.section{background:rgba(4,18,46,0.65);border:1px solid rgba(56,189,248,.18);border-radius:14px;padding:24px;margin-bottom:24px;backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px);position:relative;overflow:hidden;isolation:isolate;box-shadow:0 4px 30px rgba(0,0,0,.35),inset 0 1px 0 rgba(56,189,248,.08);animation:fadeUp .7s cubic-bezier(.22,.68,0,1.2) both;animation-delay:.15s;transition:border-color .2s;}
.section:hover{border-color:rgba(56,189,248,.30);}
.section::before{content:'';position:absolute;top:0;left:0;right:0;height:1px;background:linear-gradient(90deg,transparent,rgba(99,102,241,.6),rgba(56,189,248,.4),transparent);pointer-events:none;z-index:0;}

/* Past section gets an amber/muted accent */
.section-past{border-color:rgba(245,158,11,.18);}
.section-past::before{background:linear-gradient(90deg,transparent,rgba(245,158,11,.50),rgba(234,179,8,.35),transparent);}
.section-past:hover{border-color:rgba(245,158,11,.32);}

.section-title{font-family:'Playfair Display',serif;font-size:1.05rem;color:#fff;margin-bottom:18px;display:flex;align-items:center;gap:8px;position:relative;z-index:1;}
.section-title::after{content:'';flex:1;height:1px;background:linear-gradient(90deg,rgba(99,102,241,.3),transparent);}
.section-past .section-title::after{background:linear-gradient(90deg,rgba(245,158,11,.3),transparent);}

/* Past section read-only notice */
.readonly-notice{display:inline-flex;align-items:center;gap:6px;background:rgba(245,158,11,.12);border:1px solid rgba(245,158,11,.25);color:#fcd34d;border-radius:7px;padding:5px 12px;font-size:.74rem;font-weight:600;margin-bottom:16px;position:relative;z-index:1;}

/* ── Form ── */
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;position:relative;z-index:1;}
.form-group{display:flex;flex-direction:column;gap:6px;}
.form-group.full{grid-column:1/-1;}
label{font-size:.75rem;letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.50);}
input,select,textarea{width:100%;padding:10px 14px;background:rgba(255,255,255,.07);border:1px solid rgba(56,189,248,.20);border-radius:9px;color:#fff;font-size:.90rem;outline:none;transition:border .2s,background .2s;font-family:'DM Sans',sans-serif;}
input:focus,select:focus,textarea:focus{border-color:#6366f1;background:rgba(99,102,241,.06);}
select option{background:#020c1b;}
textarea{resize:vertical;min-height:70px;}
.btn{padding:11px 24px;background:linear-gradient(135deg,#4f46e5,#6366f1);border:none;border-radius:9px;color:#fff;font-size:.90rem;font-weight:600;cursor:pointer;transition:opacity .2s,transform .15s;box-shadow:0 4px 20px rgba(99,102,241,.25);position:relative;z-index:1;}
.btn:hover{opacity:.88;transform:translateY(-1px);}
.btn:disabled{opacity:.5;cursor:not-allowed;transform:none;}

/* ── Toast ── */
#toast-container{position:fixed;top:22px;right:24px;z-index:9999;display:flex;flex-direction:column;gap:10px;pointer-events:none;}
.toast{padding:13px 20px;border-radius:10px;font-size:.87rem;font-weight:500;max-width:360px;display:flex;align-items:center;gap:10px;pointer-events:auto;animation:toastIn .35s cubic-bezier(.22,.68,0,1.2) both;box-shadow:0 8px 30px rgba(0,0,0,.4);}
.toast.success{background:rgba(4,30,50,.95);border:1px solid rgba(34,197,94,.45);color:#86efac;}
.toast.error{background:rgba(40,5,5,.95);border:1px solid rgba(255,100,100,.40);color:#fca5a5;}
.toast-icon{font-size:1rem;flex-shrink:0;}
.toast.hide{animation:toastOut .3s ease forwards;}
@keyframes toastIn{from{opacity:0;transform:translateX(40px)}to{opacity:1;transform:translateX(0)}}
@keyframes toastOut{to{opacity:0;transform:translateX(50px)}}

/* ── Filter bar ── */
.filter-bar{display:flex;gap:12px;margin-bottom:18px;align-items:center;position:relative;z-index:1;flex-wrap:wrap;}
.filter-bar select{width:auto;min-width:220px;}
.btn-sm{padding:8px 16px;border:none;border-radius:8px;font-size:.82rem;font-weight:600;cursor:pointer;transition:all .18s;}
.btn-filter{background:rgba(99,102,241,.25);color:#a5b4fc;border:1px solid rgba(99,102,241,.35);}
.btn-filter:hover{background:rgba(99,102,241,.45);color:#fff;}
.btn-clear{background:rgba(255,255,255,.08);color:rgba(255,255,255,.6);border:1px solid rgba(255,255,255,.12);text-decoration:none;display:inline-flex;align-items:center;}
.btn-clear:hover{background:rgba(255,255,255,.14);color:#fff;}

/* ── Table ── */
.table-wrap{overflow-x:auto;}
table{width:100%;border-collapse:collapse;position:relative;z-index:1;min-width:680px;}
thead th{font-size:.72rem;letter-spacing:.10em;text-transform:uppercase;color:rgba(255,255,255,.45);padding:10px 14px;border-bottom:1px solid rgba(56,189,248,.15);text-align:left;white-space:nowrap;}
.section-past thead th{border-bottom-color:rgba(245,158,11,.15);}
tbody tr{transition:background .15s;}
tbody tr:hover{background:rgba(99,102,241,.10);}
.section-past tbody tr:hover{background:rgba(245,158,11,.06);}
tbody td{padding:12px 14px;font-size:.88rem;color:rgba(255,255,255,.80);border-bottom:1px solid rgba(255,255,255,.05);vertical-align:middle;}

/* Past rows get slightly muted text */
.past-row td{color:rgba(255,255,255,.60);}

.empty-row td{text-align:center;color:rgba(255,255,255,.30);font-style:italic;padding:28px;}

/* ── Badges ── */
.badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:.72rem;font-weight:600;}
.badge-green{background:rgba(34,197,94,.2);color:#86efac;border:1px solid rgba(34,197,94,.25);}
.badge-yellow{background:rgba(234,179,8,.2);color:#fde047;border:1px solid rgba(234,179,8,.25);}
.badge-blue{background:rgba(59,130,246,.2);color:#93c5fd;border:1px solid rgba(59,130,246,.25);}
.badge-purple{background:rgba(99,102,241,.2);color:#a5b4fc;border:1px solid rgba(99,102,241,.25);}
.badge-gray{background:rgba(100,116,139,.2);color:#94a3b8;border:1px solid rgba(100,116,139,.25);}
.badge-amber{background:rgba(245,158,11,.15);color:#fcd34d;border:1px solid rgba(245,158,11,.25);}

/* ── Action buttons ── */
.action-btns{display:flex;gap:6px;align-items:center;flex-wrap:nowrap;}
.btn-edit{padding:5px 12px;background:rgba(56,189,248,.15);border:1px solid rgba(56,189,248,.30);color:#7dd3fc;border-radius:7px;font-size:.75rem;font-weight:600;cursor:pointer;transition:all .18s;white-space:nowrap;}
.btn-edit:hover{background:rgba(56,189,248,.30);color:#fff;}
.btn-delete{padding:5px 12px;background:rgba(220,50,50,.15);border:1px solid rgba(255,100,100,.25);color:#fca5a5;border-radius:7px;font-size:.75rem;font-weight:600;cursor:pointer;transition:all .18s;white-space:nowrap;}
.btn-delete:hover{background:rgba(220,50,50,.35);color:#fff;}

/* ── Read-only tag for past table ── */
.readonly-tag{display:inline-block;padding:4px 10px;background:rgba(100,116,139,.15);border:1px solid rgba(100,116,139,.25);color:#64748b;border-radius:6px;font-size:.70rem;font-weight:600;letter-spacing:.06em;white-space:nowrap;}

/* ── Collapse toggle ── */
.collapse-toggle{background:none;border:none;color:rgba(255,255,255,.45);font-size:.80rem;cursor:pointer;display:flex;align-items:center;gap:5px;padding:0;transition:color .18s;margin-left:auto;}
.collapse-toggle:hover{color:#fff;}
.collapse-toggle .arrow{transition:transform .25s;}
.collapse-toggle.collapsed .arrow{transform:rotate(-90deg);}
.collapsible-body{overflow:hidden;transition:max-height .35s cubic-bezier(.4,0,.2,1), opacity .3s;}
.collapsible-body.hidden{max-height:0!important;opacity:0;pointer-events:none;}

/* ── Row animations ── */
@keyframes rowIn{from{opacity:0;transform:translateX(-10px)}to{opacity:1;transform:translateX(0)}}
.row-new{animation:rowIn .4s ease both;}
@keyframes rowFlash{0%{background:rgba(99,102,241,.30)}100%{background:transparent}}
.row-flash{animation:rowFlash .7s ease;}

/* ── Loading spinner ── */
.btn-loading::after{content:'';display:inline-block;width:12px;height:12px;border:2px solid rgba(255,255,255,.4);border-top-color:#fff;border-radius:50%;animation:spin .7s linear infinite;margin-left:8px;vertical-align:middle;}
@keyframes spin{to{transform:rotate(360deg)}}

/* ── Modal overlay ── */
.modal-overlay{position:fixed;inset:0;background:rgba(2,8,22,.82);backdrop-filter:blur(6px);z-index:1000;display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .25s;}
.modal-overlay.open{opacity:1;pointer-events:all;}
.modal{background:rgba(4,18,46,0.97);border:1px solid rgba(56,189,248,.28);border-radius:16px;padding:28px 28px 24px;width:min(580px,95vw);position:relative;box-shadow:0 12px 60px rgba(0,0,0,.6),inset 0 1px 0 rgba(56,189,248,.10);transform:translateY(18px) scale(.97);transition:transform .28s cubic-bezier(.22,.68,0,1.2);}
.modal-overlay.open .modal{transform:translateY(0) scale(1);}
.modal::before{content:'';position:absolute;top:0;left:0;right:0;height:1px;background:linear-gradient(90deg,transparent,rgba(99,102,241,.7),rgba(56,189,248,.5),transparent);border-radius:16px 16px 0 0;}
.modal-title{font-family:'Playfair Display',serif;font-size:1.1rem;color:#fff;margin-bottom:20px;display:flex;align-items:center;gap:8px;}
.modal-close{position:absolute;top:16px;right:18px;background:rgba(255,255,255,.08);border:none;color:rgba(255,255,255,.55);border-radius:7px;width:30px;height:30px;font-size:1rem;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .18s;}
.modal-close:hover{background:rgba(255,100,100,.2);color:#fca5a5;}
.modal-actions{display:flex;gap:10px;margin-top:20px;justify-content:flex-end;}
.btn-cancel{padding:10px 20px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);color:rgba(255,255,255,.65);border-radius:9px;font-size:.88rem;cursor:pointer;transition:all .18s;font-family:'DM Sans',sans-serif;}
.btn-cancel:hover{background:rgba(255,255,255,.14);color:#fff;}

@media(max-width:900px){.main{margin-left:0;padding:20px 14px;}.sidebar{display:none;}.form-grid{grid-template-columns:1fr;}}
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

<div id="toast-container"></div>

<!-- ── SIDEBAR ── -->
<aside class="sidebar">
  <div class="sidebar-logo"><h2>HealthTrack</h2><p>ICAS Admin Panel</p></div>
  <div class="avatar"><?= htmlspecialchars($initial) ?></div>
  <div class="sidebar-name"><?= htmlspecialchars($fullname) ?></div>
  <div class="sidebar-role">Administrator</div>
  <nav>
    <a href="admin_dashboard.php">🏠 Dashboard</a>
    <a href="admin_health.php">🩺 Health Records</a>
    <a href="admin_vaccinations.php" class="active">💉 Vaccinations</a>
    <a href="admin_appointments.php">📅 Appointments</a>
    <a href="admin_announcements.php">📢 Announcements</a>
  </nav>
  <div class="sidebar-footer"><a href="logout.php" class="logout-btn">🚪 Logout</a></div>
</aside>

<!-- ── MAIN ── -->
<main class="main">
  <div class="topbar">
    <h1>💉 Vaccinations</h1>
    <span class="admin-tag">ADMINISTRATOR</span>
  </div>

  <!-- ADD FORM -->
  <div class="section">
    <div class="section-title">➕ Add Vaccination Record</div>
    <div class="form-grid">
      <div class="form-group">
        <label>Student *</label>
        <select id="add-user_id">
          <option value="">— Select a student —</option>
          <?php foreach ($students as $s): ?>
            <option value="<?= (int)$s['id'] ?>"><?= htmlspecialchars($s['last_name'] . ', ' . $s['first_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label>Vaccine Name *</label>
        <input type="text" id="add-vaccine_name" placeholder="e.g. COVID-19, Hepatitis B">
      </div>
      <div class="form-group">
        <label>Date Given</label>
        <input type="date" id="add-date_given">
      </div>
      <div class="form-group">
        <label>Administered By</label>
        <input type="text" id="add-administered_by" placeholder="Doctor / Clinic name">
      </div>
      <div class="form-group">
        <label>Status</label>
        <select id="add-status">
          <option value="Done">Done</option>
          <option value="Scheduled">Scheduled</option>
          <option value="Pending">Pending</option>
        </select>
      </div>
      <div class="form-group full">
        <label>Notes</label>
        <textarea id="add-notes" placeholder="Any additional notes..."></textarea>
      </div>
    </div>
    <br>
    <button class="btn" id="btn-add-submit" onclick="submitAdd()">➕ Add Vaccination</button>
  </div>

  <!-- ══════════════════════════════════════════
       TABLE 1: ACTIVE RECORDS (editable)
  ══════════════════════════════════════════ -->
  <div class="section" style="animation-delay:.22s">
    <div class="section-title">
      📋 Active Vaccination Records
      <span style="font-size:.78rem;font-weight:400;color:rgba(255,255,255,.40);font-family:'DM Sans',sans-serif;" id="active-count-label">
        (<?= count($active_rows) ?> record<?= count($active_rows) !== 1 ? 's' : '' ?>)
      </span>
      <button class="collapse-toggle" id="active-toggle" onclick="toggleSection('active')">
        <span class="arrow">▾</span> <span class="toggle-label">Collapse</span>
      </button>
    </div>

    <div id="active-body" class="collapsible-body" style="max-height:9999px;opacity:1;">
      <!-- Filter -->
      <form method="GET" class="filter-bar">
        <select name="student_id">
          <option value="">All Students</option>
          <?php foreach ($students as $s): ?>
            <option value="<?= (int)$s['id'] ?>" <?= $filter_student === (int)$s['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($s['last_name'] . ', ' . $s['first_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-sm btn-filter">🔍 Filter</button>
        <?php if ($filter_student): ?>
          <a href="admin_vaccinations.php" class="btn-sm btn-clear">✕ Clear</a>
        <?php endif; ?>
      </form>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Student</th>
              <th>Vaccine</th>
              <th>Date Given</th>
              <th>Administered By</th>
              <th>Status</th>
              <th>Notes</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody id="active-tbody">
            <?php if (empty($active_rows)): ?>
              <tr class="empty-row" id="active-empty-row"><td colspan="7">No active vaccination records found.</td></tr>
            <?php else: ?>
              <?php foreach ($active_rows as $vax): ?>
                <?php
                  $vid = (int)$vax['vax_id'];
                  $statusCls = ($vax['status'] === 'Done') ? 'badge-green'
                             : (($vax['status'] === 'Scheduled') ? 'badge-blue' : 'badge-yellow');
                ?>
                <tr id="row-<?= $vid ?>" data-status="<?= htmlspecialchars($vax['status']) ?>">
                  <td><span class="badge badge-purple"><?= htmlspecialchars($vax['last_name'] . ', ' . $vax['first_name']) ?></span></td>
                  <td class="cell-vaccine"><?= htmlspecialchars($vax['vaccine_name']) ?></td>
                  <td class="cell-date"><?= htmlspecialchars($vax['date_given'] ?? '—') ?></td>
                  <td class="cell-adminby"><?= htmlspecialchars($vax['administered_by'] ?? '—') ?></td>
                  <td class="cell-status"><span class="badge <?= $statusCls ?>"><?= htmlspecialchars($vax['status']) ?></span></td>
                  <td class="cell-notes"><?= htmlspecialchars($vax['notes'] ?? '—') ?></td>
                  <td>
                    <div class="action-btns">
                      <button class="btn-edit"   onclick="openEdit(<?= $vid ?>)">✏️ Edit</button>
                      <button class="btn-delete" onclick="confirmDelete(<?= $vid ?>)">🗑 Delete</button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div><!-- /active-body -->
  </div>

  <!-- ══════════════════════════════════════════
       TABLE 2: PAST RECORDS (read-only)
  ══════════════════════════════════════════ -->
  <div class="section section-past" style="animation-delay:.36s">
    <div class="section-title">
      🗂 Past Vaccination Records
      <span style="font-size:.78rem;font-weight:400;color:rgba(255,255,255,.35);font-family:'DM Sans',sans-serif;">
        (<?= count($past_rows) ?> record<?= count($past_rows) !== 1 ? 's' : '' ?>)
      </span>
      <button class="collapse-toggle" id="past-toggle" onclick="toggleSection('past')">
        <span class="arrow">▾</span> <span class="toggle-label">Collapse</span>
      </button>
    </div>

    <div id="past-body" class="collapsible-body" style="max-height:9999px;opacity:1;">
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Student</th>
              <th>Vaccine</th>
              <th>Date Given</th>
              <th>Administered By</th>
              <th>Status</th>
              <th>Notes</th>
              <th>Access</th>
            </tr>
          </thead>
          <tbody id="past-tbody">
            <?php if (empty($past_rows)): ?>
              <tr class="empty-row"><td colspan="7">No past vaccination records found.</td></tr>
            <?php else: ?>
              <?php foreach ($past_rows as $vax): ?>
                <?php
                  $vid = (int)$vax['vax_id'];
                  $statusCls = ($vax['status'] === 'Done') ? 'badge-green'
                             : (($vax['status'] === 'Scheduled') ? 'badge-gray' : 'badge-amber');
                ?>
                <tr class="past-row" id="past-row-<?= $vid ?>">
                  <td><span class="badge badge-gray"><?= htmlspecialchars($vax['last_name'] . ', ' . $vax['first_name']) ?></span></td>
                  <td><?= htmlspecialchars($vax['vaccine_name']) ?></td>
                  <td><?= htmlspecialchars($vax['date_given'] ?? '—') ?></td>
                  <td><?= htmlspecialchars($vax['administered_by'] ?? '—') ?></td>
                  <td><span class="badge <?= $statusCls ?>"><?= htmlspecialchars($vax['status']) ?></span></td>
                  <td><?= htmlspecialchars($vax['notes'] ?? '—') ?></td>
                  <td><span class="badge badge-green">Done</span></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div><!-- /past-body -->
  </div>

</main>

<!-- ── EDIT MODAL ── -->
<div class="modal-overlay" id="edit-modal">
  <div class="modal">
    <button class="modal-close" onclick="closeEdit()">✕</button>
    <div class="modal-title">✏️ Edit Vaccination Record</div>
    <div id="edit-modal-body">
      <input type="hidden" id="edit-vax_id">
      <div class="form-grid">
        <div class="form-group">
          <label>Vaccine Name *</label>
          <input type="text" id="edit-vaccine_name" placeholder="e.g. COVID-19, Hepatitis B">
        </div>
        <div class="form-group">
          <label>Date Given</label>
          <input type="date" id="edit-date_given">
        </div>
        <div class="form-group">
          <label>Administered By</label>
          <input type="text" id="edit-administered_by" placeholder="Doctor / Clinic name">
        </div>
        <div class="form-group">
          <label>Status</label>
          <select id="edit-status">
            <option value="Done">Done</option>
            <option value="Scheduled">Scheduled</option>
            <option value="Pending">Pending</option>
          </select>
        </div>
        <div class="form-group full">
          <label>Notes</label>
          <textarea id="edit-notes" placeholder="Any additional notes..."></textarea>
        </div>
      </div>
      <div class="modal-actions">
        <button class="btn-cancel" onclick="closeEdit()">Cancel</button>
        <button class="btn" id="btn-edit-submit" onclick="submitEdit()">💾 Save Changes</button>
      </div>
    </div>
  </div>
</div>

<script>
// ── Today's date string YYYY-MM-DD ──
var TODAY = (function(){
  var n=new Date(), y=n.getFullYear(),
      m=String(n.getMonth()+1).padStart(2,'0'),
      d=String(n.getDate()).padStart(2,'0');
  return y+'-'+m+'-'+d;
})();

// ══════════════════════════════════════════════
//  TOAST
// ══════════════════════════════════════════════
function showToast(msg, type) {
  var tc = document.getElementById('toast-container');
  var t  = document.createElement('div');
  t.className = 'toast ' + (type || 'success');
  t.innerHTML = '<span class="toast-icon">' + (type === 'error' ? '❌' : '✅') + '</span>' + escH(msg);
  tc.appendChild(t);
  setTimeout(function() {
    t.classList.add('hide');
    setTimeout(function() { if (tc.contains(t)) tc.removeChild(t); }, 320);
  }, 3800);
}

function escH(s) {
  if (s == null) return '';
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// ══════════════════════════════════════════════
//  AJAX helper
// ══════════════════════════════════════════════
async function doAjax(data) {
  var fd = new FormData();
  fd.append('ajax', '1');
  for (var k in data) { fd.append(k, data[k] != null ? data[k] : ''); }
  var resp = await fetch(window.location.pathname, {
    method: 'POST',
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
    body: fd
  });
  if (!resp.ok) throw new Error('HTTP ' + resp.status);
  var text = await resp.text();
  try { return JSON.parse(text); }
  catch(e) { console.error('Non-JSON:', text); throw new Error('Server returned non-JSON'); }
}

// ══════════════════════════════════════════════
//  Determine if a record belongs to PAST table
//  (has a date strictly before today)
// ══════════════════════════════════════════════
function isPast(r) {
  return r.date_given && r.date_given !== '' && r.date_given < TODAY;
}

// ══════════════════════════════════════════════
//  Status badge HTML
// ══════════════════════════════════════════════
function statusBadge(s, past) {
  var cls;
  if (past) {
    cls = s === 'Done' ? 'badge-green' : (s === 'Scheduled' ? 'badge-gray' : 'badge-amber');
  } else {
    cls = s === 'Done' ? 'badge-green' : (s === 'Scheduled' ? 'badge-blue' : 'badge-yellow');
  }
  return '<span class="badge ' + cls + '">' + escH(s) + '</span>';
}

// ══════════════════════════════════════════════
//  Build ACTIVE table row
// ══════════════════════════════════════════════
function buildActiveRow(r) {
  var vid   = r.id || r.vax_id;
  var date  = r.date_given      || '—';
  var by    = r.administered_by || '—';
  var notes = r.notes           || '—';
  return '<tr id="row-' + vid + '" class="row-new" data-status="' + escH(r.status) + '">'
    + '<td><span class="badge badge-purple">' + escH(r.last_name + ', ' + r.first_name) + '</span></td>'
    + '<td class="cell-vaccine">'  + escH(r.vaccine_name) + '</td>'
    + '<td class="cell-date">'     + escH(date)           + '</td>'
    + '<td class="cell-adminby">'  + escH(by)             + '</td>'
    + '<td class="cell-status">'   + statusBadge(r.status, false) + '</td>'
    + '<td class="cell-notes">'    + escH(notes)          + '</td>'
    + '<td><div class="action-btns">'
    +   '<button class="btn-edit"   onclick="openEdit('   + vid + ')">✏️ Edit</button>'
    +   '<button class="btn-delete" onclick="confirmDelete(' + vid + ')">🗑 Delete</button>'
    + '</div></td>'
    + '</tr>';
}

// ══════════════════════════════════════════════
//  Build PAST table row (read-only)
// ══════════════════════════════════════════════
function buildPastRow(r) {
  var vid   = r.id || r.vax_id;
  var date  = r.date_given      || '—';
  var by    = r.administered_by || '—';
  var notes = r.notes           || '—';
  return '<tr class="past-row row-new" id="past-row-' + vid + '">'
    + '<td><span class="badge badge-gray">' + escH(r.last_name + ', ' + r.first_name) + '</span></td>'
    + '<td>' + escH(r.vaccine_name) + '</td>'
    + '<td>' + escH(date)           + '</td>'
    + '<td>' + escH(by)             + '</td>'
    + '<td>' + statusBadge(r.status, true) + '</td>'
    + '<td>' + escH(notes)          + '</td>'
    + '<td><span class="badge badge-green">Done</span></td>'
    + '</tr>';
}

// ══════════════════════════════════════════════
//  Update count label
// ══════════════════════════════════════════════
function updateActiveCount() {
  var n = document.querySelectorAll('#active-tbody tr:not(.empty-row)').length;
  var lbl = document.getElementById('active-count-label');
  if (lbl) lbl.textContent = '(' + n + ' record' + (n !== 1 ? 's' : '') + ')';
}

// ══════════════════════════════════════════════
//  Collapse / Expand sections
// ══════════════════════════════════════════════
function toggleSection(which) {
  var body   = document.getElementById(which + '-body');
  var toggle = document.getElementById(which + '-toggle');
  var label  = toggle.querySelector('.toggle-label');
  var isHidden = body.classList.contains('hidden');

  if (isHidden) {
    // Expand
    body.style.maxHeight = body.scrollHeight + 'px';
    body.classList.remove('hidden');
    toggle.classList.remove('collapsed');
    label.textContent = 'Collapse';
    // After transition, allow natural height
    setTimeout(function() { body.style.maxHeight = '9999px'; }, 360);
  } else {
    // Collapse — set explicit px first so transition works
    body.style.maxHeight = body.scrollHeight + 'px';
    requestAnimationFrame(function() {
      body.classList.add('hidden');
      body.style.maxHeight = '0';
      toggle.classList.add('collapsed');
      label.textContent = 'Expand';
    });
  }
}

// ══════════════════════════════════════════════
//  ADD VACCINATION
// ══════════════════════════════════════════════
async function submitAdd() {
  var btn = document.getElementById('btn-add-submit');
  var uid  = document.getElementById('add-user_id').value;
  var name = document.getElementById('add-vaccine_name').value.trim();

  if (!uid)  { showToast('Please select a student.', 'error'); return; }
  if (!name) { showToast('Vaccine name is required.', 'error'); return; }

  btn.disabled = true; btn.classList.add('btn-loading');

  try {
    var res = await doAjax({
      action:          'add',
      user_id:         uid,
      vaccine_name:    name,
      date_given:      document.getElementById('add-date_given').value,
      administered_by: document.getElementById('add-administered_by').value,
      status:          document.getElementById('add-status').value,
      notes:           document.getElementById('add-notes').value,
    });

    if (!res.ok) { showToast(res.msg, 'error'); btn.disabled=false; btn.classList.remove('btn-loading'); return; }

    // Reset form
    document.getElementById('add-user_id').value         = '';
    document.getElementById('add-vaccine_name').value    = '';
    document.getElementById('add-date_given').value      = '';
    document.getElementById('add-administered_by').value = '';
    document.getElementById('add-status').value          = 'Done';
    document.getElementById('add-notes').value           = '';

    showToast(res.msg || 'Vaccination record added!');

    var r = res.row;

    if (isPast(r)) {
      // Goes to past table
      var pastEmpty = document.getElementById('past-empty-row');
      if (pastEmpty) pastEmpty.remove();
      var pastTbody = document.getElementById('past-tbody');
      pastTbody.insertAdjacentHTML('afterbegin', buildPastRow(r));
    } else {
      // Goes to active table
      var activeEmpty = document.getElementById('active-empty-row');
      if (activeEmpty) activeEmpty.remove();
      var activeTbody = document.getElementById('active-tbody');
      activeTbody.insertAdjacentHTML('afterbegin', buildActiveRow(r));
      updateActiveCount();
    }

  } catch(err) {
    showToast('Error: ' + err.message, 'error');
  }

  btn.disabled = false; btn.classList.remove('btn-loading');
}

// ══════════════════════════════════════════════
//  DELETE VACCINATION (active rows only)
// ══════════════════════════════════════════════
async function confirmDelete(vid) {
  if (!confirm('Delete this vaccination record? This cannot be undone.')) return;

  try {
    var res = await doAjax({ action: 'delete', vax_id: vid });
    if (!res.ok) { showToast(res.msg, 'error'); return; }

    var row = document.getElementById('row-' + vid);
    if (row) {
      row.style.transition = 'opacity .3s, transform .3s';
      row.style.opacity = '0';
      row.style.transform = 'translateX(20px)';
      setTimeout(function() {
        row.remove();
        updateActiveCount();
        if (!document.querySelector('#active-tbody tr:not(.empty-row)')) {
          document.getElementById('active-tbody').innerHTML =
            '<tr class="empty-row" id="active-empty-row"><td colspan="7">No active vaccination records found.</td></tr>';
        }
      }, 320);
    }
    showToast(res.msg || 'Record deleted.');
  } catch(err) {
    showToast('Error: ' + err.message, 'error');
  }
}

// ══════════════════════════════════════════════
//  EDIT MODAL — open (active rows only)
// ══════════════════════════════════════════════
function openEdit(vid) {
  var row = document.getElementById('row-' + vid);
  if (!row) { showToast('Row not found — try refreshing the page.', 'error'); return; }

  document.getElementById('edit-vax_id').value = vid;

  var vaccine = row.querySelector('.cell-vaccine');
  var dateEl  = row.querySelector('.cell-date');
  var adminby = row.querySelector('.cell-adminby');
  var notesEl = row.querySelector('.cell-notes');

  document.getElementById('edit-vaccine_name').value    = vaccine ? vaccine.textContent.trim() : '';
  document.getElementById('edit-administered_by').value = adminby ? (adminby.textContent.trim() === '—' ? '' : adminby.textContent.trim()) : '';
  document.getElementById('edit-notes').value           = notesEl ? (notesEl.textContent.trim() === '—' ? '' : notesEl.textContent.trim()) : '';

  var dateText = dateEl ? dateEl.textContent.trim() : '';
  document.getElementById('edit-date_given').value = (dateText && dateText !== '—') ? dateText : '';

  var statusText = row.getAttribute('data-status') || 'Done';
  var sel = document.getElementById('edit-status');
  sel.value = statusText;
  if (!sel.value) sel.value = 'Done';

  document.getElementById('edit-modal').classList.add('open');
  document.body.style.overflow = 'hidden';
  document.getElementById('edit-vaccine_name').focus();
}

function closeEdit() {
  document.getElementById('edit-modal').classList.remove('open');
  document.body.style.overflow = '';
}

// ══════════════════════════════════════════════
//  EDIT MODAL — save
//  If the updated date is now past, move the row
//  from the active table to the past table.
// ══════════════════════════════════════════════
async function submitEdit() {
  var btn     = document.getElementById('btn-edit-submit');
  var vid     = document.getElementById('edit-vax_id').value;
  var vaccine = document.getElementById('edit-vaccine_name').value.trim();

  if (!vaccine) { showToast('Vaccine name is required.', 'error'); return; }

  btn.disabled = true; btn.classList.add('btn-loading');

  try {
    var res = await doAjax({
      action:          'edit',
      vax_id:          vid,
      vaccine_name:    vaccine,
      date_given:      document.getElementById('edit-date_given').value,
      administered_by: document.getElementById('edit-administered_by').value,
      status:          document.getElementById('edit-status').value,
      notes:           document.getElementById('edit-notes').value,
    });

    if (!res.ok) { showToast(res.msg, 'error'); btn.disabled=false; btn.classList.remove('btn-loading'); return; }

    closeEdit();

    var row = document.getElementById('row-' + vid);
    var r   = res.row;

    if (isPast(r)) {
      // Date edited to past → move to past table, remove from active
      if (row) {
        row.style.transition = 'opacity .3s, transform .3s';
        row.style.opacity = '0';
        row.style.transform = 'translateX(20px)';
        setTimeout(function() {
          row.remove();
          updateActiveCount();
          if (!document.querySelector('#active-tbody tr:not(.empty-row)')) {
            document.getElementById('active-tbody').innerHTML =
              '<tr class="empty-row" id="active-empty-row"><td colspan="7">No active vaccination records found.</td></tr>';
          }
          // Add to past table
          var pastEmpty = document.getElementById('past-empty-row');
          if (pastEmpty) pastEmpty.remove();
          document.getElementById('past-tbody').insertAdjacentHTML('afterbegin', buildPastRow(r));
        }, 320);
      }
      showToast('Record saved and moved to Past Records.');
    } else {
      // Still active — update in place
      showToast(res.msg || 'Record updated!');
      if (row) {
        row.insertAdjacentHTML('afterend', buildActiveRow(r));
        row.remove();
        var newRow = document.getElementById('row-' + vid);
        if (newRow) {
          newRow.classList.remove('row-new');
          void newRow.offsetWidth;
          newRow.classList.add('row-flash');
        }
      }
    }

  } catch(err) {
    showToast('Error: ' + err.message, 'error');
  }

  btn.disabled = false; btn.classList.remove('btn-loading');
}

// ── Close modal on backdrop click / Escape ──
document.getElementById('edit-modal').addEventListener('click', function(e) {
  if (e.target === this) closeEdit();
});
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') closeEdit();
});
</script>

<script>
/* ── Canvas background (unchanged) ── */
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