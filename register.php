<?php
// ── Security Headers ──────────────────────────────────────────────────────────
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self' 'unsafe-inline'; img-src 'self' data:;");

session_start();
include 'db.php';

$error = "";

// ── CSRF Token Generation ─────────────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// ── Rate Limiting (5 attempts per IP per 15 minutes) ─────────────────────────
$ip         = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$rl_key     = 'reg_attempts_' . md5($ip);
$rl_window  = 900;  // 15 minutes
$rl_limit   = 5;

if (!isset($_SESSION[$rl_key])) {
    $_SESSION[$rl_key] = ['count' => 0, 'start' => time()];
}
if ((time() - $_SESSION[$rl_key]['start']) > $rl_window) {
    $_SESSION[$rl_key] = ['count' => 0, 'start' => time()];
}

// ── POST Handler ──────────────────────────────────────────────────────────────
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // CSRF check
    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($csrf_token, $_POST['csrf_token'])
    ) {
        http_response_code(403);
        die("Invalid request.");
    }

    // Rate limit check
    if ($_SESSION[$rl_key]['count'] >= $rl_limit) {
        $error = "Too many registration attempts. Please try again later.";
    } else {
        $_SESSION[$rl_key]['count']++;

        // ── Sanitize & validate inputs ────────────────────────────────────────
        $first_name = strip_tags(trim($_POST['first_name'] ?? ''));
        $last_name  = strip_tags(trim($_POST['last_name']  ?? ''));
        $course     = strip_tags(trim($_POST['course']     ?? ''));
        $email      = trim($_POST['email']    ?? '');
        $username   = trim($_POST['username'] ?? '');
        $password   = $_POST['password']         ?? '';
        $confirm    = $_POST['confirm_password'] ?? '';

        // Length limits
        if (
            strlen($first_name) > 50 || strlen($last_name) > 50 ||
            strlen($username)   > 30 || strlen($email)     > 100
        ) {
            $error = "One or more fields exceed the maximum allowed length.";
        }
        // Required fields
        elseif (empty($first_name) || empty($last_name) || empty($username) || empty($password)) {
            $error = "First name, last name, username, and password are required.";
        }
        // Username: alphanumeric + underscore only
        elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
            $error = "Username must be 3–30 characters and contain only letters, numbers, or underscores.";
        }
        // Email format
        elseif (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        }
        // Password match
        elseif ($password !== $confirm) {
            $error = "Passwords do not match.";
        }
        // Password minimum length only — no complexity required
        elseif (strlen($password) < 6) {
            $error = "Password must be at least 6 characters.";
        }
        // Course whitelist
        elseif (!empty($course) && !in_array($course, ['BSIT', 'BSIS'], true)) {
            $error = "Invalid course selection.";
        }
        else {
            // ── Duplicate checks (combine to avoid user enumeration) ──────────
            $check = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
            $check->execute([$username]);
            $usernameTaken = (bool)$check->fetch();

            $emailTaken = false;
            if (!empty($email)) {
                $checkEmail = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                $checkEmail->execute([$email]);
                $emailTaken = (bool)$checkEmail->fetch();
            }

            if ($usernameTaken || $emailTaken) {
                // Generic message — don't reveal which one specifically
                $error = "That username or email is already registered. Please try another.";
            } else {
                // ── Insert new user ───────────────────────────────────────────
                $hashed = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                $stmt   = $pdo->prepare(
                    "INSERT INTO users (first_name, last_name, course, email, username, password, role)
                    VALUES (?, ?, ?, ?, ?, ?, 'student')"
                );
                $stmt->execute([
                    $first_name,
                    $last_name,
                    $course ?: null,
                    $email  ?: null,
                    $username,
                    $hashed,
                ]);

                // Regenerate session ID to prevent fixation
                session_regenerate_id(true);

                // Reset rate-limit counter on success
                $_SESSION[$rl_key] = ['count' => 0, 'start' => time()];

                $_SESSION['register_success'] = "Account created successfully! You can now log in.";
                header("Location: login.php");
                exit();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register – Inabanga College</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;1,400&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}

:root{
  --sky:#38bdf8;
  --blue:#3b82f6;
  --indigo:#6366f1;
  --cyan:#22d3ee;
  --navy:#020c1b;
  --card:rgba(4,18,46,0.65);
}

html, body{
  font-family:'DM Sans',sans-serif;
  min-height:100vh;
  width:100%;
  background:var(--navy);
  overflow-x:hidden;
}

body{
  display:flex;
  justify-content:center;
  align-items:center;
  min-height:100vh;
  padding:40px 16px;
}

#c1,#c2,#c3{
  position:fixed;inset:0;
  width:100%;height:100%;
  pointer-events:none;
}
#c1{z-index:0}
#c2{z-index:1}
#c3{z-index:2}

