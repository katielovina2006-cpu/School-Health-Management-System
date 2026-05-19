<?php
session_start();
require 'db.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
if (($_SESSION['role'] ?? 'student') !== 'admin') { header("Location: student_dashboard.php"); exit(); }
$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$admin = $stmt->fetch();
$fullname = trim(($admin['first_name'] ?? '') . ' ' . ($admin['last_name'] ?? ''));
$initial  = strtoupper(substr($fullname, 0, 1));

$pdo->exec("CREATE TABLE IF NOT EXISTS announcements (id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255) NOT NULL, body TEXT NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");

/* ── AJAX endpoint ── */
if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $title = trim($_POST['title'] ?? '');
        $body  = trim($_POST['body']  ?? '');
        if ($title === '' || $body === '') {
            echo json_encode(['ok'=>false,'msg'=>'Title and message are both required.']);
        } else {
            $s = $pdo->prepare("INSERT INTO announcements (title,body) VALUES (?,?)");
            $s->execute([$title,$body]);
            $id = $pdo->lastInsertId();
            $row = $pdo->prepare("SELECT * FROM announcements WHERE id=?");
            $row->execute([$id]);
            $ann = $row->fetch(PDO::FETCH_ASSOC);
            echo json_encode(['ok'=>true,'msg'=>'Announcement posted successfully!','ann'=>$ann]);
        }
        exit;
    }

    if ($action === 'edit') {
        $id    = (int)($_POST['ann_id'] ?? 0);
        $title = trim($_POST['title']   ?? '');
        $body  = trim($_POST['body']    ?? '');
        if ($id<=0 || $title==='' || $body==='') {
            echo json_encode(['ok'=>false,'msg'=>'Title and message are both required.']);
        } else {
            $pdo->prepare("UPDATE announcements SET title=?,body=? WHERE id=?")->execute([$title,$body,$id]);
            echo json_encode(['ok'=>true,'msg'=>'Announcement updated successfully!','id'=>$id,'title'=>$title,'body'=>$body]);
        }
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['ann_id'] ?? 0);
        if ($id>0) { $pdo->prepare("DELETE FROM announcements WHERE id=?")->execute([$id]); }
        echo json_encode(['ok'=>true,'msg'=>'Announcement deleted.','id'=>$id]);
        exit;
    }

    echo json_encode(['ok'=>false,'msg'=>'Unknown action.']);
    exit;
}

