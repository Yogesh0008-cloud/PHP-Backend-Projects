<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/database.php';
$pdo = database();
require_once __DIR__ . '/../config/auth.php';
require_login($pdo);
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403); exit('Invalid CSRF token');
    }
    $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $newRole = (string)($_POST['role'] ?? '');
    if (!$userId || !in_array($newRole, ['admin', 'staff'], true)) {
        http_response_code(400); exit('Invalid user or role.');
    }
    if ($userId === (int)$_SESSION['user_id']) {
        http_response_code(400); exit('You cannot change your own role here.');
    }
    $q = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $q->execute([$userId]);
    $target = $q->fetch();
    if (!$target) { http_response_code(404); exit('User not found.'); }
    if ($target['role'] === 'admin' && $newRole === 'staff') {
        $admins = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
        if ($admins <= 1) { http_response_code(409); exit('The last administrator cannot be demoted.'); }
    }
    $q = $pdo->prepare('UPDATE users SET role = ? WHERE id = ?');
    $q->execute([$newRole, $userId]);
    header('Location: admin-dashboard.php', true, 303); exit;
}
$products = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
$lowStock = (int)$pdo->query('SELECT COUNT(*) FROM products WHERE quantity <= reorder_level')->fetchColumn();
$totalUnits = (int)$pdo->query('SELECT COALESCE(SUM(quantity), 0) FROM products')->fetchColumn();
$movements = (int)$pdo->query('SELECT COUNT(*) FROM stock_movements')->fetchColumn();
$users = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$admins = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
$staff = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'staff'")->fetchColumn();
$accounts = $pdo->query('SELECT id, email, role, created_at FROM users ORDER BY id DESC')->fetchAll();
function h(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Inventory Admin Dashboard</title>
<style>
body{font:16px system-ui;max-width:1100px;margin:32px auto;padding:0 16px;color:#182230;background:#f6f8fb}
header,.panel,.stat{background:#fff;border:1px solid #e1e7ef;border-radius:12px;padding:18px;margin:14px 0}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px}.stat strong{display:block;font-size:28px}
table{width:100%;border-collapse:collapse;background:#fff}th,td{text-align:left;padding:12px;border-bottom:1px solid #e5eaf0}
button,select{padding:8px 10px}a{color:#175cd3}

*{box-sizing:border-box}body{font-family:system-ui,sans-serif;max-width:1180px;margin:28px auto;padding:0 18px;color:#172033;background:#f4f7fb;line-height:1.55}h1{font-size:clamp(1.6rem,4vw,2.2rem)}h2{font-size:1.2rem}input,select,button{font:inherit;border:1px solid #cbd5e1;border-radius:8px;padding:10px 12px;max-width:100%}input:focus,select:focus{outline:3px solid #bfdbfe;border-color:#2563eb}button{background:#1d4ed8;color:white;border-color:#1d4ed8;font-weight:600;cursor:pointer}button:hover{background:#1e40af}a{color:#1d4ed8;text-decoration:none}a:hover{text-decoration:underline}table{width:100%;border-collapse:collapse;background:white;border-radius:10px;overflow:hidden}th,td{padding:12px;text-align:left;border-bottom:1px solid #e5eaf0;vertical-align:top}th{background:#edf2f8;color:#344256}section,.panel,header,.stat{background:white;border:1px solid #e2e8f0;border-radius:12px;padding:18px;margin:16px 0;box-shadow:0 2px 8px rgba(15,23,42,.04)}.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:12px}.stat strong{display:block;font-size:1.8rem}form[method=get]{display:flex;gap:8px;align-items:center;flex-wrap:wrap}form[method=get] input{flex:1;min-width:150px}nav{display:flex;gap:14px;flex-wrap:wrap;padding:8px 0}.low{color:#b42318;font-weight:700}button:focus-visible,a:focus-visible{outline:3px solid #93c5fd;outline-offset:2px}@media(max-width:640px){body{margin:12px auto;padding:0 12px}section,.panel,header{padding:13px}table{display:block;overflow-x:auto;white-space:nowrap}input,select{width:100%}}
</style>
<header><h1>Inventory — Admin Dashboard</h1><nav><a href="index.php">Inventory</a></nav><p><a href="index.php">Back to Inventory Management</a></p></header>
<div class="stats">
<div class="stat">Products<strong><?= $products ?></strong></div>
<div class="stat">Low-stock products<strong><?= $lowStock ?></strong></div>
<div class="stat">Total units<strong><?= $totalUnits ?></strong></div>
<div class="stat">Stock movements<strong><?= $movements ?></strong></div>
<div class="stat">User accounts<strong><?= $users ?></strong></div>
<div class="stat">Administrators<strong><?= $admins ?></strong></div>
<div class="stat">Staff<strong><?= $staff ?></strong></div>
</div>
<section class="panel"><h2>User management</h2><p>Change another account's role. You cannot change your own role or demote the last administrator.</p>
<table><thead><tr><th>Email</th><th>Role</th><th>Registered</th><th>Update role</th></tr></thead><tbody>
<?php foreach ($accounts as $account): ?><tr><td><?=h($account['email'])?></td><td><?=h($account['role'])?></td><td><?=h($account['created_at'])?></td><td>
<?php if ((int)$account['id'] !== (int)$_SESSION['user_id']): ?>
<form method="post" onsubmit="return confirm(&quot;Save this role change?&quot;)"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="user_id" value="<?=(int)$account['id']?>"><select name="role"><option value="staff" <?=$account['role']==='staff'?'selected':''?>>Staff</option><option value="admin" <?=$account['role']==='admin'?'selected':''?>>Admin</option></select><button>Save</button></form>
<?php else: ?>Current account<?php endif; ?>
</td></tr><?php endforeach; ?>
</tbody></table></section></html>