.hex{
  position:fixed;inset:0;z-index:3;pointer-events:none;
  background-image:
    repeating-linear-gradient(60deg,rgba(56,189,248,.030) 0,rgba(56,189,248,.030) 1px,transparent 0,transparent 50%),
    repeating-linear-gradient(120deg,rgba(56,189,248,.030) 0,rgba(56,189,248,.030) 1px,transparent 0,transparent 50%),
    repeating-linear-gradient(0deg,rgba(56,189,248,.012) 0,rgba(56,189,248,.012) 1px,transparent 0,transparent 50%);
  background-size:44px 76px;
  animation:hexDrift 50s linear infinite;
}
@keyframes hexDrift{to{background-position:44px 76px}}

.ab{position:fixed;border-radius:50%;filter:blur(90px);pointer-events:none;animation:abDrift ease-in-out infinite alternate;}
.ab1{width:65vw;height:65vw;top:-22vw;left:-18vw;background:radial-gradient(circle,rgba(59,130,246,.22) 0%,transparent 70%);animation-duration:26s;z-index:0}
.ab2{width:55vw;height:55vw;bottom:-20vw;right:-14vw;background:radial-gradient(circle,rgba(99,102,241,.20) 0%,transparent 70%);animation-duration:32s;animation-direction:alternate-reverse;z-index:0}
.ab3{width:40vw;height:40vw;top:30%;left:42%;background:radial-gradient(circle,rgba(34,211,238,.14) 0%,transparent 70%);animation-duration:20s;z-index:0}
.ab4{width:28vw;height:28vw;top:60%;left:5%;background:radial-gradient(circle,rgba(56,189,248,.12) 0%,transparent 70%);animation-duration:16s;z-index:0}
@keyframes abDrift{
  0%{transform:translate(0,0) scale(1)}
  50%{transform:translate(5vw,6vw) scale(1.12)}
  100%{transform:translate(-4vw,2vw) scale(0.90)}
}

.son{position:fixed;z-index:3;pointer-events:none;border-radius:50%;transform:translate(-50%,-50%);animation:sonPulse ease-out infinite;}
.s1{width:140px;height:140px;top:20%;left:14%;animation-duration:5.5s;animation-delay:0s;border:1.5px solid rgba(56,189,248,.35)}
.s2{width:90px;height:90px;top:20%;left:14%;animation-duration:5.5s;animation-delay:1.8s;border:1.5px solid rgba(56,189,248,.22)}
.s3{width:120px;height:120px;top:78%;left:86%;animation-duration:6.0s;animation-delay:0.9s;border:1.5px solid rgba(99,102,241,.30)}
.s4{width:75px;height:75px;top:78%;left:86%;animation-duration:6.0s;animation-delay:2.7s;border:1.5px solid rgba(99,102,241,.18)}
.s5{width:150px;height:150px;top:48%;left:96%;animation-duration:7.0s;animation-delay:1.5s;border:1.5px solid rgba(34,211,238,.25)}
.s6{width:95px;height:95px;top:48%;left:96%;animation-duration:7.0s;animation-delay:3.5s;border:1.5px solid rgba(34,211,238,.15)}
@keyframes sonPulse{
  0%{transform:translate(-50%,-50%) scale(.12);opacity:1}
  100%{transform:translate(-50%,-50%) scale(3.2);opacity:0}
}

.cw{position:fixed;inset:0;z-index:3;pointer-events:none;overflow:hidden}
.mc{position:absolute;opacity:0;animation:mcRise linear infinite}
.mc::before,.mc::after{content:'';position:absolute;background:rgba(56,189,248,.42);border-radius:1.5px}
.mc:nth-child(odd)::before{width:5px;height:16px;left:5.5px;top:0}
.mc:nth-child(odd)::after{width:16px;height:5px;left:0;top:5.5px}
.mc:nth-child(even)::before{width:4px;height:12px;left:4px;top:0}
.mc:nth-child(even)::after{width:12px;height:4px;left:0;top:4px}
@keyframes mcRise{
  0%{transform:translateY(108vh) rotate(0deg);opacity:0}
  7%{opacity:.9}
  90%{opacity:.4}
  100%{transform:translateY(-70px) rotate(200deg);opacity:0}
}
.mc:nth-child(1){left:4%;animation-duration:22s;animation-delay:0s}
.mc:nth-child(2){left:12%;animation-duration:29s;animation-delay:5s}
.mc:nth-child(3){left:20%;animation-duration:19s;animation-delay:11s}
.mc:nth-child(4){left:30%;animation-duration:33s;animation-delay:2s}
.mc:nth-child(5){left:40%;animation-duration:24s;animation-delay:16s}
.mc:nth-child(6){left:50%;animation-duration:21s;animation-delay:8s}
.mc:nth-child(7){left:60%;animation-duration:27s;animation-delay:13s}
.mc:nth-child(8){left:70%;animation-duration:18s;animation-delay:3s}
.mc:nth-child(9){left:80%;animation-duration:31s;animation-delay:19s}
.mc:nth-child(10){left:90%;animation-duration:25s;animation-delay:7s}
.mc:nth-child(11){left:7%;animation-duration:28s;animation-delay:26s}
.mc:nth-child(12){left:55%;animation-duration:20s;animation-delay:14s}