/* ── Normal page load: fetch all announcements ── */
$stmt = $pdo->prepare("SELECT * FROM announcements ORDER BY created_at DESC");
$stmt->execute();
$announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Announcements – HealthTrack Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--navy:#020c1b;--card:rgba(4,18,46,0.75);--sky:#38bdf8;--blue:#3b82f6;--indigo:#6366f1;}
html,body{height:100%;}
body{font-family:'DM Sans',sans-serif;background:var(--navy);color:#fff;min-height:100vh;display:flex;}

/* ── ANIMATED BACKGROUND ── */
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

.sidebar{width:240px;min-height:100vh;background:rgba(4,15,44,0.85);border-right:1px solid rgba(56,189,248,.15);display:flex;flex-direction:column;padding:28px 0;position:fixed;top:0;left:0;bottom:0;z-index:200;backdrop-filter:blur(16px);}
.sidebar-logo{text-align:center;padding:0 20px 28px;border-bottom:1px solid rgba(56,189,248,.12);}
.sidebar-logo h2{font-family:'Playfair Display',serif;font-size:1.2rem;color:#fff;}
.sidebar-logo p{font-size:.70rem;letter-spacing:.12em;text-transform:uppercase;color:rgba(255,255,255,.45);margin-top:4px;}
.avatar{width:52px;height:52px;border-radius:50%;background:linear-gradient(135deg,#7c3aed,#6366f1);display:flex;align-items:center;justify-content:center;font-size:1.3rem;font-weight:700;color:#fff;margin:20px auto 10px;box-shadow:0 0 0 3px rgba(99,102,241,.30);}
.sidebar-name{text-align:center;font-size:.85rem;font-weight:600;color:#e2e8f0;padding:0 16px;}
.sidebar-role{text-align:center;font-size:.70rem;color:rgba(167,139,250,.85);letter-spacing:.10em;text-transform:uppercase;margin-top:3px;}
nav{margin-top:28px;flex:1;}
nav a{display:flex;align-items:center;gap:10px;padding:11px 24px;font-size:.88rem;color:rgba(255,255,255,.55);text-decoration:none;transition:all .2s;border-left:3px solid transparent;}
nav a:hover,nav a.active{color:#fff;background:rgba(99,102,241,.10);border-left-color:#6366f1;}
.sidebar-footer{padding:20px 24px 0;border-top:1px solid rgba(56,189,248,.10);margin-top:auto;}
.logout-btn{display:block;width:100%;padding:10px;background:rgba(220,50,50,.15);border:1px solid rgba(255,100,100,.25);color:#fca5a5;border-radius:9px;font-size:.85rem;text-align:center;text-decoration:none;}
.logout-btn:hover{background:rgba(220,50,50,.28);}

.main{margin-left:240px;flex:1;padding:36px 32px;min-height:100vh;position:relative;z-index:10;}
.topbar{display:flex;align-items:center;justify-content:space-between;margin-bottom:32px;}
.topbar h1{font-family:'Playfair Display',serif;font-size:1.6rem;color:#fff;}
.admin-tag{background:rgba(99,102,241,.2);border:1px solid rgba(99,102,241,.4);color:#a5b4fc;border-radius:20px;padding:4px 14px;font-size:.75rem;font-weight:600;letter-spacing:.08em;}

/* Toast */
#toast{position:fixed;top:24px;right:28px;z-index:9999;display:flex;flex-direction:column;gap:10px;pointer-events:none;}
.toast-item{padding:13px 20px;border-radius:11px;font-size:.88rem;font-weight:500;opacity:0;transform:translateX(60px);transition:all .32s cubic-bezier(.34,1.56,.64,1);pointer-events:none;max-width:320px;}
.toast-item.show{opacity:1;transform:translateX(0);}
.toast-success{background:rgba(34,197,94,.18);border:1px solid rgba(34,197,94,.35);color:#86efac;box-shadow:0 4px 18px rgba(34,197,94,.12);}
.toast-error{background:rgba(220,50,50,.18);border:1px solid rgba(255,100,100,.35);color:#fca5a5;box-shadow:0 4px 18px rgba(220,50,50,.12);}

.post-card{background:rgba(10,20,60,0.80);border:1px solid rgba(99,102,241,.35);border-radius:16px;padding:28px 28px 24px;margin-bottom:28px;position:relative;overflow:hidden;isolation:isolate;box-shadow:0 0 32px rgba(99,102,241,.12);backdrop-filter:blur(16px);}
.post-card::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,#6366f1,#38bdf8,#6366f1);pointer-events:none;z-index:0;}
.post-card-title{font-family:'Playfair Display',serif;font-size:1.08rem;color:#c7d2fe;margin-bottom:20px;display:flex;align-items:center;gap:8px;position:relative;z-index:1;}
.card{background:rgba(4,15,44,0.75);border:1px solid rgba(56,189,248,.18);border-radius:14px;padding:24px;margin-bottom:24px;position:relative;overflow:hidden;isolation:isolate;backdrop-filter:blur(14px);}
.card::before{content:'';position:absolute;top:0;left:0;right:0;height:1px;background:linear-gradient(90deg,transparent,rgba(99,102,241,.6),rgba(56,189,248,.4),transparent);pointer-events:none;z-index:0;}
.card-title{font-family:'Playfair Display',serif;font-size:1.05rem;color:#fff;margin-bottom:20px;display:flex;align-items:center;gap:8px;position:relative;z-index:1;}
.card-title::after{content:'';flex:1;height:1px;background:linear-gradient(90deg,rgba(99,102,241,.3),transparent);pointer-events:none;}
.card-title span{font-size:.88rem;font-weight:400;color:rgba(255,255,255,.4);}
.form-group{margin-bottom:16px;position:relative;z-index:1;}
.form-group label{display:block;font-size:.75rem;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:rgba(199,210,254,.65);margin-bottom:7px;}
.form-control{width:100%;padding:11px 15px;background:rgba(99,102,241,.08);border:1px solid rgba(99,102,241,.30);border-radius:10px;color:#fff;font-family:'DM Sans',sans-serif;font-size:.90rem;outline:none;transition:border-color .2s,background .2s;position:relative;z-index:2;}
.form-control::placeholder{color:rgba(255,255,255,.25);}
.form-control:focus{border-color:#6366f1;background:rgba(99,102,241,.13);box-shadow:0 0 0 3px rgba(99,102,241,.15);}
textarea.form-control{resize:vertical;min-height:120px;}
.btn{display:inline-flex;align-items:center;gap:7px;padding:10px 24px;border:none;border-radius:10px;font-family:'DM Sans',sans-serif;font-size:.88rem;font-weight:600;cursor:pointer;transition:all .2s;position:relative;z-index:2;}
.btn:disabled{opacity:.55;cursor:not-allowed;}
.btn-primary{background:linear-gradient(135deg,#6366f1,#4f52d6);color:#fff;box-shadow:0 4px 14px rgba(99,102,241,.30);}
.btn-primary:hover:not(:disabled){background:linear-gradient(135deg,#4f52d6,#3b3ec0);transform:translateY(-1px);}
.btn-danger{background:rgba(220,50,50,.2);color:#fca5a5;border:1px solid rgba(255,100,100,.25);}
.btn-danger:hover:not(:disabled){background:rgba(220,50,50,.40);}
.btn-edit{background:rgba(56,189,248,.15);color:#7dd3fc;border:1px solid rgba(56,189,248,.28);}
.btn-edit:hover:not(:disabled){background:rgba(56,189,248,.30);}
.ann-list{display:flex;flex-direction:column;gap:14px;position:relative;z-index:1;}
.ann-item{background:rgba(255,255,255,.04);border:1px solid rgba(99,102,241,.18);border-radius:11px;padding:18px 20px;display:flex;align-items:flex-start;justify-content:space-between;gap:16px;transition:background .15s,opacity .3s,transform .3s;}
.ann-item:hover{background:rgba(99,102,241,.07);}
.ann-item.removing{opacity:0;transform:translateX(30px);}
.ann-body{flex:1;min-width:0;}
.ann-title{font-size:.98rem;font-weight:600;color:#e2e8f0;margin-bottom:6px;}
.ann-text{font-size:.85rem;color:rgba(255,255,255,.55);line-height:1.55;}
.ann-meta{font-size:.72rem;color:rgba(255,255,255,.30);margin-top:8px;}
.ann-actions{flex-shrink:0;display:flex;gap:8px;align-items:center;position:relative;z-index:2;}
.empty-state{text-align:center;padding:48px 20px;color:rgba(255,255,255,.25);font-style:italic;font-size:.90rem;}
/* Modal */
.modal-overlay{display:none;position:fixed;inset:0;z-index:1000;background:rgba(2,8,22,.75);backdrop-filter:blur(6px);align-items:center;justify-content:center;}
.modal-overlay.open{display:flex;}
.modal{background:rgba(10,20,60,0.95);border:1px solid rgba(99,102,241,.45);border-radius:18px;padding:32px 30px 28px;width:100%;max-width:520px;position:relative;box-shadow:0 0 48px rgba(99,102,241,.22);animation:modalIn .22s ease;}
@keyframes modalIn{from{transform:translateY(24px);opacity:0}to{transform:translateY(0);opacity:1}}
.modal::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,#6366f1,#38bdf8,#6366f1);border-radius:18px 18px 0 0;pointer-events:none;}
.modal-title{font-family:'Playfair Display',serif;font-size:1.10rem;color:#c7d2fe;margin-bottom:22px;display:flex;align-items:center;gap:8px;}
.modal-close{position:absolute;top:16px;right:18px;background:none;border:none;color:rgba(255,255,255,.40);font-size:1.3rem;cursor:pointer;line-height:1;transition:color .15s;}
.modal-close:hover{color:#fff;}
.modal-actions{display:flex;gap:10px;margin-top:6px;}
/* entry animation */
@keyframes annIn{from{opacity:0;transform:translateY(-14px)}to{opacity:1;transform:translateY(0)}}
.ann-item.new-in{animation:annIn .38s cubic-bezier(.34,1.56,.64,1) both;}
</style></head><body>

<!-- BG LAYERS -->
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

<!-- Toast container -->
<div id="toast"></div>

<aside class="sidebar">
  <div class="sidebar-logo"><h2>HealthTrack</h2><p>ICAS Admin Panel</p></div>
  <div class="avatar"><?= $initial ?></div>
  <div class="sidebar-name"><?= htmlspecialchars($fullname) ?></div>
  <div class="sidebar-role">Administrator</div>
  <nav>
    <a href="admin_dashboard.php">🏠 Dashboard</a>
    <a href="admin_health.php">🩺 Health Records</a>
    <a href="admin_vaccinations.php">💉 Vaccinations</a>
    <a href="admin_appointments.php">📅 Appointments</a>
    <a href="admin_announcements.php" class="active">📢 Announcements</a>
  </nav>
  <div class="sidebar-footer"><a href="logout.php" class="logout-btn">🚪 Logout</a></div>
</aside>

<main class="main">
  <div class="topbar"><h1>📢 Announcements</h1><span class="admin-tag">ADMINISTRATOR</span></div>

  <!-- Post Form -->
  <div class="post-card">
    <div class="post-card-title">📝 Post New Announcement</div>
    <div class="form-group">
      <label for="newTitle">Title</label>
      <input type="text" id="newTitle" class="form-control" placeholder="e.g. Vaccination Drive – April 10">
    </div>
    <div class="form-group">
      <label for="newBody">Message</label>
      <textarea id="newBody" class="form-control" placeholder="Write your announcement here..."></textarea>
    </div>
    <button class="btn btn-primary" id="btnPost">📢 Post Announcement</button>
  </div>

  <!-- List -->
  <div class="card">
    <div class="card-title">📋 All Announcements <span id="annCount">(<?= count($announcements) ?>)</span></div>
    <div class="ann-list" id="annList">
      <?php if (empty($announcements)): ?>
        <div class="empty-state" id="emptyState">No announcements yet. Post one above!</div>
      <?php else: ?>
        <?php foreach ($announcements as $ann): ?>
        <div class="ann-item" data-id="<?= $ann['id'] ?>">
          <div class="ann-body">
            <div class="ann-title"><?= htmlspecialchars($ann['title']) ?></div>
            <div class="ann-text"><?= nl2br(htmlspecialchars($ann['body'])) ?></div>
            <div class="ann-meta">Posted: <?= date('M d, Y – g:i A', strtotime($ann['created_at'])) ?></div>
          </div>
          <div class="ann-actions">
            <button class="btn btn-edit" onclick="openEdit(<?= $ann['id'] ?>,<?= htmlspecialchars(json_encode($ann['title'])) ?>,<?= htmlspecialchars(json_encode($ann['body'])) ?>)">✏️ Edit</button>
            <button class="btn btn-danger" onclick="doDelete(<?= $ann['id'] ?>, this)">🗑 Delete</button>
          </div>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</main>

<!-- Edit Modal -->
<div class="modal-overlay" id="editModal">
  <div class="modal">
    <button class="modal-close" onclick="closeEdit()">✕</button>
    <div class="modal-title">✏️ Edit Announcement</div>
    <input type="hidden" id="editId">
    <div class="form-group">
      <label for="editTitle">Title</label>
      <input type="text" id="editTitle" class="form-control" placeholder="Announcement title">
    </div>
    <div class="form-group">
      <label for="editBody">Message</label>
      <textarea id="editBody" class="form-control" placeholder="Announcement message..."></textarea>
    </div>
    <div class="modal-actions">
      <button class="btn btn-primary" id="btnSaveEdit">💾 Save Changes</button>
      <button class="btn btn-danger" onclick="closeEdit()">Cancel</button>
    </div>
  </div>
</div>

<script>
/* ── Helpers ── */
function escHtml(s){return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
function nlBr(s){return escHtml(s).replace(/\n/g,'<br>');}
function fmtDate(iso){
  var d=new Date(iso.replace(' ','T'));
  return d.toLocaleDateString('en-US',{month:'short',day:'2-digit',year:'numeric'})+' – '+d.toLocaleTimeString('en-US',{hour:'numeric',minute:'2-digit'});
}
function showToast(msg,type){
  var t=document.getElementById('toast');
  var el=document.createElement('div');
  el.className='toast-item toast-'+(type||'success');
  el.textContent=(type==='error'?'⚠️ ':'✅ ')+msg;
  t.appendChild(el);
  requestAnimationFrame(function(){requestAnimationFrame(function(){el.classList.add('show');});});
  setTimeout(function(){el.classList.remove('show');setTimeout(function(){el.remove();},400);},3200);
}
function updateCount(){
  var items=document.querySelectorAll('#annList .ann-item');
  document.getElementById('annCount').textContent='('+items.length+')';
  var empty=document.getElementById('emptyState');
  if(items.length===0){
    if(!empty){var e=document.createElement('div');e.className='empty-state';e.id='emptyState';e.textContent='No announcements yet. Post one above!';document.getElementById('annList').appendChild(e);}
  } else {
    if(empty) empty.remove();
  }
}
async function ajaxPost(data){
  var fd=new FormData();
  for(var k in data) fd.append(k,data[k]);
  var r=await fetch('admin_announcements.php',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  return r.json();
}

/* ── POST ── */
document.getElementById('btnPost').addEventListener('click',async function(){
  var btn=this;
  var title=document.getElementById('newTitle').value.trim();
  var body=document.getElementById('newBody').value.trim();
  if(!title||!body){showToast('Title and message are both required.','error');return;}
  btn.disabled=true;btn.textContent='Posting…';
  var res=await ajaxPost({action:'add',title,body});
  btn.disabled=false;btn.innerHTML='📢 Post Announcement';
  if(!res.ok){showToast(res.msg,'error');return;}
  showToast(res.msg,'success');
  document.getElementById('newTitle').value='';
  document.getElementById('newBody').value='';
  /* prepend to list */
  var ann=res.ann;
  var empty=document.getElementById('emptyState');
  if(empty) empty.remove();
  var list=document.getElementById('annList');
  var div=document.createElement('div');
  div.className='ann-item new-in';
  div.dataset.id=ann.id;
  div.innerHTML=
    '<div class="ann-body">'+
      '<div class="ann-title">'+escHtml(ann.title)+'</div>'+
      '<div class="ann-text">'+nlBr(ann.body)+'</div>'+
      '<div class="ann-meta">Posted: '+fmtDate(ann.created_at)+'</div>'+
    '</div>'+
    '<div class="ann-actions">'+
      '<button class="btn btn-edit" onclick="openEdit('+ann.id+','+JSON.stringify(ann.title)+','+JSON.stringify(ann.body)+')">✏️ Edit</button>'+
      '<button class="btn btn-danger" onclick="doDelete('+ann.id+', this)">🗑 Delete</button>'+
    '</div>';
  list.insertBefore(div,list.firstChild);
  updateCount();
});

/* ── DELETE ── */
async function doDelete(id,btn){
  if(!confirm('Delete this announcement?')) return;
  btn.disabled=true;
  var res=await ajaxPost({action:'delete',ann_id:id});
  if(!res.ok){showToast(res.msg,'error');btn.disabled=false;return;}
  showToast(res.msg,'success');
  var item=document.querySelector('.ann-item[data-id="'+id+'"]');
  if(item){
    item.classList.add('removing');
    setTimeout(function(){item.remove();updateCount();},320);
  }
}

/* ── EDIT MODAL ── */
function openEdit(id,title,body){
  document.getElementById('editId').value=id;
  document.getElementById('editTitle').value=title;
  document.getElementById('editBody').value=body;
  document.getElementById('editModal').classList.add('open');
}
function closeEdit(){document.getElementById('editModal').classList.remove('open');}
document.getElementById('editModal').addEventListener('click',function(e){if(e.target===this)closeEdit();});
document.getElementById('btnSaveEdit').addEventListener('click',async function(){
  var btn=this;
  var id=document.getElementById('editId').value;
  var title=document.getElementById('editTitle').value.trim();
  var body=document.getElementById('editBody').value.trim();
  if(!title||!body){showToast('Title and message are both required.','error');return;}
  btn.disabled=true;btn.textContent='Saving…';
  var res=await ajaxPost({action:'edit',ann_id:id,title,body});
  btn.disabled=false;btn.innerHTML='💾 Save Changes';
  if(!res.ok){showToast(res.msg,'error');return;}
  showToast(res.msg,'success');
  closeEdit();
  /* update DOM in-place */
  var item=document.querySelector('.ann-item[data-id="'+id+'"]');
  if(item){
    item.querySelector('.ann-title').textContent=res.title;
    item.querySelector('.ann-text').innerHTML=nlBr(res.body);
    /* update onclick with new values */
    item.querySelector('.btn-edit').setAttribute('onclick','openEdit('+res.id+','+JSON.stringify(res.title)+','+JSON.stringify(res.body)+')');
    item.querySelector('.btn-danger').setAttribute('onclick','doDelete('+res.id+', this)');
    item.classList.add('new-in');
    setTimeout(function(){item.classList.remove('new-in');},400);
  }
});
</script>

<script>(function(){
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
function drawNet(dt){x2.save();net.forEach(function(p){p.x+=p.vx;p.y+=p.vy;if(p.x<0)p.x=W;if(p.x>W)p.x=0;if(p.y<0)p.y=H;if(p.y>H)p.y=0;p.ph+=dt*p.sp;});var maxD=168;for(var i=0;i<net.length;i++)for(var j=i+1;j<net.length;j++){var dx=net[i].x-net[j].x,dy=net[i].y-net[j].y,d=Math.sqrt(dx*dx+dy*dy);if(d<maxD){var a=(1-d/maxD)*.22;x2.beginPath();x2.moveTo(net[i].x,net[i].y);x2.lineTo(net[j].x,net[j].y);x2.strokeStyle=hexToRgba(net[i].col,a);x2.lineWidth=.55;x2.stroke();}}net.forEach(function(p){var g=(Math.sin(p.ph)+1)*.5,a=.30+g*.58;x2.beginPath();x2.arc(p.x,p.y,p.r+g*1.4,0,Math.PI*2);x2.fillStyle=hexToRgba(p.col,a);x2.shadowColor=p.col;x2.shadowBlur=9;x2.fill();x2.shadowBlur=0;});x2.restore();}
var vessels=[];
function buildVessels(){vessels=[];function branch(x,y,angle,len,depth){if(depth<0||len<8)return;var ex=x+Math.cos(angle)*len,ey=y+Math.sin(angle)*len,cp1x=x+Math.cos(angle-.25)*len*.5,cp1y=y+Math.sin(angle-.25)*len*.5;vessels.push({x1:x,y1:y,x2:ex,y2:ey,cp1x,cp1y,a:.10+depth*.09,w:.4+depth*.5,phase:Math.random()*Math.PI*2});branch(ex,ey,angle-.38,len*.68,depth-1);branch(ex,ey,angle+.35,len*.62,depth-1);if(depth>2)branch(ex,ey,angle+.08,len*.55,depth-2);}branch(W*.02,H*.3,-.18,H*.18,5);branch(W*.02,H*.6,.22,H*.16,4);branch(W*.02,H*.8,-.10,H*.12,4);}
function drawVessels(){x2.save();vessels.forEach(function(v){var pulse=.7+.3*Math.sin(T*1.8+v.phase);x2.beginPath();x2.moveTo(v.x1,v.y1);x2.quadraticCurveTo(v.cp1x,v.cp1y,v.x2,v.y2);x2.strokeStyle='rgba(56,189,248,'+(v.a*pulse)+')';x2.lineWidth=v.w;x2.stroke();var frac=((T*.3+v.phase)%1),tx=v.x1+(v.x2-v.x1)*frac,ty=v.y1+(v.y2-v.y1)*frac;x2.beginPath();x2.arc(tx,ty,2.2,0,Math.PI*2);x2.fillStyle='rgba(96,165,250,'+(v.a*2.2)+')';x2.fill();});x2.restore();}
function drawDNA(){var hx=W*.88,ht=H*.04,hl=H*.92,amp=30,steps=110,ph=T*.95;x2.save();var p1=null,p2=null;for(var i=0;i<=steps;i++){var fr=i/steps,y=ht+fr*hl,a1=fr*Math.PI*9+ph,a2=a1+Math.PI,x1v=hx+Math.sin(a1)*amp,x2v=hx+Math.sin(a2)*amp,d1=(Math.sin(a1)+1)*.5,d2=(Math.sin(a2)+1)*.5;if(p1){x2.beginPath();x2.moveTo(p1.x,p1.y);x2.lineTo(x1v,y);x2.strokeStyle='rgba(56,189,248,'+(.16+d1*.55)+')';x2.lineWidth=1.7;x2.stroke();}if(p2){x2.beginPath();x2.moveTo(p2.x,p2.y);x2.lineTo(x2v,y);x2.strokeStyle='rgba(99,102,241,'+(.16+d2*.55)+')';x2.lineWidth=1.7;x2.stroke();}if(i%10===0){x2.beginPath();x2.moveTo(x1v,y);x2.lineTo(x2v,y);x2.strokeStyle='rgba(34,211,238,'+(Math.min(d1,d2)*.55)+')';x2.lineWidth=.9;x2.stroke();x2.beginPath();x2.arc(x1v,y,2.3,0,Math.PI*2);x2.fillStyle='rgba(56,189,248,'+(d1*.8+.14)+')';x2.fill();x2.beginPath();x2.arc(x2v,y,2.3,0,Math.PI*2);x2.fillStyle='rgba(99,102,241,'+(d2*.8+.14)+')';x2.fill();}p1={x:x1v,y};p2={x:x2v,y};}x2.restore();}
var ecgR=[{yF:.20,amp:82,spd:.32,off:0.00,a:.72,w:2.1,col:'rgba(56,189,248,',core:'rgba(186,230,253,'},{yF:.52,amp:60,spd:.24,off:0.35,a:.48,w:1.6,col:'rgba(99,102,241,',core:'rgba(199,210,254,'},{yF:.80,amp:44,spd:.18,off:0.68,a:.30,w:1.2,col:'rgba(34,211,238,',core:'rgba(165,243,252,'}];
function ecg(p){p=((p%1)+1)%1;if(p<.10)return 0;if(p<.17)return Math.sin((p-.10)/.07*Math.PI)*.14;if(p<.28)return 0;if(p<.305)return-.09;if(p<.340)return 1.0;if(p<.368)return-.43;if(p<.400)return 0;if(p<.510)return Math.sin((p-.400)/.11*Math.PI)*.25;return 0;}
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
</body></html>