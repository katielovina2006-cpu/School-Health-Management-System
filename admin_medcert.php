<?php
session_start();
require 'db.php';

header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
if (($_SESSION['role'] ?? 'student') !== 'admin') { header("Location: student_dashboard.php"); exit(); }

$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$admin    = $stmt->fetch();
$fullname = trim(($admin['firstname'] ?? '') . ' ' . ($admin['lastname'] ?? ''));
$initial  = strtoupper(substr($fullname, 0, 1));

$msg = '';
$msg_type = '';

// Handle issue
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cert_action']) && $_POST['cert_action'] === 'issue') {
    $cert_id = (int)($_POST['cert_id'] ?? 0);
    try {
        $upd = $pdo->prepare("UPDATE medical_certificates SET status='Issued', date_issued=CURDATE(), issued_by=? WHERE id=?");
        $upd->execute([$fullname, $cert_id]);
        $msg = '✅ Certificate issued successfully.';
        $msg_type = 'success';
    } catch (Exception $e) {
        $msg = '❌ Failed to issue certificate.';
        $msg_type = 'error';
    }
}

// Handle reject
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cert_action']) && $_POST['cert_action'] === 'reject') {
    $cert_id = (int)($_POST['cert_id'] ?? 0);
    try {
        $upd = $pdo->prepare("UPDATE medical_certificates SET status='Rejected' WHERE id=?");
        $upd->execute([$cert_id]);
        $msg = '🚫 Certificate request rejected.';
        $msg_type = 'error';
    } catch (Exception $e) {}
}

// Fetch all certs with student info
$filter = $_GET['filter'] ?? 'all';
$where = '';
if ($filter === 'pending') $where = "WHERE mc.status = 'Pending'";
elseif ($filter === 'issued') $where = "WHERE mc.status = 'Issued'";
elseif ($filter === 'rejected') $where = "WHERE mc.status IN ('Rejected','Cancelled')";