.or{position:fixed;border-radius:50%;border:1px dashed;pointer-events:none;z-index:3;animation:orSpin linear infinite}
.or1{width:190px;height:190px;top:-55px;left:-55px;border-color:rgba(56,189,248,.16);animation-duration:28s}
.or2{width:120px;height:120px;top:-22px;left:-22px;border-color:rgba(99,102,241,.14);animation-duration:20s;animation-direction:reverse}
.or3{width:210px;height:210px;bottom:-65px;right:-65px;border-color:rgba(34,211,238,.13);animation-duration:34s}
.or4{width:135px;height:135px;bottom:-33px;right:-33px;border-color:rgba(56,189,248,.11);animation-duration:22s;animation-direction:reverse}
@keyframes orSpin{to{transform:rotate(360deg)}}

.vig{
  position:fixed;inset:0;z-index:4;pointer-events:none;
  background:
    radial-gradient(ellipse 78% 72% at 50% 50%,transparent 28%,rgba(2,8,22,.72) 100%),
    linear-gradient(180deg,rgba(2,10,28,.22) 0%,transparent 18%,transparent 82%,rgba(2,10,28,.24) 100%);
}

.wrapper{
  position:relative;
  z-index:10;
  display:flex;
  flex-direction:column;
  align-items:center;
  gap:18px;
  width:100%;
  max-width:420px;
  margin:0 auto;
  animation:fadeUp .85s cubic-bezier(.22,.68,0,1.2) both;
}
@keyframes fadeUp{
  from{opacity:0;transform:translateY(32px) scale(.97)}
  to{opacity:1;transform:translateY(0) scale(1)}
}

