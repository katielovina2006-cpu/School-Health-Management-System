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
} catch (PDOException $e) {}

// ── Detect PK column ──
$pk_col = null;
try {
    $cols = $pdo->query("DESCRIBE health_records")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cols as $col) {
        if (strtoupper($col['Key'] ?? '') === 'PRI') { $pk_col = $col['Field']; break; }
    }
} catch (PDOException $e) {}
if (!$pk_col) {
    try {
        $dbname = $pdo->query("SELECT DATABASE()")->fetchColumn();
        $stmt_pk = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=? AND TABLE_NAME='health_records' AND CONSTRAINT_NAME='PRIMARY' LIMIT 1");
        $stmt_pk->execute([$dbname]);
        $pk_col = $stmt_pk->fetchColumn() ?: null;
    } catch (PDOException $e) {}
}
if (!$pk_col) {
    try {
        $cols = $pdo->query("DESCRIBE health_records")->fetchAll(PDO::FETCH_ASSOC);
        $col_names = array_column($cols, 'Field');
        foreach (['id','record_id','health_id','hr_id'] as $c) {
            if (in_array($c, $col_names, true)) { $pk_col = $c; break; }
        }
        if (!$pk_col && !empty($col_names)) $pk_col = $col_names[0];
    } catch (PDOException $e) {}
}
if (!$pk_col) $pk_col = 'id';