$certs = [];
try {
    $certs = $pdo->query("
        SELECT mc.*, u.firstname, u.lastname, u.student_id, u.course, u.year_level
        FROM medical_certificates mc
        JOIN users u ON u.id = mc.user_id
        $where
        ORDER BY mc.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// Counts
$count_pending  = 0;
$count_issued   = 0;
$count_rejected = 0;
try {
    $count_pending  = $pdo->query("SELECT COUNT(*) FROM medical_certificates WHERE status='Pending'")->fetchColumn();
    $count_issued   = $pdo->query("SELECT COUNT(*) FROM medical_certificates WHERE status='Issued'")->fetchColumn();
    $count_rejected = $pdo->query("SELECT COUNT(*) FROM medical_certificates WHERE status IN ('Rejected','Cancelled')")->fetchColumn();
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Medical Certificates – HealthTrack Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--navy:#020c1b;--card:rgba(4,18,46,0.75);}
body{font-family:'DM Sans',sans-serif;background:var(--navy);color:#fff;min-height:100vh;display:flex;}
.ab{position:fixed;border-radius:50%;filter:blur(90px);pointer-events:none;animation:abDrift ease-in-out infinite alternate;}
.ab1{width:65vw;height:65vw;top:-22vw;left:-18vw;background:radial-gradient(circle,rgba(59,130,246,.22) 0%,transparent 70%);animation-duration:26s;z-index:0}
.ab2{width:55vw;height:55vw;bottom:-20vw;right:-14vw;background:radial-gradient(circle,rgba(99,102,241,.20) 0%,transparent 70%);animation-duration:32s;animation-direction:alternate-reverse;z-index:0}
@keyframes abDrift{0%{transform:translate(0,0) scale(1)}100%{transform:translate(-4vw,2vw) scale(.90)}}
.vig{position:fixed;inset:0;z-index:2;pointer-events:none;background:radial-gradient(ellipse 78% 72% at 50% 50%,transparent 28%,rgba(2,8,22,.72) 100%);}
.sidebar{width:240px;min-height:100vh;background:rgba(4,15,44,0.72);border-right:1px solid rgba(56,189,248,.18);backdrop-filter:blur(22px);display:flex;flex-direction:column;padding:28px 0;position:fixed;top:0;left:0;bottom:0;z-index:200;transition:transform .3s;}
.sidebar-logo{text-align:center;padding:0 20px 28px;border-bottom:1px solid rgba(56,189,248,.12);}
.sidebar-logo h2{font-family:'Playfair Display',serif;font-size:1.2rem;color:#fff;}
.sidebar-logo p{font-size:.70rem;letter-spacing:.12em;text-transform:uppercase;color:rgba(255,255,255,.45);margin-top:4px;}
.avatar{width:52px;height:52px;border-radius:50%;background:linear-gradient(135deg,#7c3aed,#6366f1);display:flex;align-items:center;justify-content:center;font-size:1.3rem;font-weight:700;color:#fff;margin:20px auto 10px;box-shadow:0 0 0 3px rgba(99,102,241,.30);}
.sidebar-name{text-align:center;font-size:.85rem;font-weight:600;color:#e2e8f0;padding:0 16px;}
.sidebar-role{text-align:center;font-size:.70rem;color:rgba(167,139,250,.85);letter-spacing:.10em;text-transform:uppercase;margin-top:3px;}
nav{margin-top:28px;flex:1;}
nav a{display:flex;align-items:center;gap:10px;padding:11px 24px;font-size:.88rem;color:rgba(255,255,255,.60);text-decoration:none;transition:all .2s;border-left:3px solid transparent;}
nav a:hover,nav a.active{color:#fff;background:rgba(99,102,241,.15);border-left-color:#6366f1;}
.sidebar-footer{padding:20px 24px 0;border-top:1px solid rgba(56,189,248,.10);margin-top:auto;}
.logout-btn{display:block;width:100%;padding:10px;background:rgba(220,50,50,.15);border:1px solid rgba(255,100,100,.25);color:#fca5a5;border-radius:9px;font-size:.85rem;text-align:center;text-decoration:none;cursor:pointer;}
.logout-btn:hover{background:rgba(220,50,50,.30);}
.hamburger{display:none;position:fixed;top:16px;left:16px;z-index:500;background:rgba(4,18,46,.9);border:1px solid rgba(99,102,241,.3);border-radius:8px;padding:8px 10px;cursor:pointer;flex-direction:column;gap:4px;}
.hamburger span{display:block;width:20px;height:2px;background:#a5b4fc;border-radius:2px;}
.main{margin-left:240px;flex:1;padding:36px 32px;min-height:100vh;position:relative;z-index:10;}
.topbar{display:flex;align-items:center;justify-content:space-between;margin-bottom:28px;flex-wrap:wrap;gap:12px;}
.topbar h1{font-family:'Playfair Display',serif;font-size:1.6rem;color:#fff;}
.topbar .date{font-size:.80rem;color:rgba(255,255,255,.45);}
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:28px;}
.stat-card{background:var(--card);border:1px solid rgba(56,189,248,.22);border-radius:14px;padding:20px 22px;position:relative;overflow:hidden;backdrop-filter:blur(16px);}
.stat-card::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;}
.stat-card.pending::before{background:linear-gradient(90deg,#f59e0b,#fde047);}
.stat-card.issued::before{background:linear-gradient(90deg,#22c55e,#34d399);}
.stat-card.rejected::before{background:linear-gradient(90deg,#ef4444,#f87171);}
.stat-card .label{font-size:.70rem;letter-spacing:.10em;text-transform:uppercase;color:rgba(255,255,255,.50);margin-bottom:8px;}
.stat-card .value{font-size:2rem;font-weight:700;background:linear-gradient(135deg,#fff,#a5b4fc);-webkit-background-clip:text;-webkit-text-fill-color:transparent;}
.stat-card .sub{font-size:.72rem;color:rgba(255,255,255,.35);margin-top:4px;}
.section{background:var(--card);border:1px solid rgba(56,189,248,.18);border-radius:14px;padding:24px;margin-bottom:24px;backdrop-filter:blur(16px);position:relative;overflow:hidden;}
.section::before{content:'';position:absolute;top:0;left:0;right:0;height:1px;background:linear-gradient(90deg,transparent,rgba(99,102,241,.6),rgba(56,189,248,.4),transparent);}
.section-title{font-family:'Playfair Display',serif;font-size:1.05rem;color:#fff;margin-bottom:18px;display:flex;align-items:center;gap:8px;}
.section-title::after{content:'';flex:1;height:1px;background:linear-gradient(90deg,rgba(99,102,241,.3),transparent);}
.filter-tabs{display:flex;gap:8px;margin-bottom:20px;flex-wrap:wrap;}
.filter-tab{padding:8px 18px;border-radius:20px;font-size:.80rem;font-weight:600;text-decoration:none;transition:all .2s;border:1px solid transparent;}
.filter-tab.all{background:rgba(99,102,241,.15);border-color:rgba(99,102,241,.3);color:#a5b4fc;}
.filter-tab.all.active,.filter-tab.all:hover{background:rgba(99,102,241,.35);color:#fff;}
.filter-tab.pending{background:rgba(234,179,8,.10);border-color:rgba(234,179,8,.25);color:#fde047;}
.filter-tab.pending.active,.filter-tab.pending:hover{background:rgba(234,179,8,.30);color:#fff;}
.filter-tab.issued{background:rgba(34,197,94,.10);border-color:rgba(34,197,94,.25);color:#86efac;}
.filter-tab.issued.active,.filter-tab.issued:hover{background:rgba(34,197,94,.30);color:#fff;}
.filter-tab.rejected{background:rgba(239,68,68,.10);border-color:rgba(239,68,68,.25);color:#fca5a5;}
.filter-tab.rejected.active,.filter-tab.rejected:hover{background:rgba(239,68,68,.30);color:#fff;}
.search-bar{width:100%;padding:10px 14px;background:rgba(255,255,255,.06);border:1px solid rgba(99,102,241,.25);border-radius:9px;color:#fff;font-size:.90rem;outline:none;margin-bottom:18px;transition:border-color .2s;font-family:'DM Sans',sans-serif;}
.search-bar::placeholder{color:rgba(255,255,255,.35);}
.search-bar:focus{border-color:#6366f1;}
table{width:100%;border-collapse:collapse;}
thead th{font-size:.72rem;letter-spacing:.10em;text-transform:uppercase;color:rgba(255,255,255,.45);padding:10px 14px;border-bottom:1px solid rgba(56,189,248,.15);text-align:left;}
tbody tr{transition:background .15s;}
tbody tr:hover{background:rgba(99,102,241,.07);}
tbody td{padding:12px 14px;font-size:.86rem;color:rgba(255,255,255,.80);border-bottom:1px solid rgba(255,255,255,.05);}
.empty-row td{text-align:center;color:rgba(255,255,255,.30);font-style:italic;padding:36px;}
.badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:.72rem;font-weight:600;}
.badge-yellow{background:rgba(234,179,8,.2);color:#fde047;}
.badge-green{background:rgba(34,197,94,.2);color:#86efac;}
.badge-red{background:rgba(239,68,68,.2);color:#fca5a5;}
.badge-blue{background:rgba(59,130,246,.2);color:#93c5fd;}
.btn-sm{padding:6px 14px;border:none;border-radius:7px;font-size:.78rem;font-weight:600;cursor:pointer;font-family:'DM Sans',sans-serif;transition:all .18s;}
.btn-issue{background:rgba(34,211,238,.15);color:#67e8f9;border:1px solid rgba(34,211,238,.3);}
.btn-issue:hover{background:rgba(34,211,238,.35);color:#fff;}
.btn-reject{background:rgba(239,68,68,.12);color:#fca5a5;border:1px solid rgba(239,68,68,.22);}
.btn-reject:hover{background:rgba(239,68,68,.35);color:#fff;}
.msg-success{background:rgba(34,197,94,.12);border:1px solid rgba(34,197,94,.3);color:#86efac;padding:12px 16px;border-radius:9px;font-size:.87rem;margin-bottom:18px;}
.msg-error{background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.3);color:#fca5a5;padding:12px 16px;border-radius:9px;font-size:.87rem;margin-bottom:18px;}
@media(max-width:900px){.stats{grid-template-columns:1fr 1fr;}.sidebar{transform:translateX(-100%);}.sidebar.open{transform:translateX(0);}.main{margin-left:0;padding:24px 16px;padding-top:64px;}.hamburger{display:flex;}}
</style>
</head>
<body>
<div class="ab ab1"></div><div class="ab ab2"></div>
<div class="vig"></div>

<button class="hamburger" id="hamburger" onclick="toggleSidebar()"><span></span><span></span><span></span></button>

<aside class="sidebar" id="sidebar">
  <div class="sidebar-logo"><h2>HealthTrack</h2><p>ICAS Admin Panel</p></div>
  <div class="avatar"><?= htmlspecialchars($initial) ?></div>
  <div class="sidebar-name"><?= htmlspecialchars($fullname) ?></div>
  <div class="sidebar-role">Administrator</div>
  <nav>
    <a href="admin_dashboard.php">🏠 Dashboard</a>
    <a href="admin_health.php">🩺 Health Records</a>
    <a href="admin_vaccinations.php">💉 Vaccinations</a>
    <a href="admin_appointments.php">📅 Appointments</a>
    <a href="admin_medcerts.php" class="active">📄 Med Certificates</a>
    <a href="admin_announcements.php">📢 Announcements</a>
    <a href="admin_reports.php">📊 Reports</a>
  </nav>
  <div class="sidebar-footer"><a href="logout.php" class="logout-btn">🚪 Logout</a></div>
</aside>

<main class="main">
  <div class="topbar">
    <h1>📄 Medical Certificates</h1>
    <span class="date"><?= date('l, F j, Y') ?></span>
  </div>

  <?php if ($msg): ?><div class="msg-<?= $msg_type ?>"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

  <!-- Stats -->
  <div class="stats">
    <div class="stat-card pending">
      <div class="label">Pending</div>
      <div class="value"><?= $count_pending ?></div>
      <div class="sub">Awaiting action</div>
    </div>
    <div class="stat-card issued">
      <div class="label">Issued</div>
      <div class="value"><?= $count_issued ?></div>
      <div class="sub">Certificates released</div>
    </div>
    <div class="stat-card rejected">
      <div class="label">Rejected / Cancelled</div>
      <div class="value"><?= $count_rejected ?></div>
      <div class="sub">Not processed</div>
    </div>
  </div>

  <div class="section">
    <div class="section-title">📋 All Certificate Requests</div>

    <!-- Filter Tabs -->
    <div class="filter-tabs">
      <a href="?filter=all" class="filter-tab all <?= $filter === 'all' ? 'active' : '' ?>">All Requests</a>
      <a href="?filter=pending" class="filter-tab pending <?= $filter === 'pending' ? 'active' : '' ?>">⏳ Pending (<?= $count_pending ?>)</a>
      <a href="?filter=issued" class="filter-tab issued <?= $filter === 'issued' ? 'active' : '' ?>">✅ Issued (<?= $count_issued ?>)</a>
      <a href="?filter=rejected" class="filter-tab rejected <?= $filter === 'rejected' ? 'active' : '' ?>">🚫 Rejected/Cancelled</a>
    </div>

    <input class="search-bar" type="text" id="certSearch" placeholder="🔍 Search by student name, purpose, or ID..." onkeyup="filterTable()">

    <table id="certTable">
      <thead>
        <tr>
          <th>Student</th>
          <th>Student ID</th>
          <th>Course</th>
          <th>Purpose</th>
          <th>Requested</th>
          <th>Status</th>
          <th>Issued By</th>
          <th>Date Issued</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($certs)): ?>
          <tr class="empty-row"><td colspan="9">No certificate requests found.</td></tr>
        <?php else: foreach ($certs as $cert):
          $s = $cert['status'] ?? 'Pending';
          $cls = $s === 'Issued' ? 'badge-green' : ($s === 'Pending' ? 'badge-yellow' : 'badge-red');
          $icon = $s === 'Issued' ? '✅' : ($s === 'Pending' ? '⏳' : '🚫');
        ?>
        <tr>
          <td><strong><?= htmlspecialchars($cert['firstname'] . ' ' . $cert['lastname']) ?></strong></td>
          <td><span class="badge badge-blue"><?= htmlspecialchars($cert['student_id'] ?? '—') ?></span></td>
          <td style="font-size:.80rem;color:rgba(255,255,255,.55);"><?= htmlspecialchars($cert['course'] ?? '—') ?></td>
          <td><?= htmlspecialchars($cert['purpose'] ?? '—') ?></td>
          <td style="font-size:.80rem;color:rgba(255,255,255,.50);"><?= htmlspecialchars(date('M j, Y g:i A', strtotime($cert['created_at'] ?? 'now'))) ?></td>
          <td><span class="badge <?= $cls ?>"><?= $icon . ' ' . htmlspecialchars($s) ?></span></td>
          <td style="font-size:.80rem;color:rgba(255,255,255,.50);"><?= htmlspecialchars($cert['issued_by'] ?? '—') ?></td>
          <td style="font-size:.80rem;color:rgba(255,255,255,.50);"><?= !empty($cert['date_issued']) ? htmlspecialchars(date('M j, Y', strtotime($cert['date_issued']))) : '—' ?></td>
          <td>
            <?php if ($s === 'Pending'): ?>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
              <form method="POST" style="display:inline;">
                <input type="hidden" name="cert_id" value="<?= $cert['id'] ?>">
                <button type="submit" name="cert_action" value="issue" class="btn-sm btn-issue">📋 Issue</button>
              </form>
              <form method="POST" style="display:inline;" onsubmit="return confirm('Reject this request?');">
                <input type="hidden" name="cert_id" value="<?= $cert['id'] ?>">
                <button type="submit" name="cert_action" value="reject" class="btn-sm btn-reject">✖ Reject</button>
              </form>
            </div>
            <?php else: ?>
              <span style="font-size:.75rem;color:rgba(255,255,255,.30);">—</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</main>

<script>
function toggleSidebar(){document.getElementById('sidebar').classList.toggle('open');}
document.addEventListener('click',function(e){
  const s=document.getElementById('sidebar'),h=document.getElementById('hamburger');
  if(window.innerWidth<=900&&!s.contains(e.target)&&!h.contains(e.target))s.classList.remove('open');
});
function filterTable(){
  const v=document.getElementById('certSearch').value.toLowerCase();
  document.querySelectorAll('#certTable tbody tr').forEach(r=>{r.style.display=r.textContent.toLowerCase().includes(v)?'':'none';});
}
</script>
</body>
</html>