.school-badge{text-align:center;color:#fff;text-shadow:0 2px 20px rgba(0,0,0,.7)}
.school-badge h1{font-family:'Playfair Display',serif;font-size:1.4rem;letter-spacing:.04em;line-height:1.35;}
.school-badge p{font-size:.76rem;letter-spacing:.14em;text-transform:uppercase;opacity:.78;margin-top:5px;}
.divider{width:50px;height:2px;background:linear-gradient(90deg,transparent,#fff,transparent);margin:6px auto 2px;border-radius:2px;}

.form-box{
  background:var(--card);
  border:1px solid rgba(56,189,248,.28);
  backdrop-filter:blur(18px) saturate(1.5);
  -webkit-backdrop-filter:blur(18px) saturate(1.5);
  padding:36px 34px 32px;
  border-radius:18px;
  width:100%;
  box-shadow:0 8px 60px rgba(0,0,0,.60),0 0 0 1px rgba(56,189,248,.07),inset 0 1px 0 rgba(56,189,248,.18),inset 0 -1px 0 rgba(0,0,0,.22);
  position:relative;
  overflow:hidden;
}
.form-box::before{
  content:'';position:absolute;top:0;left:0;right:0;height:1px;
  background:linear-gradient(90deg,transparent 0%,rgba(56,189,248,.9) 28%,rgba(34,211,238,.9) 50%,rgba(99,102,241,.9) 72%,transparent 100%);
  background-size:200% 100%;
  animation:shimmer 4s linear infinite;
}
@keyframes shimmer{0%{background-position:200% 0}100%{background-position:-200% 0}}

.form-box h2{font-family:'Playfair Display',serif;font-size:1.5rem;color:#fff;text-align:center;margin-bottom:22px;letter-spacing:.02em;}

.row-2{display:grid;grid-template-columns:1fr 1fr;gap:12px;}

label{display:block;font-size:.72rem;font-weight:600;letter-spacing:.10em;text-transform:uppercase;color:rgba(255,255,255,.60);margin-bottom:6px;}

input, select{
  width:100%;padding:11px 14px;margin-bottom:16px;
  background:rgba(255,255,255,.07);
  border:1px solid rgba(56,189,248,.22);
  border-radius:9px;color:#fff;font-size:.93rem;
  font-family:'DM Sans',sans-serif;
  transition:border-color .2s,background .2s,box-shadow .2s;
  outline:none;
  appearance:none;
  -webkit-appearance:none;
}
input::placeholder{color:rgba(255,255,255,.28)}
select option{background:#020c1b;color:#fff;}
input:focus, select:focus{
  border-color:rgba(56,189,248,.65);
  background:rgba(56,189,248,.06);
  box-shadow:0 0 0 3px rgba(56,189,248,.12),0 0 14px rgba(56,189,248,.08);
}

.error{background:rgba(220,50,50,.18);border:1px solid rgba(255,100,100,.35);color:#ffb3b3;font-size:.82rem;padding:10px 14px;border-radius:9px;margin-bottom:16px;text-align:center;}

/* Password strength meter */
.pw-meter{margin:-10px 0 16px;height:4px;border-radius:2px;background:rgba(255,255,255,.10);overflow:hidden;}
.pw-meter-bar{height:100%;width:0%;border-radius:2px;transition:width .3s,background .3s;}
.pw-hint{font-size:.70rem;color:rgba(255,255,255,.38);margin-top:4px;margin-bottom:12px;}

button[type="submit"]{
  width:100%;padding:12px;
  background:linear-gradient(135deg,#1d4ed8 0%,#3b82f6 45%,#38bdf8 100%);
  background-size:200% 100%;
  color:#fff;border:none;border-radius:9px;
  font-size:.93rem;font-weight:600;font-family:'DM Sans',sans-serif;
  letter-spacing:.06em;cursor:pointer;
  transition:transform .15s,box-shadow .2s,background-position .4s;
  box-shadow:0 4px 24px rgba(59,130,246,.55);margin-top:2px;
}
button[type="submit"]:hover{transform:translateY(-2px);background-position:100% 0;box-shadow:0 10px 36px rgba(56,189,248,.65);}
button[type="submit"]:active{transform:translateY(0)}

.login-link{margin-top:18px;text-align:center;font-size:.82rem;color:rgba(255,255,255,.50);letter-spacing:.02em;}
.login-link a{color:#38bdf8;text-decoration:none;font-weight:600;transition:color .2s,text-shadow .2s;}
.login-link a:hover{color:#7dd3fc;text-shadow:0 0 10px rgba(56,189,248,.6);}
</style>
</head>
<body>

<!-- Ambient blobs -->
<div class="ab ab1"></div>
<div class="ab ab2"></div>
<div class="ab ab3"></div>
<div class="ab ab4"></div>

<!-- Canvas layers -->
<canvas id="c1"></canvas>
<canvas id="c2"></canvas>
<canvas id="c3"></canvas>

<!-- CSS overlays -->
<div class="hex"></div>
<div class="vig"></div>

<!-- Sonar rings -->
<div class="son s1"></div><div class="son s2"></div>
<div class="son s3"></div><div class="son s4"></div>
<div class="son s5"></div><div class="son s6"></div>

<!-- Medical crosses -->
<div class="cw">
  <div class="mc"></div><div class="mc"></div><div class="mc"></div>
  <div class="mc"></div><div class="mc"></div><div class="mc"></div>
  <div class="mc"></div><div class="mc"></div><div class="mc"></div>
  <div class="mc"></div><div class="mc"></div><div class="mc"></div>
</div>

<!-- Corner orbit rings -->
<div class="or or1"></div><div class="or or2"></div>
<div class="or or3"></div><div class="or or4"></div>

<!-- REGISTER FORM -->
<div class="wrapper">
  <div class="school-badge">
    <h1>Inabanga College<br>of Arts &amp; Sciences</h1>
    <div class="divider"></div>
    <p>Student Registration</p>
  </div>

  <div class="form-box">
    <h2>Create Account</h2>

    <?php if (!empty($error)): ?>
      <p class="error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <form method="POST" autocomplete="off" novalidate>
      <!-- CSRF Token -->
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

      <div class="row-2">
        <div>
          <label>First Name</label>
          <input type="text" name="first_name" placeholder="Juan" maxlength="50"
                value="<?php echo htmlspecialchars($_POST['first_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
        </div>
        <div>
          <label>Last Name</label>
          <input type="text" name="last_name" placeholder="dela Cruz" maxlength="50"
                value="<?php echo htmlspecialchars($_POST['last_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
        </div>
      </div>

      <label>Course</label>
      <select name="course">
        <option value="">-- Select Course --</option>
        <option value="BSIT" <?php echo (($_POST['course'] ?? '') === 'BSIT') ? 'selected' : ''; ?>>BSIT</option>
        <option value="BSIS" <?php echo (($_POST['course'] ?? '') === 'BSIS') ? 'selected' : ''; ?>>BSIS</option>
      </select>

      <label>Email</label>
      <input type="email" name="email" placeholder="juan@email.com" maxlength="100"
            value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

      <label>Username</label>
      <input type="text" name="username" placeholder="3–30 chars, letters/numbers/_" maxlength="30"
            pattern="[a-zA-Z0-9_]{3,30}"
            value="<?php echo htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>

      <label>Password</label>
      <input type="password" name="password" id="password" placeholder="At least 6 characters" required autocomplete="new-password">
      <div class="pw-meter"><div class="pw-meter-bar" id="pwBar"></div></div>
      <p class="pw-hint" id="pwHint">Must be at least 6 characters.</p>

      <label>Confirm Password</label>
      <input type="password" name="confirm_password" placeholder="Re-enter password" required autocomplete="new-password">

      <button type="submit">Register</button>
    </form>

    <p class="login-link">Already have an account? <a href="login.php">Log in here</a></p>
  </div>
</div>

<script>
// ── Password strength meter (client-side UX only, not a security control) ─────
(function () {
  var pw = document.getElementById('password');
  var bar = document.getElementById('pwBar');
  var hint = document.getElementById('pwHint');
  if (!pw) return;

  pw.addEventListener('input', function () {
    var v = pw.value, score = 0;
    if (v.length >= 6)  score++;
    if (v.length >= 10) score++;
    if (/[A-Z]/.test(v)) score++;
    if (/[0-9]/.test(v)) score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;

    var pct   = Math.min(score / 5 * 100, 100);
    var color = score <= 1 ? '#f87171' : score <= 2 ? '#fb923c' : score <= 3 ? '#facc15' : '#4ade80';
    var label = score <= 1 ? 'Weak' : score <= 2 ? 'Fair' : score <= 3 ? 'Good' : 'Strong';

    bar.style.width      = pct + '%';
    bar.style.background = color;
    // ── FIXED: hint now only requires 6+ characters, no complexity message ──
    hint.textContent     = v.length ? label : 'Must be at least 6 characters.';
    hint.style.color     = v.length ? color : 'rgba(255,255,255,.38)';
  });
})();
</script>

<script>
(function(){
var c1=document.getElementById('c1'),x1=c1.getContext('2d');
var c2=document.getElementById('c2'),x2=c2.getContext('2d');
var c3=document.getElementById('c3'),x3=c3.getContext('2d');
var W,H,T=0,lastT=performance.now();

function resize(){
  W=c1.width=c2.width=c3.width=innerWidth;
  H=c1.height=c2.height=c3.height=innerHeight;
  buildNet();buildVessels();
}
window.addEventListener('resize',resize);

var auroras=[
  {x:.15,y:.18,r:.48,ph:0.0,sp:.00016,col:'rgba(59,130,246,'},
  {x:.78,y:.12,r:.42,ph:1.5,sp:.00013,col:'rgba(99,102,241,'},
  {x:.55,y:.68,r:.55,ph:2.8,sp:.00019,col:'rgba(56,189,248,'},
  {x:.90,y:.80,r:.38,ph:4.0,sp:.00015,col:'rgba(34,211,238,'},
  {x:.08,y:.82,r:.32,ph:5.2,sp:.00011,col:'rgba(96,165,250,'},
  {x:.65,y:.32,r:.28,ph:1.1,sp:.00021,col:'rgba(129,140,248,'},
];

function drawAurora(ts){
  x1.clearRect(0,0,W,H);
  x1.fillStyle='#020c1b';x1.fillRect(0,0,W,H);
  var cg=x1.createRadialGradient(W*.5,H*.42,0,W*.5,H*.42,W*.68);
  cg.addColorStop(0,'rgba(59,130,246,.07)');cg.addColorStop(.6,'rgba(99,102,241,.03)');cg.addColorStop(1,'transparent');
  x1.fillStyle=cg;x1.fillRect(0,0,W,H);
  auroras.forEach(function(a){
    var dx=Math.sin(ts*a.sp+a.ph)*.07,dy=Math.cos(ts*a.sp*.7+a.ph)*.055;
    var ox=(a.x+dx)*W,oy=(a.y+dy)*H;
    var pulse=1+.09*Math.sin(ts*a.sp*1.4+a.ph);
    var r=a.r*Math.min(W,H)*pulse;
    var g=x1.createRadialGradient(ox,oy,0,ox,oy,r);
    g.addColorStop(0,a.col+'.22)');g.addColorStop(.45,a.col+'.09)');g.addColorStop(1,'transparent');
    x1.fillStyle=g;x1.fillRect(0,0,W,H);
  });
  var horizon=H*.46,scroll=(T*.055)%(H/15);
  x1.save();
  for(var i=0;i<=22;i++){
    var bx=i/22*W;
    x1.beginPath();x1.moveTo(W*.5+(bx-W*.5)*.004,horizon);x1.lineTo(bx,H);
    x1.strokeStyle='rgba(56,189,248,'+(.018+.038*(i/22))+')';
    x1.lineWidth=.65;x1.stroke();
  }
  for(var j=0;j<=18;j++){
    var fr=j/18,py=horizon+(H-horizon)*Math.pow(fr,1.65)+scroll*Math.pow(fr,1.65);
    if(py>H)continue;
    var hw=W*.5+W*.5*fr;
    x1.beginPath();x1.moveTo(W*.5-hw,py);x1.lineTo(W*.5+hw,py);
    x1.strokeStyle='rgba(56,189,248,'+(fr*.13)+')';x1.lineWidth=.6;x1.stroke();
  }
  x1.restore();
}

var net=[];
function buildNet(){
  net=[];
  var n=Math.min(85,Math.floor(W*H/15000));
  var cols=['#38bdf8','#3b82f6','#6366f1','#22d3ee','#818cf8','#60a5fa'];
  for(var i=0;i<n;i++){
    net.push({x:Math.random()*W,y:Math.random()*H,vx:(Math.random()-.5)*.32,vy:(Math.random()-.5)*.32,
      r:.7+Math.random()*2.0,col:cols[Math.floor(Math.random()*cols.length)],ph:Math.random()*Math.PI*2,sp:.5+Math.random()*.9});
  }
}
function hexToRgba(hex,a){
  var r=parseInt(hex.slice(1,3),16),g=parseInt(hex.slice(3,5),16),b=parseInt(hex.slice(5,7),16);
  return 'rgba('+r+','+g+','+b+','+a+')';
}
function drawNet(dt){
  x2.save();
  net.forEach(function(p){
    p.x+=p.vx;p.y+=p.vy;
    if(p.x<0)p.x=W;if(p.x>W)p.x=0;if(p.y<0)p.y=H;if(p.y>H)p.y=0;
    p.ph+=dt*p.sp;
  });
  var maxD=168;
  for(var i=0;i<net.length;i++){
    for(var j=i+1;j<net.length;j++){
      var dx=net[i].x-net[j].x,dy=net[i].y-net[j].y,d=Math.sqrt(dx*dx+dy*dy);
      if(d<maxD){
        var a=(1-d/maxD)*.22;
        x2.beginPath();x2.moveTo(net[i].x,net[i].y);x2.lineTo(net[j].x,net[j].y);
        x2.strokeStyle=hexToRgba(net[i].col,a);x2.lineWidth=.55;x2.stroke();
      }
    }
  }
  net.forEach(function(p){
    var g=(Math.sin(p.ph)+1)*.5,a=.30+g*.58;
    x2.beginPath();x2.arc(p.x,p.y,p.r+g*1.4,0,Math.PI*2);
    x2.fillStyle=hexToRgba(p.col,a);x2.shadowColor=p.col;x2.shadowBlur=9;x2.fill();x2.shadowBlur=0;
  });
  x2.restore();
}

var vessels=[];
function buildVessels(){
  vessels=[];
  function branch(x,y,angle,len,depth){
    if(depth<0||len<8)return;
    var ex=x+Math.cos(angle)*len,ey=y+Math.sin(angle)*len;
    var cp1x=x+Math.cos(angle-.25)*len*.5,cp1y=y+Math.sin(angle-.25)*len*.5;
    vessels.push({x1:x,y1:y,x2:ex,y2:ey,cp1x:cp1x,cp1y:cp1y,a:.10+depth*.09,w:.4+depth*.5,phase:Math.random()*Math.PI*2});
    branch(ex,ey,angle-.38,len*.68,depth-1);branch(ex,ey,angle+.35,len*.62,depth-1);
    if(depth>2)branch(ex,ey,angle+.08,len*.55,depth-2);
  }
  branch(W*.02,H*.3,-.18,H*.18,5);branch(W*.02,H*.6,.22,H*.16,4);branch(W*.02,H*.8,-.10,H*.12,4);
}
function drawVessels(){
  x2.save();
  vessels.forEach(function(v){
    var pulse=.7+.3*Math.sin(T*1.8+v.phase);
    x2.beginPath();x2.moveTo(v.x1,v.y1);x2.quadraticCurveTo(v.cp1x,v.cp1y,v.x2,v.y2);
    x2.strokeStyle='rgba(56,189,248,'+(v.a*pulse)+')';x2.lineWidth=v.w;x2.stroke();
    var frac=((T*.3+v.phase)%1);
    var tx=v.x1+(v.x2-v.x1)*frac,ty=v.y1+(v.y2-v.y1)*frac;
    x2.beginPath();x2.arc(tx,ty,2.2,0,Math.PI*2);
    x2.fillStyle='rgba(96,165,250,'+(v.a*2.2)+')';x2.fill();
  });
  x2.restore();
}
function drawDNA(){
  var hx=W*.88,ht=H*.04,hl=H*.92,amp=30,steps=110,ph=T*.95;
  x2.save();
  var p1=null,p2=null;
  for(var i=0;i<=steps;i++){
    var fr=i/steps,y=ht+fr*hl,a1=fr*Math.PI*9+ph,a2=a1+Math.PI;
    var x1v=hx+Math.sin(a1)*amp,x2v=hx+Math.sin(a2)*amp;
    var d1=(Math.sin(a1)+1)*.5,d2=(Math.sin(a2)+1)*.5;
    if(p1){x2.beginPath();x2.moveTo(p1.x,p1.y);x2.lineTo(x1v,y);x2.strokeStyle='rgba(56,189,248,'+(.16+d1*.55)+')';x2.lineWidth=1.7;x2.stroke();}
    if(p2){x2.beginPath();x2.moveTo(p2.x,p2.y);x2.lineTo(x2v,y);x2.strokeStyle='rgba(99,102,241,'+(.16+d2*.55)+')';x2.lineWidth=1.7;x2.stroke();}
    if(i%10===0){
      x2.beginPath();x2.moveTo(x1v,y);x2.lineTo(x2v,y);x2.strokeStyle='rgba(34,211,238,'+(Math.min(d1,d2)*.55)+')';x2.lineWidth=.9;x2.stroke();
      x2.beginPath();x2.arc(x1v,y,2.3,0,Math.PI*2);x2.fillStyle='rgba(56,189,248,'+(d1*.8+.14)+')';x2.fill();
      x2.beginPath();x2.arc(x2v,y,2.3,0,Math.PI*2);x2.fillStyle='rgba(99,102,241,'+(d2*.8+.14)+')';x2.fill();
    }
    p1={x:x1v,y:y};p2={x:x2v,y:y};
  }
  x2.restore();
}
function ecg(p){
  p=((p%1)+1)%1;
  if(p<.10)return 0;if(p<.17)return Math.sin((p-.10)/.07*Math.PI)*.14;
  if(p<.28)return 0;if(p<.305)return -.09;if(p<.340)return 1.0;
  if(p<.368)return -.43;if(p<.400)return 0;if(p<.510)return Math.sin((p-.400)/.11*Math.PI)*.25;
  return 0;
}
var ecgR=[
  {yF:.20,amp:82,spd:.32,off:0.00,a:.72,w:2.1,col:'rgba(56,189,248,',core:'rgba(186,230,253,'},
  {yF:.52,amp:60,spd:.24,off:0.35,a:.48,w:1.6,col:'rgba(99,102,241,',core:'rgba(199,210,254,'},
  {yF:.80,amp:44,spd:.18,off:0.68,a:.30,w:1.2,col:'rgba(34,211,238,',core:'rgba(165,243,252,'},
];
function drawECG(){
  var period=W*.50;x3.save();
  ecgR.forEach(function(ln){
    var bY=H*ln.yF;
    x3.beginPath();x3.lineJoin='round';x3.lineCap='round';
    x3.shadowColor=ln.col+'1)';x3.shadowBlur=11;x3.strokeStyle=ln.col+ln.a+')';x3.lineWidth=ln.w;
    for(var px=0;px<=W;px+=1.5){
      var py=bY-ecg(px/period-T*ln.spd*.10+ln.off)*ln.amp;
      if(px===0)x3.moveTo(px,py);else x3.lineTo(px,py);
    }
    x3.stroke();
    x3.shadowBlur=0;x3.beginPath();x3.strokeStyle=ln.core+(ln.a*.52)+')';x3.lineWidth=ln.w*.38;
    for(var px2=0;px2<=W;px2+=1.5){
      var py2=bY-ecg(px2/period-T*ln.spd*.10+ln.off)*ln.amp;
      if(px2===0)x3.moveTo(px2,py2);else x3.lineTo(px2,py2);
    }
    x3.stroke();
  });
  x3.restore();
}
var mri=[
  {cx:.14,cy:.22,r:62,spd:.50,a:.38,col:'rgba(56,189,248,'},
  {cx:.86,cy:.78,r:50,spd:-.40,a:.30,col:'rgba(99,102,241,'},
  {cx:.92,cy:.35,r:40,spd:.65,a:.24,col:'rgba(34,211,238,'},
];
function drawMRI(){
  x3.save();
  mri.forEach(function(m){
    var rx=m.cx*W,ry=m.cy*H,ang=T*m.spd;
    x3.beginPath();x3.arc(rx,ry,m.r,0,Math.PI*2);x3.strokeStyle=m.col+m.a+')';x3.lineWidth=.9;x3.setLineDash([5,8]);x3.stroke();x3.setLineDash([]);
    x3.beginPath();x3.arc(rx,ry,m.r*.55,0,Math.PI*2);x3.strokeStyle=m.col+(m.a*.5)+')';x3.lineWidth=.6;x3.setLineDash([3,7]);x3.stroke();x3.setLineDash([]);
    var bx=rx+Math.cos(ang)*m.r,by=ry+Math.sin(ang)*m.r;
    var g=x3.createLinearGradient(rx,ry,bx,by);
    g.addColorStop(0,m.col+'0)');g.addColorStop(1,m.col+(m.a*1.5)+')');
    x3.beginPath();x3.moveTo(rx,ry);x3.lineTo(bx,by);x3.strokeStyle=g;x3.lineWidth=1.8;x3.stroke();
    x3.beginPath();x3.arc(rx,ry,m.r,ang-.9,ang);x3.strokeStyle=m.col+(m.a*.38)+')';x3.lineWidth=m.r*.65;x3.stroke();
    x3.strokeStyle=m.col+(m.a*1.4)+')';x3.lineWidth=1.0;
    x3.beginPath();x3.moveTo(rx-10,ry);x3.lineTo(rx+10,ry);x3.moveTo(rx,ry-10);x3.lineTo(rx,ry+10);x3.stroke();
    x3.beginPath();x3.arc(bx,by,4,0,Math.PI*2);x3.fillStyle=m.col+(m.a*2.4)+')';x3.shadowColor=m.col+'1)';x3.shadowBlur=12;x3.fill();x3.shadowBlur=0;
  });
  x3.restore();
}
var cells=[
  {cx:.28,cy:.76,r:52,pts:8,ph:0,sp:.28,col:'rgba(56,189,248,'},
  {cx:.70,cy:.22,r:40,pts:7,ph:1.8,sp:.36,col:'rgba(99,102,241,'},
  {cx:.48,cy:.55,r:32,pts:9,ph:3.2,sp:.42,col:'rgba(34,211,238,'},
  {cx:.82,cy:.52,r:26,pts:6,ph:0.8,sp:.55,col:'rgba(96,165,250,'},
];
function drawCells(){
  x3.save();
  cells.forEach(function(c){
    x3.beginPath();
    for(var k=0;k<=c.pts;k++){
      var ang=k/c.pts*Math.PI*2,w=1+.20*Math.sin(c.ph+T*c.sp+k*1.4);
      var rx=c.cx*W+Math.cos(ang)*c.r*w,ry=c.cy*H+Math.sin(ang)*c.r*w;
      if(k===0)x3.moveTo(rx,ry);else x3.lineTo(rx,ry);
    }
    x3.closePath();x3.strokeStyle=c.col+'.30)';x3.lineWidth=1.2;x3.stroke();
    x3.beginPath();x3.arc(c.cx*W,c.cy*H,4.5,0,Math.PI*2);x3.fillStyle=c.col+'.58)';x3.fill();
    x3.beginPath();x3.arc(c.cx*W,c.cy*H,c.r*.45,0,Math.PI*2);x3.strokeStyle=c.col+'.18)';x3.lineWidth=.7;x3.setLineDash([3,5]);x3.stroke();x3.setLineDash([]);
  });
  x3.restore();
}
var rain=[];
for(var ri=0;ri<22;ri++){
  rain.push({x:W*.58+Math.random()*W*.44,y:Math.random()*H,spd:.55+Math.random()*1.5,len:16+Math.random()*58,a:.06+Math.random()*.16});
}
function drawRain(dt){
  x3.save();
  rain.forEach(function(r){
    r.y+=r.spd*dt*60;
    if(r.y-r.len>H){r.y=-r.len;r.x=W*.58+Math.random()*W*.44;}
    var g=x3.createLinearGradient(r.x,r.y-r.len,r.x,r.y);
    g.addColorStop(0,'rgba(56,189,248,0)');g.addColorStop(1,'rgba(56,189,248,'+r.a+')');
    x3.beginPath();x3.moveTo(r.x,r.y-r.len);x3.lineTo(r.x,r.y);x3.strokeStyle=g;x3.lineWidth=.9;x3.stroke();
  });
  x3.restore();
}
function frame(now){
  var dt=Math.min((now-lastT)/1000,.05);lastT=now;T+=dt;
  drawAurora(now);
  x2.clearRect(0,0,W,H);drawNet(dt);drawVessels();drawDNA();
  x3.clearRect(0,0,W,H);drawECG();drawMRI();drawCells();drawRain(dt);
  requestAnimationFrame(frame);
}
resize();requestAnimationFrame(frame);
})();
</script>
</body>
</html>