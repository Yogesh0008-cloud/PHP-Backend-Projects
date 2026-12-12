<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/database.php';
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$pdo = database();
require_once __DIR__ . '/../config/auth.php';
require_login($pdo);
$isAdmin = ($_SESSION['user_role'] ?? 'staff') === 'admin';
$userId = (int)$_SESSION['user_id'];
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Invalid CSRF token'); }
    $action = $_POST['action'] ?? 'create';
    if (in_array($action, ['update', 'delete'], true)) require_role('admin');
    if ($action === 'delete') {
        $q = $pdo->prepare('DELETE FROM students WHERE id = ?'); $q->execute([(int)$_POST['id']]);
    } else {
        $name = trim((string)($_POST['full_name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190 || mb_strlen($phone) > 30) {
            $message = 'Please enter valid student details.';
        } elseif ($action === 'update') {
            $q = $pdo->prepare('UPDATE students SET full_name=?, email=?, phone=? WHERE id=?');
            $q->execute([$name,$email,$phone ?: null,(int)$_POST['id']]);
        } else {
            $q = $pdo->prepare('INSERT INTO students(full_name,email,phone,created_by) VALUES(?,?,?,?)');
            try { $q->execute([$name,$email,$phone ?: null,$userId]); } catch (PDOException $ex) { $message = $ex->getCode()==='23000' ? 'Email already exists.' : 'Database error.'; }
        }
    }
    if ($message === '') { header('Location: '.$_SERVER['PHP_SELF'], true, 303); exit; }
}
$edit = null;
if (isset($_GET['edit'])) {
    if (!$isAdmin) { http_response_code(403); exit('Only administrators can edit student records.'); }
    $q=$pdo->prepare('SELECT * FROM students WHERE id=?'); $q->execute([(int)$_GET['edit']]); $edit=$q->fetch() ?: null;
}
$search = trim((string)($_GET['q'] ?? ''));
$from = (string)($_GET['from'] ?? '');
$to = (string)($_GET['to'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$validDate = static fn(string $date): bool => $date === '' || (bool)preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $date);
if (!$validDate($from) || !$validDate($to) || ($from !== '' && $to !== '' && $from > $to)) { http_response_code(400); exit('Invalid date range.'); }
$where = []; $params = [];
if (!$isAdmin) { $where[] = 's.created_by = ?'; $params[] = $userId; }
if ($search !== '') { $where[] = '(s.full_name LIKE ? OR s.email LIKE ? OR s.phone LIKE ?)'; $term = '%'.$search.'%'; array_push($params,$term,$term,$term); }
if ($from !== '') { $where[] = 's.created_at >= ?'; $params[] = $from.' 00:00:00'; }
if ($to !== '') { $where[] = 's.created_at < DATE_ADD(?, INTERVAL 1 DAY)'; $params[] = $to; }
$filterSql = $where ? ' WHERE '.implode(' AND ',$where) : '';
$count = $pdo->prepare('SELECT COUNT(*) FROM students s'.$filterSql); $count->execute($params); $totalRows = (int)$count->fetchColumn();
$totalPages = max(1,(int)ceil($totalRows/$perPage)); $page = min($page,$totalPages);
$sql = 'SELECT s.*,u.email AS creator_email FROM students s LEFT JOIN users u ON u.id=s.created_by'.$filterSql.' ORDER BY s.id DESC LIMIT '.$perPage.' OFFSET '.(($page-1)*$perPage);
$q=$pdo->prepare($sql); $q->execute($params); $rows=$q->fetchAll();
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Student Management</title><link rel="stylesheet" href="assets/app.css">
<style>body{font:16px system-ui;max-width:1000px;margin:30px auto;padding:0 16px}input,button{padding:9px;margin:4px}table{width:100%;border-collapse:collapse}td,th{padding:9px;border-bottom:1px solid #ddd}button{cursor:pointer}
*{box-sizing:border-box}body{font-family:system-ui,sans-serif;max-width:1180px;margin:28px auto;padding:0 18px;color:#172033;background:#f4f7fb;line-height:1.55}h1{font-size:clamp(1.6rem,4vw,2.2rem)}h2{font-size:1.2rem}input,select,button{font:inherit;border:1px solid #cbd5e1;border-radius:8px;padding:10px 12px;max-width:100%}input:focus,select:focus{outline:3px solid #bfdbfe;border-color:#2563eb}button{background:#1d4ed8;color:white;border-color:#1d4ed8;font-weight:600;cursor:pointer}button:hover{background:#1e40af}a{color:#1d4ed8;text-decoration:none}a:hover{text-decoration:underline}table{width:100%;border-collapse:collapse;background:white;border-radius:10px;overflow:hidden}th,td{padding:12px;text-align:left;border-bottom:1px solid #e5eaf0;vertical-align:top}th{background:#edf2f8;color:#344256}section,.panel,header,.stat{background:white;border:1px solid #e2e8f0;border-radius:12px;padding:18px;margin:16px 0;box-shadow:0 2px 8px rgba(15,23,42,.04)}.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:12px}.stat strong{display:block;font-size:1.8rem}form[method=get]{display:flex;gap:8px;align-items:center;flex-wrap:wrap}form[method=get] input{flex:1;min-width:150px}nav{display:flex;gap:14px;flex-wrap:wrap;padding:8px 0}.low{color:#b42318;font-weight:700}button:focus-visible,a:focus-visible{outline:3px solid #93c5fd;outline-offset:2px}@media(max-width:640px){body{margin:12px auto;padding:0 12px}section,.panel,header{padding:13px}table{display:block;overflow-x:auto;white-space:nowrap}input,select{width:100%}}
</style>
<header class="topbar"><div><header><h1>Student Management System</h1><nav><a href="index.php">Records</a><?php if($isAdmin):?><a href="admin-dashboard.php">Admin dashboard</a><?php endif;?></nav></header><p class="muted">Manage student records securely.</p></div><span class="notice"><?= $isAdmin ? "Administrator view" : "Staff view" ?></span></header><?php if($message!==""):?><p class="error" role="alert"><?=e($message)?></p><?php endif;?>
<p><?= $isAdmin ? 'Administrator: viewing all student records.' : 'Staff: viewing only records you created.' ?></p>
<section class="panel"><h2><?=$edit ? "Edit student" : "Add a student"?></h2><form class="toolbar" method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="<?=$edit?'update':'create'?>"><?php if($edit):?><input type="hidden" name="id" value="<?=(int)$edit['id']?>"><?php endif;?>
<input name="full_name" placeholder="Full name" maxlength="120" required value="<?=e((string)($edit['full_name']??''))?>">
<input type="email" name="email" placeholder="Email" required value="<?=e((string)($edit['email']??''))?>">
<input name="phone" placeholder="Phone" maxlength="30" value="<?=e((string)($edit['phone']??''))?>"><button><?= $edit?'Update':'Add student' ?></button></form>
<section class="panel"><h2>Find students</h2><form method="get" class="toolbar"><input name="q" placeholder="Search name, email or phone" value="<?=e($search)?>"><label>From <input type="date" name="from" value="<?=e($from)?>"></label><label>To <input type="date" name="to" value="<?=e($to)?>"></label><button>Filter</button> <a href="<?=e($_SERVER['PHP_SELF'])?>">Clear</a></form><p class="muted">Showing <?=count($rows)?> of <?=$totalRows?> students · Page <?=$page?> of <?=$totalPages?></p><div class="table-wrap"><table><tr><th>Name</th><th>Email</th><th>Phone</th><th>Created by</th><?php if($isAdmin):?><th>Actions</th><?php endif;?></tr>
<?php foreach($rows as $r):?><tr><td><?=e($r['full_name'])?></td><td><?=e($r['email'])?></td><td><?=e((string)$r['phone'])?></td><td><?=e((string)($r['creator_email'] ?? 'Legacy record'))?></td><?php if($isAdmin):?><td><a href="?edit=<?=(int)$r['id']?>">Edit</a>
<form method="post" class="inline-form" onsubmit="return confirm('Delete this student record?')"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button>Delete</button></form></td><?php endif;?></tr><?php endforeach;?></table></div>
<nav class="pagination"><?php if($page>1):?><a href="?<?=e(http_build_query(array_merge($_GET,['page'=>$page-1])))?>">Previous</a><?php endif;?> <?php if($page<$totalPages):?><a href="?<?=e(http_build_query(array_merge($_GET,['page'=>$page+1])))?>">Next</a><?php endif;?></nav></section>
<script>document.querySelectorAll("form[method=post] input[name=full_name]").forEach(function(el){el.minLength=2;});</script></body></html>
