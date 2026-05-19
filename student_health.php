<?php
session_start();
$host="localhost";$dbname="shms";$dbuser="root";$dbpass="";
try{$pdo=new PDO("mysql:host=$host;dbname=$dbname;charset=utf8",$dbuser,$dbpass);$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);}catch(PDOException $e){die("Connection failed: ".$e->getMessage());}
header("Cache-Control: no-cache, no-store, must-revalidate");header("Pragma: no-cache");header("Expires: 0");
$user_id=$_SESSION['user_id']??0;
if(!$user_id){header("Location: login.php");exit();}
$st=$pdo->prepare("SELECT * FROM users WHERE id=? AND role='student'");$st->execute([$user_id]);$student=$st->fetch();
if(!$student){header("Location: login.php");exit();}
$fullname=trim($student['first_name'].' '.$student['last_name']);
$initial=strtoupper(substr($fullname,0,1))?:'S';
$course=$student['course']??'—';

// ── Fetch records using the SAME columns the admin inserts ──
$health_records=[];
try{
    $hr=$pdo->prepare("SELECT * FROM health_records WHERE user_id=? ORDER BY record_date DESC");
    $hr->execute([$user_id]);
    $health_records=$hr->fetchAll(PDO::FETCH_ASSOC);
}catch(Exception $e){}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Health Records – HealthTrack</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;1,400&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --sky:#38bdf8;--blue:#3b82f6;--indigo:#6366f1;--cyan:#22d3ee;--navy:#020c1b;
  --text:#e2e8f0;--muted:rgba(255,255,255,.45);--card:rgba(4,18,46,0.82);--sidebar:240px;
}
html,body{height:100%;}
body{font-family:'DM Sans',sans-serif;background:var(--navy);color:var(--text);min-height:100vh;display:flex;overflow-x:hidden;}
#c1,#c2,#c3{position:fixed;inset:0;width:100%;height:100%;pointer-events:none;}
#c1{z-index:0}#c2{z-index:1}#c3{z-index:2}
.hex{position:fixed;inset:0;z-index:3;pointer-events:none;
  background-image:repeating-linear-gradient(60deg,rgba(56,189,248,.030) 0,rgba(56,189,248,.030) 1px,transparent 0,transparent 50%),repeating-linear-gradient(120deg,rgba(56,189,248,.030) 0,rgba(56,189,248,.030) 1px,transparent 0,transparent 50%),repeating-linear-gradient(0deg,rgba(56,189,248,.012) 0,rgba(56,189,248,.012) 1px,transparent 0,transparent 50%);
  background-size:44px 76px;animation:hexDrift 50s linear infinite;}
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
.s3{width:120px;height:120px;top:78%;left:86%;animation-duration:6s;animation-delay:.9s;border:1.5px solid rgba(99,102,241,.30)}
.s4{width:75px;height:75px;top:78%;left:86%;animation-duration:6s;animation-delay:2.7s;border:1.5px solid rgba(99,102,241,.18)}
.s5{width:150px;height:150px;top:48%;left:96%;animation-duration:7s;animation-delay:1.5s;border:1.5px solid rgba(34,211,238,.25)}
.s6{width:95px;height:95px;top:48%;left:96%;animation-duration:7s;animation-delay:3.5s;border:1.5px solid rgba(34,211,238,.15)}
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
.vig{position:fixed;inset:0;z-index:4;pointer-events:none;
  background:radial-gradient(ellipse 78% 72% at 50% 50%,transparent 28%,rgba(2,8,22,.72) 100%),linear-gradient(180deg,rgba(2,10,28,.22) 0%,transparent 18%,transparent 82%,rgba(2,10,28,.24) 100%);}