// ════════════════════════════════════════════════════════════
//  AJAX HANDLER
// ════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');

    $action = $_POST['action'];

    function fetchRecord($pdo, $pk_col, $rid) {
        $stmt = $pdo->prepare(
            "SELECT `$pk_col` AS hr_pk, user_id, record_date, weight, height, bmi,
                    blood_pressure, temperature, heart_rate, oxygen_sat, notes
             FROM health_records WHERE `$pk_col` = ?"
        );
        $stmt->execute([(int)$rid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;

        $pkVal = $row['hr_pk'] ?? $row[$pk_col] ?? $rid;
        $row['hr_pk'] = (int)$pkVal;

        $row['user_id']        = (int)($row['user_id'] ?? 0);
        $row['record_date']    = $row['record_date']    ?? '';
        $row['blood_pressure'] = $row['blood_pressure'] ?? '';
        $row['notes']          = $row['notes']          ?? '';
        $row['weight']      = $row['weight']      !== null ? (float)$row['weight']      : null;
        $row['height']      = $row['height']      !== null ? (float)$row['height']      : null;
        $row['bmi']         = $row['bmi']         !== null ? (float)$row['bmi']         : null;
        $row['temperature'] = $row['temperature'] !== null ? (float)$row['temperature'] : null;
        $row['heart_rate']  = $row['heart_rate']  !== null ? (int)$row['heart_rate']    : null;
        $row['oxygen_sat']  = $row['oxygen_sat']  !== null ? (float)$row['oxygen_sat']  : null;
        return $row;
    }

    // ── ADD RECORD ──
    if ($action === 'add') {
        $uid    = (int)($_POST['user_id'] ?? 0);
        $date   = trim($_POST['record_date'] ?? '');
        $weight = (isset($_POST['weight']) && $_POST['weight'] !== '') ? (float)$_POST['weight'] : null;
        $height = (isset($_POST['height']) && $_POST['height'] !== '') ? (float)$_POST['height'] : null;
        $bp     = trim($_POST['blood_pressure'] ?? '') ?: null;
        $temp   = (isset($_POST['temperature']) && $_POST['temperature'] !== '') ? (float)$_POST['temperature'] : null;
        $hr     = (isset($_POST['heart_rate'])  && $_POST['heart_rate']  !== '') ? (int)$_POST['heart_rate']   : null;
        $o2     = (isset($_POST['oxygen_sat'])  && $_POST['oxygen_sat']  !== '') ? (float)$_POST['oxygen_sat']  : null;
        $notes  = trim($_POST['notes'] ?? '') ?: null;

        if ($weight !== null && $height !== null && $height > 0) {
            $hm  = $height / 100;
            $bmi = round($weight / ($hm * $hm), 2);
        } elseif (isset($_POST['bmi']) && $_POST['bmi'] !== '') {
            $bmi = (float)$_POST['bmi'];
        } else {
            $bmi = null;
        }

        if (!$uid || !$date) {
            echo json_encode(['success' => false, 'message' => 'Student and date are required.']);
            exit();
        }

        try {
            $ins = $pdo->prepare(
                "INSERT INTO health_records (user_id, record_date, weight, height, bmi, blood_pressure, temperature, heart_rate, oxygen_sat, notes)
                 VALUES (?,?,?,?,?,?,?,?,?,?)"
            );
            $ins->execute([$uid, $date, $weight, $height, $bmi, $bp, $temp, $hr, $o2, $notes]);

            $new_id = (int)$pdo->lastInsertId();
            if ($new_id === 0) {
                $new_id = (int)$pdo->query(
                    "SELECT MAX(`$pk_col`) FROM health_records WHERE user_id=" . $uid
                )->fetchColumn();
            }

            $record = fetchRecord($pdo, $pk_col, $new_id);
            if (!$record) {
                $record = [
                    'hr_pk'          => $new_id,
                    'user_id'        => $uid,
                    'record_date'    => $date,
                    'weight'         => $weight,
                    'height'         => $height,
                    'bmi'            => $bmi,
                    'blood_pressure' => $bp    ?? '',
                    'temperature'    => $temp,
                    'heart_rate'     => $hr,
                    'oxygen_sat'     => $o2,
                    'notes'          => $notes ?? '',
                ];
            }

            $stuStmt = $pdo->prepare("SELECT id, first_name, last_name, email FROM users WHERE id = ?");
            $stuStmt->execute([$uid]);
            $student = $stuStmt->fetch(PDO::FETCH_ASSOC);
            if (!$student) $student = ['id' => $uid, 'first_name' => '', 'last_name' => '', 'email' => ''];

            echo json_encode(['success' => true, 'message' => 'Health record saved successfully.', 'record' => $record, 'student' => $student]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
        exit();
    }

    // ── EDIT RECORD ──
    if ($action === 'edit') {
        $rid    = (int)($_POST['record_id'] ?? 0);
        $date   = trim($_POST['record_date'] ?? '');
        $weight = (isset($_POST['weight'])      && $_POST['weight']      !== '') ? (float)$_POST['weight']      : null;
        $height = (isset($_POST['height'])      && $_POST['height']      !== '') ? (float)$_POST['height']      : null;
        $bp     = trim($_POST['blood_pressure'] ?? '') ?: null;
        $temp   = (isset($_POST['temperature']) && $_POST['temperature'] !== '') ? (float)$_POST['temperature'] : null;
        $hr     = (isset($_POST['heart_rate'])  && $_POST['heart_rate']  !== '') ? (int)$_POST['heart_rate']   : null;
        $o2     = (isset($_POST['oxygen_sat'])  && $_POST['oxygen_sat']  !== '') ? (float)$_POST['oxygen_sat']  : null;
        $notes  = trim($_POST['notes'] ?? '') ?: null;

        if ($weight !== null && $height !== null && $height > 0) {
            $hm  = $height / 100;
            $bmi = round($weight / ($hm * $hm), 2);
        } else {
            $bmi = null;
        }

        if (!$rid || !$date) {
            echo json_encode(['success' => false, 'message' => 'Record ID and date are required.']);
            exit();
        }

        try {
            $upd = $pdo->prepare(
                "UPDATE health_records SET record_date=?, weight=?, height=?, bmi=?, blood_pressure=?, temperature=?, heart_rate=?, oxygen_sat=?, notes=?
                 WHERE `$pk_col`=?"
            );
            $upd->execute([$date, $weight, $height, $bmi, $bp, $temp, $hr, $o2, $notes, $rid]);
            $record = fetchRecord($pdo, $pk_col, $rid);
            echo json_encode(['success' => true, 'message' => 'Record updated successfully.', 'record' => $record]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
        exit();
    }

    // ── DELETE RECORD ──
    if ($action === 'delete') {
        $rid = (int)($_POST['record_id'] ?? 0);
        if (!$rid) {
            echo json_encode(['success' => false, 'message' => 'Invalid record ID.']);
            exit();
        }
        try {
            $check = $pdo->prepare("SELECT `$pk_col` FROM health_records WHERE `$pk_col` = ?");
            $check->execute([$rid]);
            if (!$check->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Record not found (ID: ' . $rid . ').']);
                exit();
            }
            $del = $pdo->prepare("DELETE FROM health_records WHERE `$pk_col`=?");
            $del->execute([$rid]);
            echo json_encode(['success' => true, 'message' => 'Record deleted successfully.']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
        exit();
    }

    // ── EDIT STUDENT ──
    if ($action === 'edit_student') {
        $uid   = (int)($_POST['edit_user_id'] ?? 0);
        $first = trim($_POST['edit_first_name'] ?? '');
        $last  = trim($_POST['edit_last_name']  ?? '');
        $email = trim($_POST['edit_email']       ?? '');

        if (!$uid || !$first || !$last) {
            echo json_encode(['success' => false, 'message' => 'First name and last name are required.']);
            exit();
        }

        try {
            if ($email !== '') {
                $upd = $pdo->prepare("UPDATE users SET first_name=?, last_name=?, email=? WHERE id=?");
                $upd->execute([$first, $last, $email, $uid]);
            } else {
                $upd = $pdo->prepare("UPDATE users SET first_name=?, last_name=? WHERE id=?");
                $upd->execute([$first, $last, $uid]);
            }
            echo json_encode(['success' => true, 'message' => 'Student profile updated successfully.']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
        exit();
    }

    // ── DELETE STUDENT ──
    if ($action === 'delete_student') {
        $uid = (int)($_POST['del_user_id'] ?? 0);
        if (!$uid) {
            echo json_encode(['success' => false, 'message' => 'Invalid student ID.']);
            exit();
        }
        try {
            $pdo->prepare("DELETE FROM health_records WHERE user_id=?")->execute([$uid]);
            $pdo->prepare("DELETE FROM users WHERE id=? AND role='student'")->execute([$uid]);
            echo json_encode(['success' => true, 'message' => 'Student and all associated records deleted.']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
        exit();
    }

    // ── FETCH SINGLE RECORD ──
    if ($action === 'get_record') {
        $rid = (int)($_POST['record_id'] ?? 0);
        if (!$rid) { echo json_encode(['success' => false, 'message' => 'Invalid ID.']); exit(); }
        $r = fetchRecord($pdo, $pk_col, $rid);
        if ($r) {
            echo json_encode(['success' => true, 'record' => $r]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Record not found.']);
        }
        exit();
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    exit();
}
// ════════════════════════════════════════════════════════════
//  END AJAX HANDLER
// ════════════════════════════════════════════════════════════

// ── Fetch students ──
$students = [];
try {
    $students = $pdo->query("SELECT id,first_name,last_name,email FROM users WHERE role='student' ORDER BY last_name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// ── Filter from GET ──
$filter_student = (isset($_GET['student_id']) && $_GET['student_id'] !== '') ? (int)$_GET['student_id'] : 0;
$search_query   = isset($_GET['search']) ? trim($_GET['search']) : '';

// ── Fetch student list ──
$student_list = [];
if ($filter_student > 0) {
    try {
        $st2 = $pdo->prepare("SELECT id, first_name, last_name, email FROM users WHERE role='student' AND id=? ORDER BY last_name ASC, first_name ASC");
        $st2->execute([$filter_student]);
        $student_list = $st2->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
} elseif ($search_query !== '') {
    try {
        $like = '%' . $search_query . '%';
        $st2 = $pdo->prepare("SELECT id, first_name, last_name, email FROM users WHERE role='student' AND (first_name LIKE ? OR last_name LIKE ? OR CONCAT(first_name,' ',last_name) LIKE ? OR CONCAT(last_name,' ',first_name) LIKE ?) ORDER BY last_name ASC, first_name ASC");
        $st2->execute([$like, $like, $like, $like]);
        $student_list = $st2->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
} else {
    try {
        $student_list = $pdo->query("SELECT id, first_name, last_name, email FROM users WHERE role='student' ORDER BY last_name ASC, first_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

// ── Fetch all records grouped by user_id ──
$records_by_user = [];
if (!empty($student_list)) {
    $uids = array_column($student_list, 'id');
    $in   = implode(',', array_map('intval', $uids));
    try {
        $rows = $pdo->query(
            "SELECT CAST(`$pk_col` AS UNSIGNED) AS hr_pk,
                    user_id, record_date, weight, height, bmi,
                    blood_pressure, temperature, heart_rate, oxygen_sat, notes
             FROM health_records WHERE user_id IN ($in) ORDER BY record_date DESC"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $r['hr_pk'] = (int)($r['hr_pk'] ?? $r[$pk_col] ?? 0);
            $records_by_user[$r['user_id']][] = $r;
        }
    } catch (PDOException $e) {}
}

$is_filtered = $filter_student > 0 || $search_query !== '';

// ── PHP helper: render a record row ──
function renderRecordRow($r) {
    global $pk_col;
    $bmi = $r['bmi'] ?? null;
    $bmi_cls = '';
    if ($bmi !== null && $bmi !== '') {
        if ($bmi < 18.5)   $bmi_cls = 'badge-blue';
        elseif ($bmi < 25) $bmi_cls = 'badge-green';
        elseif ($bmi < 30) $bmi_cls = 'badge-yellow';
        else               $bmi_cls = 'badge-red';
    }
    $rid = (int)($r['hr_pk'] ?? $r[$pk_col] ?? 0);
    $uid = (int)($r['user_id'] ?? 0);
    ob_start();
?>
<tr id="row_<?= $rid ?>">
  <td><?= htmlspecialchars($r['record_date'] ?? '—') ?></td>
  <td><?= $r['weight'] !== null ? htmlspecialchars($r['weight']) : '—' ?></td>
  <td><?= $r['height'] !== null ? htmlspecialchars($r['height']) : '—' ?></td>
  <td>
    <?php if ($bmi !== null && $bmi !== ''): ?>
      <span class="badge <?= $bmi_cls ?>"><?= htmlspecialchars($bmi) ?></span>
    <?php else: ?>—<?php endif; ?>
  </td>
  <td><?= htmlspecialchars($r['blood_pressure'] ?? '—') ?></td>
  <td><?= $r['temperature'] !== null ? htmlspecialchars($r['temperature']) : '—' ?></td>
  <td><?= $r['heart_rate']  !== null ? htmlspecialchars($r['heart_rate']) . ' bpm' : '—' ?></td>
  <td><?= $r['oxygen_sat']  !== null ? htmlspecialchars($r['oxygen_sat']) . '%' : '—' ?></td>
  <td style="max-width:130px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= htmlspecialchars($r['notes'] ?? '') ?>"><?= htmlspecialchars($r['notes'] ?? '—') ?></td>
  <td style="white-space:nowrap;">
    <button class="btn-edit"   onclick="openEdit(<?= $rid ?>)">✏️ Edit</button>
    <button class="btn-delete" onclick="deleteRecord(<?= $rid ?>, <?= $uid ?>)">🗑</button>
  </td>
</tr>
<?php
    return ob_get_clean();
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

/* ── UNIFIED INPUT STYLES (FIX: text inputs now match number inputs) ── */
input,select,textarea{
  width:100%;padding:10px 14px;
  background:rgba(255,255,255,.07);
  border:1px solid rgba(56,189,248,.20);
  border-radius:9px;color:#fff;font-size:.88rem;
  outline:none;transition:border .2s,background .2s;
  font-family:'DM Sans',sans-serif;
  -webkit-appearance:none;
  appearance:none;
}
/* Force text inputs to exact same background as number inputs */
input[type="text"]{
  background:rgba(255,255,255,.07) !important;
  color:#fff !important;
}
/* Fix browser autofill highlight */
input:-webkit-autofill,
input:-webkit-autofill:hover,
input:-webkit-autofill:focus,
input:-webkit-autofill:active{
  -webkit-box-shadow:0 0 0px 1000px rgba(3,14,40,0.95) inset !important;
  -webkit-text-fill-color:#fff !important;
  border:1px solid rgba(56,189,248,.20) !important;
  transition:background-color 5000s ease-in-out 0s;
}
input:focus,select:focus,textarea:focus{border-color:#6366f1;background:rgba(99,102,241,.06);}
input[type="text"]:focus{background:rgba(99,102,241,.06) !important;}
input[readonly]{opacity:.55;cursor:default;}
select option{background:#020c1b;}
textarea{resize:vertical;min-height:70px;}

.bmi-preview{background:rgba(34,211,238,.07);border:1px solid rgba(34,211,238,.18);border-radius:8px;padding:8px 13px;font-size:.82rem;color:#67e8f9;display:flex;align-items:center;gap:8px;margin:4px 0 10px;grid-column:1/-1;min-height:36px;}
.bmi-preview span{font-weight:700;}
.btn{padding:11px 24px;background:linear-gradient(135deg,#4f46e5,#6366f1);border:none;border-radius:9px;color:#fff;font-size:.90rem;font-weight:600;cursor:pointer;transition:opacity .2s,transform .15s;box-shadow:0 4px 20px rgba(99,102,241,.25);position:relative;z-index:1;}
.btn:hover{opacity:.88;transform:translateY(-1px);}
.btn:disabled{opacity:.5;cursor:not-allowed;transform:none;}
#toast-container{position:fixed;top:22px;right:24px;z-index:9999;display:flex;flex-direction:column;gap:10px;pointer-events:none;}
.toast{padding:13px 20px;border-radius:10px;font-size:.87rem;font-weight:500;max-width:360px;display:flex;align-items:center;gap:10px;pointer-events:auto;animation:toastIn .35s cubic-bezier(.22,.68,0,1.2) both;box-shadow:0 8px 30px rgba(0,0,0,.4);}
.toast.success{background:rgba(4,30,50,.92);border:1px solid rgba(34,197,94,.40);color:#86efac;}
.toast.error{background:rgba(40,5,5,.92);border:1px solid rgba(255,100,100,.35);color:#fca5a5;}
.toast-icon{font-size:1rem;flex-shrink:0;}
.toast.hide{animation:toastOut .3s ease forwards;}
@keyframes toastIn{from{opacity:0;transform:translateX(40px)}to{opacity:1;transform:translateX(0)}}
@keyframes toastOut{to{opacity:0;transform:translateX(50px)}}
.search-filter-bar{display:flex;gap:10px;margin-bottom:18px;align-items:center;position:relative;z-index:1;flex-wrap:wrap;}
.search-wrap{position:relative;flex:1;min-width:220px;max-width:360px;}
.search-wrap .search-icon{position:absolute;left:12px;top:50%;transform:translateY(-50%);font-size:.95rem;pointer-events:none;opacity:.5;}
.search-wrap input{padding-left:36px;padding-right:36px;}
.search-wrap .clear-x{position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;color:rgba(255,255,255,.4);font-size:1rem;cursor:pointer;display:none;line-height:1;padding:2px 4px;}
.search-wrap .clear-x:hover{color:#fca5a5;}
.search-wrap input:not(:placeholder-shown) + .clear-x{display:block;}
.filter-select-wrap{display:flex;gap:8px;align-items:center;flex-wrap:wrap;}
.filter-select-wrap select{width:auto;min-width:200px;padding:10px 14px;}
.btn-sm{padding:9px 16px;border-radius:8px;font-size:.82rem;font-weight:600;cursor:pointer;transition:all .18s;border:none;}
.btn-filter{background:rgba(99,102,241,.25);color:#a5b4fc;border:1px solid rgba(99,102,241,.35) !important;}
.btn-filter:hover{background:rgba(99,102,241,.45);color:#fff;}
.btn-clear-filter{background:rgba(255,255,255,.08);color:rgba(255,255,255,.6);border:1px solid rgba(255,255,255,.12) !important;text-decoration:none;display:inline-flex;align-items:center;gap:5px;}
.btn-clear-filter:hover{background:rgba(255,255,255,.14);color:#fff;}
.search-meta{font-size:.78rem;color:rgba(56,189,248,.70);padding:4px 2px;position:relative;z-index:1;}
.search-meta strong{color:#38bdf8;}
.no-results-msg{padding:24px;text-align:center;color:rgba(255,255,255,.35);font-style:italic;font-size:.90rem;}
mark{background:rgba(56,189,248,.25);color:#7dd3fc;border-radius:3px;padding:0 2px;}
.student-block{background:rgba(4,18,46,.55);border:1px solid rgba(56,189,248,.14);border-radius:12px;margin-bottom:12px;overflow:hidden;transition:border-color .2s,opacity .3s;}
.student-block:hover{border-color:rgba(56,189,248,.30);}
.student-block[data-hidden="true"]{display:none;}
.student-block.removing{opacity:0;transform:scaleY(0.9);transition:opacity .3s,transform .3s;}
.student-header{display:flex;align-items:center;justify-content:space-between;padding:13px 18px;cursor:pointer;user-select:none;gap:12px;}
.student-header:hover{background:rgba(99,102,241,.08);}
.student-name{font-size:.92rem;font-weight:600;color:#e2e8f0;display:flex;align-items:center;gap:10px;}
.student-name .init-dot{width:28px;height:28px;border-radius:50%;background:linear-gradient(135deg,#6366f1,#38bdf8);display:inline-flex;align-items:center;justify-content:center;font-size:.75rem;font-weight:700;color:#fff;flex-shrink:0;}
.record-count{font-size:.70rem;color:rgba(56,189,248,.8);background:rgba(56,189,248,.10);border:1px solid rgba(56,189,248,.18);padding:2px 10px;border-radius:20px;}
.expand-icon{font-size:.80rem;color:rgba(255,255,255,.35);transition:transform .25s;flex-shrink:0;}
.student-block.open .expand-icon{transform:rotate(180deg);}
.btn-del-student{padding:5px 13px;background:rgba(220,50,50,.18);border:1px solid rgba(255,100,100,.30);color:#fca5a5;border-radius:8px;font-size:.74rem;font-weight:700;cursor:pointer;transition:all .18s;white-space:nowrap;display:inline-flex;align-items:center;gap:5px;flex-shrink:0;}
.btn-del-student:hover{background:rgba(220,50,50,.40);color:#fff;border-color:rgba(255,100,100,.60);}
.btn-edit-student{padding:5px 13px;background:rgba(56,189,248,.15);border:1px solid rgba(56,189,248,.30);color:#7dd3fc;border-radius:8px;font-size:.74rem;font-weight:700;cursor:pointer;transition:all .18s;white-space:nowrap;display:inline-flex;align-items:center;gap:5px;flex-shrink:0;}
.btn-edit-student:hover{background:rgba(56,189,248,.32);color:#fff;border-color:rgba(56,189,248,.60);}
.student-records{display:grid;grid-template-rows:0fr;transition:grid-template-rows .28s cubic-bezier(.4,0,.2,1);padding:0 14px;}
.student-records-inner{overflow:hidden;padding-bottom:0;transition:padding-bottom .28s cubic-bezier(.4,0,.2,1);}
.student-block.open .student-records{grid-template-rows:1fr;padding-bottom:14px;}
.student-block.open .student-records-inner{padding-bottom:2px;}
.no-records-msg{padding:12px 6px;font-size:.82rem;color:rgba(255,255,255,.32);font-style:italic;}
.rec-table{width:100%;border-collapse:collapse;font-size:.82rem;}
.rec-table thead th{font-size:.65rem;letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.38);padding:8px 10px;border-bottom:1px solid rgba(56,189,248,.10);text-align:left;white-space:nowrap;}
.rec-table tbody tr{transition:background .14s;}
.rec-table tbody tr:hover{background:rgba(99,102,241,.10);}
.rec-table tbody td{padding:8px 10px;color:rgba(255,255,255,.78);border-bottom:1px solid rgba(255,255,255,.04);vertical-align:middle;}
.rec-table tbody tr:last-child td{border-bottom:none;}
.rec-table tbody tr.row-flash{animation:rowFlash .8s ease;}
@keyframes rowFlash{0%{background:rgba(99,102,241,.45)}100%{background:transparent}}
.badge{display:inline-block;padding:2px 9px;border-radius:20px;font-size:.68rem;font-weight:600;}
.badge-green{background:rgba(34,197,94,.18);color:#86efac;border:1px solid rgba(34,197,94,.22);}
.badge-yellow{background:rgba(234,179,8,.18);color:#fde047;border:1px solid rgba(234,179,8,.22);}
.badge-red{background:rgba(239,68,68,.18);color:#fca5a5;border:1px solid rgba(239,68,68,.22);}
.badge-blue{background:rgba(59,130,246,.2);color:#93c5fd;border:1px solid rgba(59,130,246,.25);}
.btn-edit{padding:4px 11px;background:rgba(56,189,248,.15);border:1px solid rgba(56,189,248,.30);color:#7dd3fc;border-radius:7px;font-size:.72rem;font-weight:600;cursor:pointer;transition:all .18s;margin-right:5px;}
.btn-edit:hover{background:rgba(56,189,248,.30);color:#fff;}
.btn-delete{padding:4px 11px;background:rgba(220,50,50,.15);border:1px solid rgba(255,100,100,.25);color:#fca5a5;border-radius:7px;font-size:.72rem;font-weight:600;cursor:pointer;transition:all .18s;}
.btn-delete:hover{background:rgba(220,50,50,.35);color:#fff;}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(2,8,22,.80);backdrop-filter:blur(6px);z-index:1000;align-items:center;justify-content:center;}
.modal-overlay.active{display:flex;}
.modal{background:rgba(4,18,46,.97);border:1px solid rgba(56,189,248,.25);border-radius:16px;padding:28px;width:min(680px,95vw);max-height:90vh;overflow-y:auto;position:relative;box-shadow:0 8px 60px rgba(0,0,0,.6),inset 0 1px 0 rgba(56,189,248,.10);}
.modal-title{font-family:'Playfair Display',serif;font-size:1.1rem;color:#fff;margin-bottom:22px;display:flex;align-items:center;gap:10px;}
.modal-close{position:absolute;top:16px;right:18px;background:rgba(255,255,255,.08);border:none;color:rgba(255,255,255,.55);font-size:1.1rem;width:30px;height:30px;border-radius:50%;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .18s;}
.modal-close:hover{background:rgba(220,50,50,.25);color:#fca5a5;}
.modal-actions{display:flex;gap:10px;margin-top:20px;justify-content:flex-end;}
.btn-cancel{padding:10px 20px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);color:rgba(255,255,255,.6);border-radius:9px;font-size:.87rem;font-weight:600;cursor:pointer;transition:all .18s;}
.btn-cancel:hover{background:rgba(255,255,255,.15);color:#fff;}
.btn-loading::after{content:'';display:inline-block;width:12px;height:12px;border:2px solid rgba(255,255,255,.4);border-top-color:#fff;border-radius:50%;animation:spin .7s linear infinite;margin-left:8px;vertical-align:middle;}
@keyframes spin{to{transform:rotate(360deg)}}
@media(max-width:900px){.main{margin-left:0;padding:20px 14px;}.sidebar{display:none;}.form-grid{grid-template-columns:1fr 1fr;}}
@media(max-width:560px){.form-grid{grid-template-columns:1fr;}.search-filter-bar{flex-direction:column;align-items:stretch;}.search-wrap{max-width:100%;}}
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
    <form id="addForm">
      <div class="form-grid">
        <div class="form-group">
          <label>Student *</label>
          <select name="user_id" id="add_user_id" required>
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
          <input type="number" name="weight" id="w_weight" placeholder="e.g. 58.5" step="0.1" min="1" max="300" oninput="calcBMI('w_weight','w_height','w_bmi_display','w_bmi_val','w_bmi_cat')">
          <div class="unit">kilograms (kg)</div>
        </div>
        <div class="form-group">
          <label>Height</label>
          <input type="number" name="height" id="w_height" placeholder="e.g. 160" step="0.1" min="50" max="250" oninput="calcBMI('w_weight','w_height','w_bmi_display','w_bmi_val','w_bmi_cat')">
          <div class="unit">centimeters (cm)</div>
        </div>
        <div class="form-group">
          <label>BMI (auto-calculated)</label>
          <input type="text" name="bmi" id="w_bmi_display" placeholder="Auto" readonly>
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
          <div class="unit">mmHg</div>
        </div>
        <div class="form-group">
          <label>Temperature</label>
          <input type="number" name="temperature" placeholder="e.g. 36.6" step="0.1" min="30" max="45">
          <div class="unit">°C</div>
        </div>
        <div class="form-group">
          <label>Heart Rate</label>
          <input type="number" name="heart_rate" placeholder="e.g. 72" min="20" max="300">
          <div class="unit">bpm</div>
        </div>
        <div class="form-group">
          <label>Oxygen Saturation</label>
          <input type="number" name="oxygen_sat" placeholder="e.g. 98" step="0.1" min="50" max="100">
          <div class="unit">%</div>
        </div>
        <div class="form-group full">
          <label>Notes / Remarks</label>
          <textarea name="notes" placeholder="Additional clinical notes..."></textarea>
        </div>
      </div>
      <br>
      <button class="btn" type="submit" id="addBtn">💾 Save Health Record</button>
    </form>
  </div>

  <!-- RECORDS SECTION -->
  <div class="section" style="animation-delay:.28s">
    <div class="section-title">📋 All Students &amp; Health Records</div>
    <form method="GET" id="filterForm" class="search-filter-bar">
      <div class="search-wrap">
        <span class="search-icon">🔍</span>
        <input type="text" id="liveSearch" name="search" placeholder="Search student name…" value="<?= htmlspecialchars($search_query) ?>" autocomplete="off">
        <button type="button" class="clear-x" id="clearSearch" title="Clear search">×</button>
      </div>
      <div class="filter-select-wrap">
        <select name="student_id" id="dropdownFilter" onchange="this.form.submit()">
          <option value="">All Students</option>
          <?php foreach ($students as $s): ?>
            <option value="<?= (int)$s['id'] ?>" <?= $filter_student === (int)$s['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars(($s['last_name'] ?? '') . ', ' . ($s['first_name'] ?? '')) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-sm btn-filter">Apply</button>
        <?php if ($is_filtered): ?>
          <a href="admin_health.php" class="btn-sm btn-clear-filter">✕ Reset</a>
        <?php endif; ?>
      </div>
    </form>

    <div class="search-meta" id="searchMeta" style="margin-bottom:12px;display:<?= empty($student_list) ? 'none' : 'block' ?>">
      Showing <strong id="visibleCount"><?= count($student_list) ?></strong> of <strong><?= count($students) ?></strong> students
    </div>

    <?php if (empty($student_list)): ?>
      <p class="no-results-msg" id="emptyMsg">No students found<?= $is_filtered ? ' matching your filter' : '' ?>.</p>
    <?php endif; ?>

    <div id="studentList">
      <?php foreach ($student_list as $st):
        $sname     = ($st['last_name'] ?? '') . ', ' . ($st['first_name'] ?? '');
        $sfull     = ($st['first_name'] ?? '') . ' ' . ($st['last_name'] ?? '');
        $sinit     = strtoupper(substr($st['first_name'] ?? 'S', 0, 1));
        $recs      = $records_by_user[$st['id']] ?? [];
        $rec_count = count($recs);
        $is_open   = ($filter_student === (int)$st['id']) ? 'open' : '';
      ?>
      <div class="student-block <?= $is_open ?>"
           id="sb_<?= $st['id'] ?>"
           data-name="<?= htmlspecialchars(strtolower($sname . ' ' . $sfull)) ?>"
           data-firstname="<?= htmlspecialchars($st['first_name'] ?? '') ?>"
           data-lastname="<?= htmlspecialchars($st['last_name'] ?? '') ?>"
           data-email="<?= htmlspecialchars($st['email'] ?? '') ?>"
           data-uid="<?= (int)$st['id'] ?>">
        <div class="student-header" onclick="toggleBlock(<?= $st['id'] ?>)">
          <div class="student-name">
            <span class="init-dot"><?= htmlspecialchars($sinit) ?></span>
            <span class="sname-text" data-original="<?= htmlspecialchars($sname) ?>"><?= htmlspecialchars($sname) ?></span>
          </div>
          <div style="display:flex;align-items:center;gap:8px;" onclick="event.stopPropagation()">
            <span class="record-count" id="rc_<?= $st['id'] ?>"><?= $rec_count ?> record<?= $rec_count !== 1 ? 's' : '' ?></span>
            <button type="button" class="btn-edit-student"
              onclick="openEditStudent(<?= (int)$st['id'] ?>, '<?= htmlspecialchars(addslashes($st['first_name'] ?? '')) ?>', '<?= htmlspecialchars(addslashes($st['last_name'] ?? '')) ?>', '<?= htmlspecialchars(addslashes($st['email'] ?? '')) ?>')">
              ✏️ Edit
            </button>
            <button type="button" class="btn-del-student"
              onclick="confirmDeleteStudent(<?= (int)$st['id'] ?>, '<?= htmlspecialchars(addslashes($sname)) ?>', <?= $rec_count ?>)">
              🗑 Delete
            </button>
            <span class="expand-icon" onclick="toggleBlock(<?= $st['id'] ?>);event.stopPropagation();">▼</span>
          </div>
        </div>
        <div class="student-records" id="sr_<?= $st['id'] ?>">
          <div class="student-records-inner" id="sri_<?= $st['id'] ?>">
            <?php if (empty($recs)): ?>
              <p class="no-records-msg" id="norec_<?= $st['id'] ?>">No health records yet for this student.</p>
            <?php else: ?>
              <div style="overflow-x:auto;" id="tbl_wrap_<?= $st['id'] ?>">
              <table class="rec-table" id="tbl_<?= $st['id'] ?>">
                <thead>
                  <tr>
                    <th>Date</th><th>Weight (kg)</th><th>Height (cm)</th><th>BMI</th>
                    <th>Blood Pressure</th><th>Temp (°C)</th><th>Heart Rate</th><th>O₂ Sat (%)</th>
                    <th>Notes</th><th>Actions</th>
                  </tr>
                </thead>
                <tbody id="tbody_<?= $st['id'] ?>">
                  <?php foreach ($recs as $r): echo renderRecordRow($r); endforeach; ?>
                </tbody>
              </table>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="no-results-msg" id="jsNoResults" style="display:none;">No students match your search.</p>
  </div>
</main>

<!-- EDIT STUDENT MODAL -->
<div class="modal-overlay" id="editStudentModal">
  <div class="modal" style="max-width:500px;">
    <button class="modal-close" onclick="closeEditStudent()">✕</button>
    <div class="modal-title">✏️ Edit Student Profile</div>
    <div class="form-grid" style="grid-template-columns:1fr 1fr;">
      <div class="form-group">
        <label>First Name *</label>
        <input type="text" id="editStudentFirst" placeholder="e.g. Juan" required>
      </div>
      <div class="form-group">
        <label>Last Name *</label>
        <input type="text" id="editStudentLast" placeholder="e.g. Dela Cruz" required>
      </div>
      <div class="form-group full">
        <label>Email Address</label>
        <input type="email" id="editStudentEmail" placeholder="e.g. student@school.edu">
      </div>
    </div>
    <input type="hidden" id="editStudentId">
    <div style="background:rgba(99,102,241,.08);border:1px solid rgba(99,102,241,.20);border-radius:9px;padding:11px 14px;margin-top:14px;font-size:.78rem;color:rgba(255,255,255,.50);">
      💡 Only the student's name and email are editable here.
    </div>
    <div class="modal-actions">
      <button type="button" class="btn-cancel" onclick="closeEditStudent()">Cancel</button>
      <button type="button" class="btn" id="editStudentSaveBtn" onclick="submitEditStudent()">💾 Save Changes</button>
    </div>
  </div>
</div>

<!-- DELETE STUDENT MODAL -->
<div class="modal-overlay" id="delStudentModal">
  <div class="modal" style="max-width:440px;">
    <button class="modal-close" onclick="closeDelStudent()">✕</button>
    <div class="modal-title" style="color:#fca5a5;">🗑 Delete Student</div>
    <div style="position:relative;z-index:1;">
      <div style="background:rgba(220,50,50,.12);border:1px solid rgba(255,100,100,.22);border-radius:10px;padding:16px 18px;margin-bottom:18px;">
        <div style="font-size:.88rem;color:rgba(255,255,255,.80);line-height:1.6;">
          You are about to permanently delete student<br>
          <strong id="delStudentName" style="color:#fca5a5;font-size:.97rem;"></strong>
        </div>
        <div id="delStudentRecordWarn" style="margin-top:10px;font-size:.80rem;color:#fde047;display:none;">
          ⚠️ This will also delete all <strong id="delStudentRecCount"></strong> health record(s).
        </div>
        <div style="margin-top:10px;font-size:.80rem;color:rgba(255,255,255,.45);">This action <strong style="color:#fca5a5;">cannot be undone</strong>.</div>
      </div>
      <input type="hidden" id="delStudentId">
      <div class="modal-actions">
        <button type="button" class="btn-cancel" onclick="closeDelStudent()">Cancel</button>
        <button type="button" id="delStudentConfirmBtn" onclick="submitDeleteStudent()"
          style="padding:10px 22px;background:linear-gradient(135deg,#b91c1c,#dc2626);border:none;border-radius:9px;color:#fff;font-size:.90rem;font-weight:700;cursor:pointer;">
          🗑 Yes, Delete Student
        </button>
      </div>
    </div>
  </div>
</div>

<!-- EDIT RECORD MODAL -->
<div class="modal-overlay" id="editModal">
  <div class="modal">
    <button class="modal-close" onclick="closeEdit()">✕</button>
    <div class="modal-title">✏️ Edit Health Record</div>
    <input type="hidden" id="edit_record_id">
    <input type="hidden" id="edit_user_id_hidden">
    <div class="form-grid">
      <div class="form-group">
        <label>Record Date *</label>
        <input type="date" id="edit_record_date" required>
      </div>
      <div class="form-group"></div>
      <div class="form-group"></div>
      <div class="sub-label">⚖️ Body Measurements</div>
      <div class="form-group">
        <label>Weight</label>
        <input type="number" id="edit_weight" placeholder="e.g. 58.5" step="0.1" min="1" max="300"
               oninput="calcBMI('edit_weight','edit_height','edit_bmi_display','edit_bmi_val','edit_bmi_cat')">
        <div class="unit">kg</div>
      </div>
      <div class="form-group">
        <label>Height</label>
        <input type="number" id="edit_height" placeholder="e.g. 160" step="0.1" min="50" max="250"
               oninput="calcBMI('edit_weight','edit_height','edit_bmi_display','edit_bmi_val','edit_bmi_cat')">
        <div class="unit">cm</div>
      </div>
      <div class="form-group">
        <label>BMI (auto-calculated)</label>
        <input type="text" id="edit_bmi_display" placeholder="Auto" readonly>
      </div>
      <div class="bmi-preview">
        <span id="edit_bmi_val">—</span>
        <span id="edit_bmi_cat" style="color:rgba(255,255,255,.40);font-size:.76rem;font-weight:400;">Enter weight &amp; height</span>
      </div>
      <div class="sub-label">❤️ Vital Signs</div>
      <div class="form-group">
        <label>Blood Pressure</label>
        <input type="text" id="edit_bp" placeholder="e.g. 120/80">
        <div class="unit">mmHg</div>
      </div>
      <div class="form-group">
        <label>Temperature</label>
        <input type="number" id="edit_temp" placeholder="e.g. 36.6" step="0.1" min="30" max="45">
        <div class="unit">°C</div>
      </div>
      <div class="form-group">
        <label>Heart Rate</label>
        <input type="number" id="edit_hr" placeholder="e.g. 72" min="20" max="300">
        <div class="unit">bpm</div>
      </div>
      <div class="form-group">
        <label>Oxygen Saturation</label>
        <input type="number" id="edit_o2" placeholder="e.g. 98" step="0.1" min="50" max="100">
        <div class="unit">%</div>
      </div>
      <div class="form-group full">
        <label>Notes / Remarks</label>
        <textarea id="edit_notes" placeholder="Additional clinical notes..."></textarea>
      </div>
    </div>
    <div class="modal-actions">
      <button type="button" class="btn-cancel" onclick="closeEdit()">Cancel</button>
      <button type="button" class="btn" id="editSaveBtn" onclick="submitEdit()">💾 Save Changes</button>
    </div>
  </div>
</div>

<script>
// ══════════════════════════════════════════════
//  TOAST
// ══════════════════════════════════════════════
function showToast(msg, type) {
  var tc = document.getElementById('toast-container');
  var t  = document.createElement('div');
  t.className = 'toast ' + (type || 'success');
  t.innerHTML = '<span class="toast-icon">' + (type === 'error' ? '❌' : '✅') + '</span>' + msg;
  tc.appendChild(t);
  setTimeout(function() {
    t.classList.add('hide');
    setTimeout(function() { if (tc.contains(t)) tc.removeChild(t); }, 320);
  }, 3500);
}

// ══════════════════════════════════════════════
//  AJAX helper
// ══════════════════════════════════════════════
async function ajaxPost(data) {
  var fd = new FormData();
  for (var k in data) fd.append(k, data[k] != null ? data[k] : '');
  var r = await fetch(window.location.pathname, { method: 'POST', body: fd });
  if (!r.ok) throw new Error('HTTP ' + r.status);
  return r.json();
}

// ══════════════════════════════════════════════
//  BMI calculator
// ══════════════════════════════════════════════
function calcBMI(wId, hId, dispId, valId, catId) {
  var w = parseFloat(document.getElementById(wId).value);
  var h = parseFloat(document.getElementById(hId).value);
  var disp = document.getElementById(dispId);
  var val  = document.getElementById(valId);
  var cat  = document.getElementById(catId);
  if (w > 0 && h > 0) {
    var hm = h / 100, bmi = Math.round((w / (hm * hm)) * 100) / 100;
    disp.value = bmi; val.textContent = bmi;
    var label, color;
    if (bmi < 18.5)    { label = 'Underweight';     color = '#7dd3fc'; }
    else if (bmi < 25) { label = 'Normal weight ✓'; color = '#86efac'; }
    else if (bmi < 30) { label = 'Overweight';       color = '#fde047'; }
    else               { label = 'Obese';             color = '#fca5a5'; }
    cat.textContent = label; cat.style.color = color;
  } else {
    disp.value = ''; val.textContent = '—';
    cat.textContent = 'Enter weight & height to compute BMI';
    cat.style.color = 'rgba(255,255,255,.40)';
  }
}

// ══════════════════════════════════════════════
//  HELPERS
// ══════════════════════════════════════════════
function escH(v) {
  if (v == null) return '';
  return String(v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function bmiBadge(bmi) {
  if (bmi === null || bmi === '' || bmi == 0) return '—';
  var cls = bmi < 18.5 ? 'badge-blue' : (bmi < 25 ? 'badge-green' : (bmi < 30 ? 'badge-yellow' : 'badge-red'));
  return '<span class="badge ' + cls + '">' + escH(bmi) + '</span>';
}

function safeId(r) {
  var id = parseInt(r.hr_pk, 10);
  return (isNaN(id) || id <= 0) ? 0 : id;
}

function buildRow(r) {
  var rid = safeId(r);
  var uid = parseInt(r.user_id, 10) || 0;
  function val(v, suffix) {
    if (v === null || v === undefined || v === '') return '—';
    return escH(v) + (suffix || '');
  }
  return '<tr id="row_' + rid + '">'
    + '<td>' + val(r.record_date) + '</td>'
    + '<td>' + val(r.weight) + '</td>'
    + '<td>' + val(r.height) + '</td>'
    + '<td>' + bmiBadge(r.bmi) + '</td>'
    + '<td>' + val(r.blood_pressure) + '</td>'
    + '<td>' + val(r.temperature) + '</td>'
    + '<td>' + (r.heart_rate !== null && r.heart_rate !== undefined && r.heart_rate !== '' ? escH(r.heart_rate) + ' bpm' : '—') + '</td>'
    + '<td>' + (r.oxygen_sat !== null && r.oxygen_sat !== undefined && r.oxygen_sat !== '' ? escH(r.oxygen_sat) + '%' : '—') + '</td>'
    + '<td style="max-width:130px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="' + escH(r.notes || '') + '">'
    +   val(r.notes)
    + '</td>'
    + '<td style="white-space:nowrap;">'
    +   '<button class="btn-edit" onclick="openEdit(' + rid + ')">✏️ Edit</button>'
    +   '<button class="btn-delete" onclick="deleteRecord(' + rid + ', ' + uid + ')">🗑</button>'
    + '</td>'
    + '</tr>';
}

var TABLE_THEAD = '<thead><tr>'
  + '<th>Date</th><th>Weight (kg)</th><th>Height (cm)</th><th>BMI</th>'
  + '<th>Blood Pressure</th><th>Temp (°C)</th><th>Heart Rate</th><th>O₂ Sat (%)</th>'
  + '<th>Notes</th><th>Actions</th>'
  + '</tr></thead>';

// ══════════════════════════════════════════════
//  UPDATE RECORD COUNT BADGE
// ══════════════════════════════════════════════
function updateRecordCount(uid) {
  var tbody = document.getElementById('tbody_' + uid);
  var rc    = document.getElementById('rc_' + uid);
  if (!rc) return;
  var count = tbody ? tbody.querySelectorAll('tr').length : 0;
  rc.textContent = count + ' record' + (count !== 1 ? 's' : '');
}

// ══════════════════════════════════════════════
//  RESET ADD FORM
// ══════════════════════════════════════════════
function resetAddForm() {
  document.getElementById('add_user_id').value = '';
  var today = new Date();
  var yyyy  = today.getFullYear();
  var mm    = String(today.getMonth() + 1).padStart(2, '0');
  var dd    = String(today.getDate()).padStart(2, '0');
  document.querySelector('#addForm [name="record_date"]').value = yyyy + '-' + mm + '-' + dd;
  document.querySelectorAll('#addForm input[type="number"], #addForm input[type="text"], #addForm textarea').forEach(function(el) { el.value = ''; });
  document.getElementById('w_bmi_display').value = '';
  document.getElementById('w_bmi_val').textContent = '—';
  document.getElementById('w_bmi_cat').textContent = 'Enter weight & height to compute BMI';
  document.getElementById('w_bmi_cat').style.color = 'rgba(255,255,255,.40)';
}

// ══════════════════════════════════════════════
//  ENSURE TABLE EXISTS FOR A STUDENT BLOCK
// ══════════════════════════════════════════════
function ensureTable(uid) {
  var inner = document.getElementById('sri_' + uid);
  if (!inner) return null;
  var noRec = document.getElementById('norec_' + uid);
  if (noRec) noRec.remove();
  var tbody = document.getElementById('tbody_' + uid);
  if (tbody) return tbody;
  var wrap = document.createElement('div');
  wrap.style.overflowX = 'auto';
  wrap.id = 'tbl_wrap_' + uid;
  var table = document.createElement('table');
  table.className = 'rec-table';
  table.id = 'tbl_' + uid;
  table.innerHTML = TABLE_THEAD + '<tbody id="tbody_' + uid + '"></tbody>';
  wrap.appendChild(table);
  inner.appendChild(wrap);
  return document.getElementById('tbody_' + uid);
}

// ══════════════════════════════════════════════
//  INJECT RECORD INTO DOM
// ══════════════════════════════════════════════
function injectRecordRow(uid, record, student) {
  var rid = safeId(record);
  if (rid === 0) {
    showToast('Record saved but could not display it inline — please refresh the page.', 'error');
    return;
  }

  var studentList = document.getElementById('studentList');
  var emptyMsg = document.getElementById('emptyMsg');
  if (emptyMsg) emptyMsg.style.display = 'none';

  var block = document.getElementById('sb_' + uid);

  if (!block) {
    var firstName = '', lastName = '', email = '';
    if (student) { firstName = student.first_name || ''; lastName = student.last_name || ''; email = student.email || ''; }
    if (!firstName && !lastName) {
      var selOpt = document.querySelector('#add_user_id option[value="' + uid + '"]');
      if (selOpt) { var parts = selOpt.textContent.trim().split(','); lastName = (parts[0]||'').trim(); firstName = (parts[1]||'').trim(); }
    }
    var displayName = lastName + ', ' + firstName;
    var fullName    = firstName + ' ' + lastName;
    var initLetter  = ((firstName || lastName || 'S').charAt(0)).toUpperCase();
    var safeFirst   = firstName.replace(/\\/g,'\\\\').replace(/'/g,"\\'");
    var safeLast    = lastName.replace(/\\/g,'\\\\').replace(/'/g,"\\'");
    var safeEmail   = email.replace(/\\/g,'\\\\').replace(/'/g,"\\'");
    var safeName    = displayName.replace(/\\/g,'\\\\').replace(/'/g,"\\'");

    var blockHTML = '<div class="student-block open" id="sb_' + uid + '"'
      + ' data-name="' + escH((displayName + ' ' + fullName).toLowerCase()) + '"'
      + ' data-firstname="' + escH(firstName) + '"'
      + ' data-lastname="'  + escH(lastName)  + '"'
      + ' data-email="'     + escH(email)     + '"'
      + ' data-uid="'       + uid             + '">'
      + '<div class="student-header" onclick="toggleBlock(' + uid + ')">'
      +   '<div class="student-name">'
      +     '<span class="init-dot">' + escH(initLetter) + '</span>'
      +     '<span class="sname-text" data-original="' + escH(displayName) + '">' + escH(displayName) + '</span>'
      +   '</div>'
      +   '<div style="display:flex;align-items:center;gap:8px;" onclick="event.stopPropagation()">'
      +     '<span class="record-count" id="rc_' + uid + '">0 records</span>'
      +     '<button type="button" class="btn-edit-student"'
      +       ' onclick="openEditStudent(' + uid + ',\'' + safeFirst + '\',\'' + safeLast + '\',\'' + safeEmail + '\')">'
      +       '✏️ Edit'
      +     '</button>'
      +     '<button type="button" class="btn-del-student"'
      +       ' onclick="confirmDeleteStudent(' + uid + ',\'' + safeName + '\',0)">'
      +       '🗑 Delete'
      +     '</button>'
      +     '<span class="expand-icon" onclick="toggleBlock(' + uid + ');event.stopPropagation();">▼</span>'
      +   '</div>'
      + '</div>'
      + '<div class="student-records" id="sr_' + uid + '">'
      +   '<div class="student-records-inner" id="sri_' + uid + '"></div>'
      + '</div>'
      + '</div>';

    studentList.insertAdjacentHTML('afterbegin', blockHTML);
    block = document.getElementById('sb_' + uid);

    if (!document.querySelector('#dropdownFilter option[value="' + uid + '"]')) {
      var fOpt = document.createElement('option');
      fOpt.value = uid;
      fOpt.textContent = lastName + ', ' + firstName;
      document.getElementById('dropdownFilter').appendChild(fOpt);
    }
  }

  if (!block.classList.contains('open')) block.classList.add('open');

  var tbody = ensureTable(uid);
  if (!tbody) return;

  var tmp = document.createElement('tbody');
  tmp.innerHTML = buildRow(record);
  var newTr = tmp.firstElementChild;
  tbody.insertBefore(newTr, tbody.firstChild);

  updateRecordCount(uid);
  requestAnimationFrame(function() {
    newTr.classList.add('row-flash');
    newTr.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  });
  refreshVisibleCount();
}

// ══════════════════════════════════════════════
//  ADD RECORD — SUBMIT
// ══════════════════════════════════════════════
document.getElementById('addForm').addEventListener('submit', async function(e) {
  e.preventDefault();
  var btn = document.getElementById('addBtn');
  btn.disabled = true; btn.classList.add('btn-loading');

  var fd  = new FormData(this);
  var obj = { action: 'add' };
  fd.forEach(function(v, k) { obj[k] = v; });

  try {
    var res = await ajaxPost(obj);
    if (res.success) {
      if (!res.record || safeId(res.record) === 0) {
        showToast('Saved! Please refresh to see the new record.', 'success');
      } else {
        showToast(res.message);
        injectRecordRow(parseInt(obj.user_id), res.record, res.student || null);
      }
      resetAddForm();
    } else {
      showToast(res.message, 'error');
    }
  } catch(err) {
    showToast('Network error: ' + err.message, 'error');
  }

  btn.disabled = false; btn.classList.remove('btn-loading');
});

// ══════════════════════════════════════════════
//  DELETE RECORD
// ══════════════════════════════════════════════
async function deleteRecord(rid, uid) {
  rid = parseInt(rid, 10);
  if (!rid || rid <= 0) {
    showToast('Cannot delete: invalid record ID. Try refreshing the page.', 'error');
    return;
  }
  if (!confirm('Delete this health record?')) return;
  try {
    var res = await ajaxPost({ action: 'delete', record_id: rid });
    if (res.success) {
      showToast(res.message);
      var row = document.getElementById('row_' + rid);
      if (row) {
        row.style.opacity = '0';
        row.style.transition = 'opacity .3s';
        setTimeout(function() {
          row.remove();
          updateRecordCount(uid);
          var tbody = document.getElementById('tbody_' + uid);
          if (tbody && tbody.querySelectorAll('tr').length === 0) {
            var inner = document.getElementById('sri_' + uid);
            if (inner) inner.innerHTML = '<p class="no-records-msg" id="norec_' + uid + '">No health records yet for this student.</p>';
          }
        }, 320);
      }
    } else { showToast(res.message, 'error'); }
  } catch(err) { showToast('Network error: ' + err.message, 'error'); }
}

// ══════════════════════════════════════════════
//  EDIT RECORD MODAL
// ══════════════════════════════════════════════
async function openEdit(rid) {
  rid = parseInt(rid, 10);
  if (!rid || rid <= 0) { showToast('Cannot edit: invalid record ID.', 'error'); return; }
  document.getElementById('editModal').classList.add('active');
  document.body.style.overflow = 'hidden';
  try {
    var res = await ajaxPost({ action: 'get_record', record_id: rid });
    if (!res.success) { showToast('Failed to load record.', 'error'); closeEdit(); return; }
    var rec = res.record;
    document.getElementById('edit_record_id').value      = rec.hr_pk       || rid;
    document.getElementById('edit_user_id_hidden').value = rec.user_id     || '';
    document.getElementById('edit_record_date').value    = rec.record_date || '';
    document.getElementById('edit_weight').value         = rec.weight      != null ? rec.weight      : '';
    document.getElementById('edit_height').value         = rec.height      != null ? rec.height      : '';
    document.getElementById('edit_bp').value             = rec.blood_pressure || '';
    document.getElementById('edit_temp').value           = rec.temperature != null ? rec.temperature : '';
    document.getElementById('edit_hr').value             = rec.heart_rate  != null ? rec.heart_rate  : '';
    document.getElementById('edit_o2').value             = rec.oxygen_sat  != null ? rec.oxygen_sat  : '';
    document.getElementById('edit_notes').value          = rec.notes       || '';
    calcBMI('edit_weight','edit_height','edit_bmi_display','edit_bmi_val','edit_bmi_cat');
    if ((!rec.weight || !rec.height) && rec.bmi) {
      document.getElementById('edit_bmi_display').value   = rec.bmi;
      document.getElementById('edit_bmi_val').textContent = rec.bmi;
    }
  } catch(err) {
    showToast('Network error loading record.', 'error');
    closeEdit();
  }
}

function closeEdit() {
  document.getElementById('editModal').classList.remove('active');
  document.body.style.overflow = '';
}

async function submitEdit() {
  var btn = document.getElementById('editSaveBtn');
  btn.disabled = true; btn.classList.add('btn-loading');
  var rid = parseInt(document.getElementById('edit_record_id').value, 10);
  try {
    var res = await ajaxPost({
      action:         'edit',
      record_id:      rid,
      record_date:    document.getElementById('edit_record_date').value,
      weight:         document.getElementById('edit_weight').value,
      height:         document.getElementById('edit_height').value,
      blood_pressure: document.getElementById('edit_bp').value,
      temperature:    document.getElementById('edit_temp').value,
      heart_rate:     document.getElementById('edit_hr').value,
      oxygen_sat:     document.getElementById('edit_o2').value,
      notes:          document.getElementById('edit_notes').value,
    });
    if (res.success) {
      showToast(res.message);
      closeEdit();
      var row = document.getElementById('row_' + rid);
      if (row) {
        var tmp = document.createElement('tbody');
        tmp.innerHTML = buildRow(res.record);
        var newRow = tmp.firstElementChild;
        row.parentNode.replaceChild(newRow, row);
        requestAnimationFrame(function() { newRow.classList.add('row-flash'); });
      }
    } else { showToast(res.message, 'error'); }
  } catch(err) { showToast('Network error: ' + err.message, 'error'); }
  btn.disabled = false; btn.classList.remove('btn-loading');
}

// ══════════════════════════════════════════════
//  EDIT STUDENT MODAL
// ══════════════════════════════════════════════
function openEditStudent(uid, firstName, lastName, email) {
  document.getElementById('editStudentId').value    = uid;
  document.getElementById('editStudentFirst').value = firstName;
  document.getElementById('editStudentLast').value  = lastName;
  document.getElementById('editStudentEmail').value = email;
  document.getElementById('editStudentModal').classList.add('active');
  document.body.style.overflow = 'hidden';
}
function closeEditStudent() {
  document.getElementById('editStudentModal').classList.remove('active');
  document.body.style.overflow = '';
}

async function submitEditStudent() {
  var btn = document.getElementById('editStudentSaveBtn');
  btn.disabled = true; btn.classList.add('btn-loading');
  var uid       = document.getElementById('editStudentId').value;
  var firstName = document.getElementById('editStudentFirst').value.trim();
  var lastName  = document.getElementById('editStudentLast').value.trim();
  var email     = document.getElementById('editStudentEmail').value.trim();
  if (!firstName || !lastName) {
    showToast('First name and last name are required.', 'error');
    btn.disabled = false; btn.classList.remove('btn-loading');
    return;
  }
  try {
    var res = await ajaxPost({ action:'edit_student', edit_user_id:uid, edit_first_name:firstName, edit_last_name:lastName, edit_email:email });
    if (res.success) {
      showToast(res.message);
      closeEditStudent();
      var block = document.getElementById('sb_' + uid);
      if (block) {
        var newName = lastName + ', ' + firstName;
        var newFull = firstName + ' ' + lastName;
        var nameEl  = block.querySelector('.sname-text');
        var initEl  = block.querySelector('.init-dot');
        if (nameEl) { nameEl.textContent = newName; nameEl.setAttribute('data-original', newName); }
        if (initEl)   initEl.textContent = firstName.charAt(0).toUpperCase();
        block.setAttribute('data-name',      (newName + ' ' + newFull).toLowerCase());
        block.setAttribute('data-firstname',  firstName);
        block.setAttribute('data-lastname',   lastName);
        block.setAttribute('data-email',      email);
        var safeFirst = firstName.replace(/\\/g,'\\\\').replace(/'/g,"\\'");
        var safeLast  = lastName.replace(/\\/g,'\\\\').replace(/'/g,"\\'");
        var safeEmail = email.replace(/\\/g,'\\\\').replace(/'/g,"\\'");
        var safeName  = newName.replace(/\\/g,'\\\\').replace(/'/g,"\\'");
        var tbody     = document.getElementById('tbody_' + uid);
        var recCount  = tbody ? tbody.querySelectorAll('tr').length : 0;
        var editBtn   = block.querySelector('.btn-edit-student');
        if (editBtn) editBtn.setAttribute('onclick', "openEditStudent(" + uid + ",'" + safeFirst + "','" + safeLast + "','" + safeEmail + "')");
        var delBtn = block.querySelector('.btn-del-student');
        if (delBtn) delBtn.setAttribute('onclick', "confirmDeleteStudent(" + uid + ",'" + safeName + "'," + recCount + ")");
      }
      var opt  = document.querySelector('#add_user_id option[value="' + uid + '"]');
      if (opt)  opt.textContent = lastName + ', ' + firstName;
      var optF = document.querySelector('#dropdownFilter option[value="' + uid + '"]');
      if (optF) optF.textContent = lastName + ', ' + firstName;
    } else { showToast(res.message, 'error'); }
  } catch(err) { showToast('Network error: ' + err.message, 'error'); }
  btn.disabled = false; btn.classList.remove('btn-loading');
}

// ══════════════════════════════════════════════
//  DELETE STUDENT MODAL
// ══════════════════════════════════════════════
function confirmDeleteStudent(uid, name, recCount) {
  document.getElementById('delStudentId').value = uid;
  document.getElementById('delStudentName').textContent = name;
  var warn = document.getElementById('delStudentRecordWarn');
  if (recCount > 0) { document.getElementById('delStudentRecCount').textContent = recCount; warn.style.display = 'block'; }
  else warn.style.display = 'none';
  document.getElementById('delStudentModal').classList.add('active');
  document.body.style.overflow = 'hidden';
}
function closeDelStudent() {
  document.getElementById('delStudentModal').classList.remove('active');
  document.body.style.overflow = '';
}

async function submitDeleteStudent() {
  var btn = document.getElementById('delStudentConfirmBtn');
  btn.disabled = true; btn.classList.add('btn-loading');
  var uid = document.getElementById('delStudentId').value;
  try {
    var res = await ajaxPost({ action: 'delete_student', del_user_id: uid });
    if (res.success) {
      showToast(res.message);
      closeDelStudent();
      var block = document.getElementById('sb_' + uid);
      if (block) { block.classList.add('removing'); setTimeout(function() { block.remove(); refreshVisibleCount(); }, 350); }
      var opt  = document.querySelector('#add_user_id option[value="' + uid + '"]');
      if (opt)  opt.remove();
      var optF = document.querySelector('#dropdownFilter option[value="' + uid + '"]');
      if (optF) optF.remove();
    } else { showToast(res.message, 'error'); }
  } catch(err) { showToast('Network error: ' + err.message, 'error'); }
  btn.disabled = false; btn.classList.remove('btn-loading');
}

// ══════════════════════════════════════════════
//  REFRESH VISIBLE COUNT
// ══════════════════════════════════════════════
function refreshVisibleCount() {
  var visible   = document.querySelectorAll('#studentList .student-block:not([data-hidden="true"]):not(.removing)').length;
  var counter   = document.getElementById('visibleCount');
  var noResults = document.getElementById('jsNoResults');
  if (counter)  counter.textContent = visible;
  if (noResults) noResults.style.display = (visible === 0) ? 'block' : 'none';
  var meta = document.getElementById('searchMeta');
  if (meta) meta.style.display = 'block';
}

// ══════════════════════════════════════════════
//  TOGGLE ACCORDION
// ══════════════════════════════════════════════
function toggleBlock(uid) {
  var el = document.getElementById('sb_' + uid);
  if (el) el.classList.toggle('open');
}

// ══════════════════════════════════════════════
//  LIVE SEARCH
// ══════════════════════════════════════════════
(function() {
  var input      = document.getElementById('liveSearch');
  var clearBtn   = document.getElementById('clearSearch');
  var noResults  = document.getElementById('jsNoResults');
  var searchMeta = document.getElementById('searchMeta');
  var dropdown   = document.getElementById('dropdownFilter');
  if (!input) return;

  function getBlocks() { return document.querySelectorAll('#studentList .student-block'); }

  function highlight(el, term) {
    var nameEl = el.querySelector('.sname-text');
    if (!nameEl) return;
    var original = nameEl.getAttribute('data-original') || nameEl.textContent;
    nameEl.setAttribute('data-original', original);
    if (!term) { nameEl.textContent = original; return; }
    var escaped = term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    nameEl.innerHTML = original.replace(new RegExp('(' + escaped + ')', 'gi'), '<mark>$1</mark>');
  }

  function doSearch() {
    var term   = input.value.trim().toLowerCase();
    var blocks = getBlocks();
    var count  = 0;
    if (term && dropdown) dropdown.value = '';
    blocks.forEach(function(block) {
      var name  = block.getAttribute('data-name') || '';
      var match = !term || name.indexOf(term) !== -1;
      block.setAttribute('data-hidden', match ? 'false' : 'true');
      block.style.display = match ? '' : 'none';
      if (match) { count++; highlight(block, term); }
      else highlight(block, '');
    });
    var counter = document.getElementById('visibleCount');
    if (counter) counter.textContent = count;
    if (searchMeta) searchMeta.style.display = 'block';
    if (noResults)  noResults.style.display = (count === 0) ? 'block' : 'none';
  }

  input.addEventListener('input', doSearch);
  if (clearBtn) {
    clearBtn.addEventListener('click', function() { input.value = ''; doSearch(); input.focus(); });
  }
  input.addEventListener('keydown', function(e) {
    if (e.key === 'Enter') { document.getElementById('filterForm').submit(); }
  });
  doSearch();
})();

// ══════════════════════════════════════════════
//  KEYBOARD / CLICK CLOSE MODALS
// ══════════════════════════════════════════════
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') { closeEdit(); closeDelStudent(); closeEditStudent(); }
});
document.getElementById('editModal').addEventListener('click', function(e) { if (e.target === this) closeEdit(); });
document.getElementById('delStudentModal').addEventListener('click', function(e) { if (e.target === this) closeDelStudent(); });
document.getElementById('editStudentModal').addEventListener('click', function(e) { if (e.target === this) closeEditStudent(); });

// ══════════════════════════════════════════════
//  CANVAS BACKGROUND
// ══════════════════════════════════════════════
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
</body>
</html>