/* ── SIDEBAR ── */
.sidebar{width:var(--sidebar);min-height:100vh;background:rgba(2,8,28,0.92);border-right:1px solid rgba(56,189,248,.20);backdrop-filter:blur(22px);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:200;overflow-y:auto;}
.sidebar-header{text-align:center;padding:22px 20px 14px;border-bottom:1px solid rgba(56,189,248,.12);}
.sidebar-header h2{font-family:'Playfair Display',serif;font-size:1.15rem;background:linear-gradient(135deg,#38bdf8,#6366f1);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;}
.sidebar-header p{font-size:.68rem;letter-spacing:.12em;text-transform:uppercase;color:rgba(56,189,248,.55);margin-top:3px;}
.user-block{display:flex;flex-direction:column;align-items:center;padding:18px 16px 14px;border-bottom:1px solid rgba(56,189,248,.10);}
.avatar{width:56px;height:56px;border-radius:50%;background:linear-gradient(135deg,#1d4ed8,#38bdf8);display:flex;align-items:center;justify-content:center;font-size:1.4rem;font-weight:700;color:#fff;margin-bottom:10px;box-shadow:0 0 0 3px rgba(56,189,248,.30),0 0 22px rgba(56,189,248,.22);}
.student-name{font-size:.92rem;font-weight:700;color:#fff;text-align:center;line-height:1.3;}
.student-course{font-size:.72rem;color:rgba(125,211,252,.80);letter-spacing:.06em;margin-top:5px;text-align:center;}
.student-role-tag{display:inline-block;margin-top:7px;background:rgba(56,189,248,.15);border:1px solid rgba(56,189,248,.30);color:#7dd3fc;border-radius:20px;padding:2px 10px;font-size:.67rem;font-weight:600;letter-spacing:.10em;text-transform:uppercase;}
nav{flex:1;padding:12px 0;}
nav a{display:flex;align-items:center;gap:10px;padding:10px 22px;font-size:.86rem;color:rgba(255,255,255,.50);text-decoration:none;transition:all .2s;border-left:3px solid transparent;white-space:nowrap;}
nav a:hover,nav a.active{color:#fff;background:rgba(56,189,248,.13);border-left-color:#38bdf8;}
.sidebar-footer{padding:14px 20px;border-top:1px solid rgba(56,189,248,.10);margin-top:auto;}
.logout-btn{display:block;width:100%;padding:9px;background:rgba(220,50,50,.14);border:1px solid rgba(255,100,100,.22);color:#fca5a5;border-radius:8px;font-size:.84rem;text-align:center;text-decoration:none;transition:background .2s;}
.logout-btn:hover{background:rgba(220,50,50,.28);}
.hamburger{display:none;position:fixed;top:14px;left:14px;z-index:500;background:rgba(2,8,28,.9);border:1px solid rgba(56,189,248,.3);border-radius:8px;padding:8px 10px;cursor:pointer;flex-direction:column;gap:4px;}
.hamburger span{display:block;width:20px;height:2px;background:#7dd3fc;border-radius:2px;}

/* ── MAIN ── */
.main{margin-left:var(--sidebar);flex:1;padding:28px 28px 40px;min-height:100vh;overflow-y:auto;position:relative;z-index:10;}
.topbar{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:22px;flex-wrap:wrap;gap:10px;}
.topbar-left h1{font-family:'Playfair Display',serif;font-size:1.55rem;background:linear-gradient(135deg,#fff 30%,#7dd3fc);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;line-height:1.2;}
.topbar-left .sub{font-size:.78rem;color:var(--muted);margin-top:3px;}
.topbar-right{display:flex;align-items:center;gap:10px;}
.student-tag{background:rgba(56,189,248,.18);border:1px solid rgba(56,189,248,.35);color:#7dd3fc;border-radius:20px;padding:4px 12px;font-size:.72rem;font-weight:600;letter-spacing:.08em;}
.date-tag{font-size:.78rem;color:var(--muted);background:rgba(56,189,248,.08);border:1px solid rgba(56,189,248,.20);border-radius:8px;padding:6px 12px;}
.section-label{font-size:.68rem;letter-spacing:.12em;text-transform:uppercase;color:rgba(56,189,248,.65);display:flex;align-items:center;gap:8px;margin:18px 0 10px;}
.section-label::after{content:'';flex:1;height:1px;background:linear-gradient(90deg,rgba(56,189,248,.25),transparent);}

/* ── SUMMARY CARDS ── */
.summary-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:20px;}
.stat-card{background:rgba(4,18,46,0.75);border:1px solid rgba(56,189,248,.18);border-radius:12px;padding:16px 18px;position:relative;overflow:hidden;backdrop-filter:blur(12px);}
.stat-card::before{content:'';position:absolute;top:0;left:0;right:0;height:1px;background:linear-gradient(90deg,transparent,rgba(56,189,248,.50),transparent);}
.stat-icon{font-size:1.3rem;margin-bottom:6px;}
.stat-value{font-size:1.4rem;font-weight:700;color:#fff;line-height:1;}
.stat-label{font-size:.68rem;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);margin-top:4px;}
.stat-card.green .stat-value{color:#86efac;}
.stat-card.blue .stat-value{color:#7dd3fc;}
.stat-card.yellow .stat-value{color:#fde047;}

/* ── TABLE CARD ── */
.card{background:var(--card);border:1px solid rgba(56,189,248,.18);border-radius:13px;padding:20px 22px;position:relative;overflow:hidden;backdrop-filter:blur(16px);margin-bottom:16px;}
.card::before{content:'';position:absolute;top:0;left:0;right:0;height:1px;background:linear-gradient(90deg,transparent,rgba(56,189,248,.55),rgba(34,211,238,.35),transparent);}
.card-title{font-family:'Playfair Display',serif;font-size:.98rem;color:#fff;display:flex;align-items:center;gap:8px;margin-bottom:14px;padding-bottom:11px;border-bottom:1px solid rgba(56,189,248,.10);}
.card-title::after{content:'';flex:1;height:1px;background:linear-gradient(90deg,rgba(56,189,248,.20),transparent);}
.card-title-right{margin-left:auto;font-family:'DM Sans',sans-serif;font-size:.78rem;font-weight:400;color:var(--muted);}
.readonly-notice{display:inline-flex;align-items:center;gap:6px;background:rgba(56,189,248,.08);border:1px solid rgba(56,189,248,.18);color:#7dd3fc;border-radius:6px;padding:4px 10px;font-size:.72rem;font-weight:500;margin-bottom:14px;}

/* ── TABLE ── */
.table-wrap{overflow-x:auto;}
table{width:100%;border-collapse:collapse;min-width:680px;}
thead th{font-size:.67rem;letter-spacing:.10em;text-transform:uppercase;color:var(--muted);padding:9px 12px;border-bottom:1px solid rgba(56,189,248,.14);text-align:left;white-space:nowrap;background:rgba(4,18,46,.40);}
tbody tr{transition:background .15s;}
tbody tr:hover{background:rgba(56,189,248,.06);}
tbody td{padding:10px 12px;font-size:.84rem;color:rgba(255,255,255,.82);border-bottom:1px solid rgba(255,255,255,.04);vertical-align:middle;}
tbody tr:last-child td{border-bottom:none;}
.empty-row td{text-align:center;color:rgba(255,255,255,.28);font-style:italic;padding:40px;}

/* ── BADGES ── */
.badge{display:inline-block;padding:2px 9px;border-radius:20px;font-size:.70rem;font-weight:600;}
.badge-blue{background:rgba(56,189,248,.14);color:#7dd3fc;border:1px solid rgba(56,189,248,.22);}
.badge-green{background:rgba(34,197,94,.14);color:#86efac;border:1px solid rgba(34,197,94,.22);}
.badge-yellow{background:rgba(234,179,8,.16);color:#fde047;border:1px solid rgba(234,179,8,.22);}
.badge-red{background:rgba(239,68,68,.16);color:#fca5a5;border:1px solid rgba(239,68,68,.22);}
.vbadge{display:inline-block;padding:2px 8px;border-radius:6px;font-size:.76rem;font-weight:600;background:rgba(56,189,248,.09);color:#7dd3fc;border:1px solid rgba(56,189,248,.18);}
.vbadge.warn{background:rgba(234,179,8,.09);color:#fde047;border-color:rgba(234,179,8,.22);}
.vbadge.danger{background:rgba(239,68,68,.09);color:#fca5a5;border-color:rgba(239,68,68,.22);}
.dash{color:rgba(255,255,255,.22);font-style:italic;}

@media(max-width:900px){
  .sidebar{transform:translateX(-100%);}
  .sidebar.open{transform:translateX(0);}
  .main{margin-left:0;padding:20px 14px;padding-top:60px;}
  .hamburger{display:flex;}
  .summary-grid{grid-template-columns:repeat(2,1fr);}
}
@media(max-width:480px){.summary-grid{grid-template-columns:1fr 1fr;}}
</style>
</head>
<body>
<div class="ab ab1"></div><div class="ab ab2"></div><div class="ab ab3"></div><div class="ab ab4"></div>
<canvas id="c1"></canvas><canvas id="c2"></canvas><canvas id="c3"></canvas>
<div class="hex"></div><div class="vig"></div>
<div class="son s1"></div><div class="son s2"></div><div class="son s3"></div><div class="son s4"></div><div class="son s5"></div><div class="son s6"></div>
<div class="cw"><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div><div class="mc"></div></div>
<div class="or or1"></div><div class="or or2"></div><div class="or or3"></div><div class="or or4"></div>

<button class="hamburger" id="hamburger" onclick="toggleSidebar()"><span></span><span></span><span></span></button>

<aside class="sidebar" id="sidebar">
  <div class="sidebar-header"><h2>HealthTrack</h2><p>Student Portal</p></div>
  <div class="user-block">
    <div class="avatar"><?=htmlspecialchars($initial)?></div>
    <div class="student-name"><?=htmlspecialchars($fullname)?></div>
    <div class="student-course"><?=htmlspecialchars($course)?></div>
    <span class="student-role-tag">Student</span>
  </div>
  <nav>
    <a href="student_dashboard.php">🏠 Dashboard</a>
    <a href="student_health.php" class="active">🩺 My Health Records</a>
    <a href="student_vaccinations.php">💉 My Vaccinations</a>
    <a href="student_appointments.php">📅 My Appointments</a>
    <a href="student_announcements.php">📢 Announcements</a>
  </nav>
  <div class="sidebar-footer"><a href="logout.php" class="logout-btn">🚪 Logout</a></div>
</aside>

<main class="main">
  <div class="topbar">
    <div class="topbar-left">
      <h1>🩺 My Health Records</h1>
      <div class="sub">Your clinic visit records — managed by the school clinic. Read-only view.</div>
    </div>
    <div class="topbar-right">
      <span class="date-tag"><?=date('l, F j, Y')?></span>
      <span class="student-tag">STUDENT</span>
    </div>
  </div>

  <?php
  $total    = count($health_records);
  $latest   = $total > 0 ? $health_records[0] : null;
  $latestBMI = $latest['bmi'] ?? null;
  $latestDate = $latest ? date('M j, Y', strtotime($latest['record_date'])) : '—';

  function bmiCategory($bmi) {
    if ($bmi === null || $bmi == 0) return ['—', ''];
    if ($bmi < 18.5) return ['Underweight', 'blue'];
    if ($bmi < 25)   return ['Normal', 'green'];
    if ($bmi < 30)   return ['Overweight', 'yellow'];
    return ['Obese', 'red'];
  }
  [$bmiLabel, $bmiColor] = bmiCategory($latestBMI);
  ?>

  <!-- Summary Cards -->
  <div class="summary-grid">
    <div class="stat-card blue">
      <div class="stat-icon">📋</div>
      <div class="stat-value"><?=$total?></div>
      <div class="stat-label">Total Records</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon">📅</div>
      <div class="stat-value" style="font-size:1.0rem;color:#7dd3fc;"><?=$latestDate?></div>
      <div class="stat-label">Last Visit</div>
    </div>
    <div class="stat-card <?=$bmiColor?>">
      <div class="stat-icon">⚖️</div>
      <div class="stat-value"><?=$latestBMI ?? '—'?></div>
      <div class="stat-label">Latest BMI <?= $bmiLabel !== '—' ? "($bmiLabel)" : '' ?></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon">❤️</div>
      <div class="stat-value" style="font-size:1.0rem;color:#f9a8d4;"><?=htmlspecialchars($latest['blood_pressure'] ?? '—')?></div>
      <div class="stat-label">Last Blood Pressure</div>
    </div>
  </div>

  <div class="section-label">🩺 Clinic Visit Records</div>

  <div class="card">
    <div class="card-title">
      Health Records
      <span class="card-title-right"><?=$total?> record<?=$total!==1?'s':''?> on file</span>
    </div>
    <div class="readonly-notice">🔒 Read-only — Records are added and managed by the clinic</div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Date</th>
            <th>Weight (kg)</th>
            <th>Height (cm)</th>
            <th>BMI</th>
            <th>Blood Pressure</th>
            <th>Temp (°C)</th>
            <th>Heart Rate</th>
            <th>O₂ Sat (%)</th>
            <th>Notes</th>
          </tr>
        </thead>
        <tbody>
          <?php if(empty($health_records)): ?>
            <tr class="empty-row">
              <td colspan="9">No health records on file yet. The clinic will add records after your visit.</td>
            </tr>
          <?php else: foreach($health_records as $rec):
            $bmi  = $rec['bmi'] ?? null;
            $temp = $rec['temperature'] ?? null;
            $hr   = $rec['heart_rate'] ?? null;
            $o2   = $rec['oxygen_sat'] ?? null;

            $bmiCls = '';
            if ($bmi !== null && $bmi != 0) {
              if ($bmi < 18.5)       $bmiCls = 'badge-blue';
              elseif ($bmi < 25)     $bmiCls = 'badge-green';
              elseif ($bmi < 30)     $bmiCls = 'badge-yellow';
              else                   $bmiCls = 'badge-red';
            }

            $tempCls = ($temp !== null && $temp >= 38) ? 'danger' : '';
            $o2Cls = ($o2 !== null && $o2 < 95) ? 'danger' : '';
            $hrCls = ($hr !== null && ($hr < 60 || $hr > 100)) ? 'warn' : '';
          ?>
          <tr>
            <td style="white-space:nowrap;font-weight:500;"><?=htmlspecialchars(date('M j, Y', strtotime($rec['record_date'])))?></td>
            <td><?= $rec['weight'] !== null ? htmlspecialchars($rec['weight']).' kg' : '<span class="dash">—</span>' ?></td>
            <td><?= $rec['height'] !== null ? htmlspecialchars($rec['height']).' cm' : '<span class="dash">—</span>' ?></td>
            <td>
              <?php if ($bmi !== null && $bmi != 0): ?>
                <span class="badge <?=$bmiCls?>"><?=htmlspecialchars($bmi)?></span>
              <?php else: ?><span class="dash">—</span><?php endif; ?>
            </td>
            <td>
              <?= !empty($rec['blood_pressure'])
                ? '<span class="vbadge">'.htmlspecialchars($rec['blood_pressure']).'</span>'
                : '<span class="dash">—</span>' ?>
            </td>
            <td>
              <?= $temp !== null
                ? '<span class="vbadge '.$tempCls.'">'.htmlspecialchars($temp).'°C</span>'
                : '<span class="dash">—</span>' ?>
            </td>
            <td>
              <?= $hr !== null
                ? '<span class="vbadge '.$hrCls.'">'.htmlspecialchars($hr).' bpm</span>'
                : '<span class="dash">—</span>' ?>
            </td>
            <td>
              <?= $o2 !== null
                ? '<span class="vbadge '.$o2Cls.'">'.htmlspecialchars($o2).'%</span>'
                : '<span class="dash">—</span>' ?>
            </td>
            <td style="max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"
                title="<?=htmlspecialchars($rec['notes']??'')?>">
              <?= !empty($rec['notes'])
                ? htmlspecialchars(mb_substr($rec['notes'], 0, 45)).(mb_strlen($rec['notes'])>45?'…':'')
                : '<span class="dash">—</span>' ?>
            </td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</main>

<script>
function toggleSidebar(){document.getElementById('sidebar').classList.toggle('open');}
document.addEventListener('click',function(e){
  var s=document.getElementById('sidebar'),h=document.getElementById('hamburger');
  if(window.innerWidth<=900&&!s.contains(e.target)&&!h.contains(e.target))s.classList.remove('open');
});

(function(){
var c1=document.getElementById('c1'),x1=c1.getContext('2d');
var c2=document.getElementById('c2'),x2=c2.getContext('2d');
var c3=document.getElementById('c3'),x3=c3.getContext('2d');
var W,H,T=0,lastT=performance.now();
function resize(){W=c1.width=c2.width=c3.width=innerWidth;H=c1.height=c2.height=c3.height=innerHeight;buildNet();buildVessels();}
window.addEventListener('resize',resize);
var auroras=[
  {x:.15,y:.18,r:.48,ph:0.0,sp:.00016,col:'rgba(59,130,246,'},
  {x:.78,y:.12,r:.42,ph:1.5,sp:.00013,col:'rgba(99,102,241,'},
  {x:.55,y:.68,r:.55,ph:2.8,sp:.00019,col:'rgba(56,189,248,'},
  {x:.90,y:.80,r:.38,ph:4.0,sp:.00015,col:'rgba(34,211,238,'},
  {x:.08,y:.82,r:.32,ph:5.2,sp:.00011,col:'rgba(96,165,250,'},
  {x:.65,y:.32,r:.28,ph:1.1,sp:.00021,col:'rgba(129,140,248,'},
];
function drawAurora(ts){x1.clearRect(0,0,W,H);x1.fillStyle='#020c1b';x1.fillRect(0,0,W,H);var cg=x1.createRadialGradient(W*.5,H*.42,0,W*.5,H*.42,W*.68);cg.addColorStop(0,'rgba(59,130,246,.07)');cg.addColorStop(.6,'rgba(99,102,241,.03)');cg.addColorStop(1,'transparent');x1.fillStyle=cg;x1.fillRect(0,0,W,H);auroras.forEach(function(a){var dx=Math.sin(ts*a.sp+a.ph)*.07,dy=Math.cos(ts*a.sp*.7+a.ph)*.055,ox=(a.x+dx)*W,oy=(a.y+dy)*H,pulse=1+.09*Math.sin(ts*a.sp*1.4+a.ph),r=a.r*Math.min(W,H)*pulse,g=x1.createRadialGradient(ox,oy,0,ox,oy,r);g.addColorStop(0,a.col+'.22)');g.addColorStop(.45,a.col+'.09)');g.addColorStop(1,'transparent');x1.fillStyle=g;x1.fillRect(0,0,W,H);});var horizon=H*.46,scroll=(T*.055)%(H/15);x1.save();for(var i=0;i<=22;i++){var bx=i/22*W;x1.beginPath();x1.moveTo(W*.5+(bx-W*.5)*.004,horizon);x1.lineTo(bx,H);x1.strokeStyle='rgba(56,189,248,'+(.018+.038*(i/22))+')';x1.lineWidth=.65;x1.stroke();}for(var j=0;j<=18;j++){var fr=j/18,py=horizon+(H-horizon)*Math.pow(fr,1.65)+scroll*Math.pow(fr,1.65);if(py>H)continue;var hw=W*.5+W*.5*fr;x1.beginPath();x1.moveTo(W*.5-hw,py);x1.lineTo(W*.5+hw,py);x1.strokeStyle='rgba(56,189,248,'+(fr*.13)+')';x1.lineWidth=.6;x1.stroke();}x1.restore();}
var net=[];
function buildNet(){net=[];var n=Math.min(80,Math.floor(W*H/15000));var cols=['#38bdf8','#3b82f6','#6366f1','#22d3ee','#818cf8','#60a5fa'];for(var i=0;i<n;i++)net.push({x:Math.random()*W,y:Math.random()*H,vx:(Math.random()-.5)*.32,vy:(Math.random()-.5)*.32,r:.7+Math.random()*2,col:cols[Math.floor(Math.random()*cols.length)],ph:Math.random()*Math.PI*2,sp:.5+Math.random()*.9});}
function h2r(hex,a){var r=parseInt(hex.slice(1,3),16),g=parseInt(hex.slice(3,5),16),b=parseInt(hex.slice(5,7),16);return'rgba('+r+','+g+','+b+','+a+')';}
function drawNet(dt){x2.save();net.forEach(function(p){p.x+=p.vx;p.y+=p.vy;if(p.x<0)p.x=W;if(p.x>W)p.x=0;if(p.y<0)p.y=H;if(p.y>H)p.y=0;p.ph+=dt*p.sp;});var maxD=168;for(var i=0;i<net.length;i++)for(var j=i+1;j<net.length;j++){var dx=net[i].x-net[j].x,dy=net[i].y-net[j].y,d=Math.sqrt(dx*dx+dy*dy);if(d<maxD){x2.beginPath();x2.moveTo(net[i].x,net[i].y);x2.lineTo(net[j].x,net[j].y);x2.strokeStyle=h2r(net[i].col,(1-d/maxD)*.20);x2.lineWidth=.55;x2.stroke();}}net.forEach(function(p){var g=(Math.sin(p.ph)+1)*.5,a=.30+g*.58;x2.beginPath();x2.arc(p.x,p.y,p.r+g*1.4,0,Math.PI*2);x2.fillStyle=h2r(p.col,a);x2.shadowColor=p.col;x2.shadowBlur=9;x2.fill();x2.shadowBlur=0;});x2.restore();}
var vessels=[];function buildVessels(){vessels=[];function branch(x,y,angle,len,depth){if(depth<0||len<8)return;var ex=x+Math.cos(angle)*len,ey=y+Math.sin(angle)*len,cp1x=x+Math.cos(angle-.25)*len*.5,cp1y=y+Math.sin(angle-.25)*len*.5;vessels.push({x1:x,y1:y,x2:ex,y2:ey,cp1x:cp1x,cp1y:cp1y,a:.10+depth*.09,w:.4+depth*.5,phase:Math.random()*Math.PI*2});branch(ex,ey,angle-.38,len*.68,depth-1);branch(ex,ey,angle+.35,len*.62,depth-1);if(depth>2)branch(ex,ey,angle+.08,len*.55,depth-2);}branch(W*.02,H*.3,-.18,H*.18,5);branch(W*.02,H*.6,.22,H*.16,4);branch(W*.02,H*.8,-.10,H*.12,4);}
function drawVessels(){x2.save();vessels.forEach(function(v){var pulse=.7+.3*Math.sin(T*1.8+v.phase);x2.beginPath();x2.moveTo(v.x1,v.y1);x2.quadraticCurveTo(v.cp1x,v.cp1y,v.x2,v.y2);x2.strokeStyle='rgba(56,189,248,'+(v.a*pulse)+')';x2.lineWidth=v.w;x2.stroke();var frac=((T*.3+v.phase)%1),tx=v.x1+(v.x2-v.x1)*frac,ty=v.y1+(v.y2-v.y1)*frac;x2.beginPath();x2.arc(tx,ty,2.2,0,Math.PI*2);x2.fillStyle='rgba(96,165,250,'+(v.a*2.2)+')';x2.fill();});x2.restore();}
function drawDNA(){var hx=W*.88,ht=H*.04,hl=H*.92,amp=30,steps=110,ph=T*.95;x2.save();var p1=null,p2=null;for(var i=0;i<=steps;i++){var fr=i/steps,y=ht+fr*hl,a1=fr*Math.PI*9+ph,a2=a1+Math.PI,x1v=hx+Math.sin(a1)*amp,x2v=hx+Math.sin(a2)*amp,d1=(Math.sin(a1)+1)*.5,d2=(Math.sin(a2)+1)*.5;if(p1){x2.beginPath();x2.moveTo(p1.x,p1.y);x2.lineTo(x1v,y);x2.strokeStyle='rgba(56,189,248,'+(.16+d1*.55)+')';x2.lineWidth=1.7;x2.stroke();}if(p2){x2.beginPath();x2.moveTo(p2.x,p2.y);x2.lineTo(x2v,y);x2.strokeStyle='rgba(99,102,241,'+(.16+d2*.55)+')';x2.lineWidth=1.7;x2.stroke();}if(i%10===0){x2.beginPath();x2.moveTo(x1v,y);x2.lineTo(x2v,y);x2.strokeStyle='rgba(34,211,238,'+(Math.min(d1,d2)*.55)+')';x2.lineWidth=.9;x2.stroke();x2.beginPath();x2.arc(x1v,y,2.3,0,Math.PI*2);x2.fillStyle='rgba(56,189,248,'+(d1*.8+.14)+')';x2.fill();x2.beginPath();x2.arc(x2v,y,2.3,0,Math.PI*2);x2.fillStyle='rgba(99,102,241,'+(d2*.8+.14)+')';x2.fill();}p1={x:x1v,y:y};p2={x:x2v,y:y};}x2.restore();}
function ecg(p){p=((p%1)+1)%1;if(p<.10)return 0;if(p<.17)return Math.sin((p-.10)/.07*Math.PI)*.14;if(p<.28)return 0;if(p<.305)return-.09;if(p<.340)return 1.0;if(p<.368)return-.43;if(p<.400)return 0;if(p<.510)return Math.sin((p-.400)/.11*Math.PI)*.25;return 0;}
var ecgR=[{yF:.20,amp:82,spd:.32,off:0,a:.72,w:2.1,col:'rgba(56,189,248,',core:'rgba(186,230,253,'},{yF:.52,amp:60,spd:.24,off:.35,a:.48,w:1.6,col:'rgba(99,102,241,',core:'rgba(199,210,254,'},{yF:.80,amp:44,spd:.18,off:.68,a:.30,w:1.2,col:'rgba(34,211,238,',core:'rgba(165,243,252,'}];
function drawECG(){var period=W*.50;x3.save();ecgR.forEach(function(ln){var bY=H*ln.yF;x3.beginPath();x3.lineJoin='round';x3.lineCap='round';x3.shadowColor=ln.col+'1)';x3.shadowBlur=11;x3.strokeStyle=ln.col+ln.a+')';x3.lineWidth=ln.w;for(var px=0;px<=W;px+=1.5){var py=bY-ecg(px/period-T*ln.spd*.10+ln.off)*ln.amp;if(px===0)x3.moveTo(px,py);else x3.lineTo(px,py);}x3.stroke();x3.shadowBlur=0;x3.beginPath();x3.strokeStyle=ln.core+(ln.a*.52)+')';x3.lineWidth=ln.w*.38;for(var px2=0;px2<=W;px2+=1.5){var py2=bY-ecg(px2/period-T*ln.spd*.10+ln.off)*ln.amp;if(px2===0)x3.moveTo(px2,py2);else x3.lineTo(px2,py2);}x3.stroke();});x3.restore();}
var mri=[{cx:.14,cy:.22,r:62,spd:.50,a:.38,col:'rgba(56,189,248,'},{cx:.86,cy:.78,r:50,spd:-.40,a:.30,col:'rgba(99,102,241,'},{cx:.92,cy:.35,r:40,spd:.65,a:.24,col:'rgba(34,211,238,'}];
function drawMRI(){x3.save();mri.forEach(function(m){var rx=m.cx*W,ry=m.cy*H,ang=T*m.spd;x3.beginPath();x3.arc(rx,ry,m.r,0,Math.PI*2);x3.strokeStyle=m.col+m.a+')';x3.lineWidth=.9;x3.setLineDash([5,8]);x3.stroke();x3.setLineDash([]);x3.beginPath();x3.arc(rx,ry,m.r*.55,0,Math.PI*2);x3.strokeStyle=m.col+(m.a*.5)+')';x3.lineWidth=.6;x3.setLineDash([3,7]);x3.stroke();x3.setLineDash([]);var bx=rx+Math.cos(ang)*m.r,by=ry+Math.sin(ang)*m.r,g=x3.createLinearGradient(rx,ry,bx,by);g.addColorStop(0,m.col+'0)');g.addColorStop(1,m.col+(m.a*1.5)+')');x3.beginPath();x3.moveTo(rx,ry);x3.lineTo(bx,by);x3.strokeStyle=g;x3.lineWidth=1.8;x3.stroke();x3.beginPath();x3.arc(rx,ry,m.r,ang-.9,ang);x3.strokeStyle=m.col+(m.a*.38)+')';x3.lineWidth=m.r*.65;x3.stroke();x3.strokeStyle=m.col+(m.a*1.4)+')';x3.lineWidth=1;x3.beginPath();x3.moveTo(rx-10,ry);x3.lineTo(rx+10,ry);x3.moveTo(rx,ry-10);x3.lineTo(rx,ry+10);x3.stroke();x3.beginPath();x3.arc(bx,by,4,0,Math.PI*2);x3.fillStyle=m.col+(m.a*2.4)+')';x3.shadowColor=m.col+'1)';x3.shadowBlur=12;x3.fill();x3.shadowBlur=0;});x3.restore();}
var cells=[{cx:.28,cy:.76,r:52,pts:8,ph:0,sp:.28,col:'rgba(56,189,248,'},{cx:.70,cy:.22,r:40,pts:7,ph:1.8,sp:.36,col:'rgba(99,102,241,'},{cx:.48,cy:.55,r:32,pts:9,ph:3.2,sp:.42,col:'rgba(34,211,238,'},{cx:.82,cy:.52,r:26,pts:6,ph:.8,sp:.55,col:'rgba(96,165,250,'}];
function drawCells(){x3.save();cells.forEach(function(c){x3.beginPath();for(var k=0;k<=c.pts;k++){var ang=k/c.pts*Math.PI*2,w=1+.20*Math.sin(c.ph+T*c.sp+k*1.4),rx=c.cx*W+Math.cos(ang)*c.r*w,ry=c.cy*H+Math.sin(ang)*c.r*w;if(k===0)x3.moveTo(rx,ry);else x3.lineTo(rx,ry);}x3.closePath();x3.strokeStyle=c.col+'.28)';x3.lineWidth=1.2;x3.stroke();x3.beginPath();x3.arc(c.cx*W,c.cy*H,4.5,0,Math.PI*2);x3.fillStyle=c.col+'.55)';x3.fill();x3.beginPath();x3.arc(c.cx*W,c.cy*H,c.r*.45,0,Math.PI*2);x3.strokeStyle=c.col+'.16)';x3.lineWidth=.7;x3.setLineDash([3,5]);x3.stroke();x3.setLineDash([]);});x3.restore();}
var rain=[];for(var ri=0;ri<22;ri++)rain.push({x:0,y:Math.random()*500,spd:.55+Math.random()*1.5,len:16+Math.random()*58,a:.06+Math.random()*.16});
function initRain(){rain.forEach(function(r){r.x=W*.58+Math.random()*W*.44;});}
function drawRain(dt){x3.save();rain.forEach(function(r){r.y+=r.spd*dt*60;if(r.y-r.len>H){r.y=-r.len;r.x=W*.58+Math.random()*W*.44;}var g=x3.createLinearGradient(r.x,r.y-r.len,r.x,r.y);g.addColorStop(0,'rgba(56,189,248,0)');g.addColorStop(1,'rgba(56,189,248,'+r.a+')');x3.beginPath();x3.moveTo(r.x,r.y-r.len);x3.lineTo(r.x,r.y);x3.strokeStyle=g;x3.lineWidth=.9;x3.stroke();});x3.restore();}
function frame(now){var dt=Math.min((now-lastT)/1000,.05);lastT=now;T+=dt;drawAurora(now);x2.clearRect(0,0,W,H);drawNet(dt);drawVessels();drawDNA();x3.clearRect(0,0,W,H);drawECG();drawMRI();drawCells();drawRain(dt);requestAnimationFrame(frame);}
resize();initRain();requestAnimationFrame(frame);
})();
</script>
</body>
</html>