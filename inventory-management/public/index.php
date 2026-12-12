<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/database.php';
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$pdo=database();
require_once __DIR__ . '/../config/auth.php';
require_login($pdo);
$isAdmin = ($_SESSION['user_role'] ?? 'staff') === 'admin';
$userId = (int)$_SESSION['user_id'];
$message='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??''))){http_response_code(403);exit('Invalid CSRF token');}
 $action=$_POST['action']??'create';
 if(in_array($action,['update','delete'],true)) require_role('admin');
 try {
  if($action==='delete'){ $q=$pdo->prepare('DELETE FROM products WHERE id=?');$q->execute([(int)$_POST['id']]);}
  elseif($action==='stock'){
   $id=filter_var($_POST['product_id']??null,FILTER_VALIDATE_INT);$qty=filter_var($_POST['quantity']??null,FILTER_VALIDATE_INT);$type=(string)($_POST['movement_type']??'');$note=trim((string)($_POST['note']??''));
   if(!$id||!$qty||$qty<1||$qty>1000000||!in_array($type,['IN','OUT'],true)||mb_strlen($note)>255) throw new InvalidArgumentException('Invalid stock movement.');
   $pdo->beginTransaction();
   $sql='SELECT quantity FROM products WHERE id=?'.($isAdmin?'':' AND created_by=?').' FOR UPDATE';
   $q=$pdo->prepare($sql);$q->execute($isAdmin?[$id]:[$id,$userId]);$p=$q->fetch();
   if(!$p)throw new InvalidArgumentException('Product not found or you do not have access.');
   $current=(int)$p['quantity'];
   if($type==='OUT'&&$qty>$current)throw new InvalidArgumentException('Insufficient stock.');
   $new=$type==='IN'?$current+$qty:$current-$qty;$q=$pdo->prepare('UPDATE products SET quantity=? WHERE id=?');$q->execute([$new,$id]);
   $q=$pdo->prepare('INSERT INTO stock_movements(product_id,movement_type,quantity,note,created_by) VALUES(?,?,?,?,?)');$q->execute([$id,$type,$qty,$note?:null,$userId]);$pdo->commit();
  } else {
   $sku=strtoupper(trim((string)($_POST['sku']??'')));$name=trim((string)($_POST['product_name']??''));$price=filter_var($_POST['unit_price']??null,FILTER_VALIDATE_FLOAT);$level=filter_var($_POST['reorder_level']??5,FILTER_VALIDATE_INT);
   if($sku===''||mb_strlen($sku)>64||$name===''||mb_strlen($name)>160||$price===false||$price<0||$level===false||$level<0)throw new InvalidArgumentException('Enter valid product details.');
   if($action==='update'){$q=$pdo->prepare('UPDATE products SET sku=?,product_name=?,unit_price=?,reorder_level=? WHERE id=?');$q->execute([$sku,$name,$price,$level,(int)$_POST['id']]);}
   else{$q=$pdo->prepare('INSERT INTO products(sku,product_name,unit_price,reorder_level,created_by) VALUES(?,?,?,?,?)');$q->execute([$sku,$name,$price,$level,$userId]);}
  }
  header('Location: '.$_SERVER['PHP_SELF'],true,303);exit;
 } catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$message=$ex instanceof InvalidArgumentException?$ex->getMessage():'Database operation failed.';}
}
$search=trim((string)($_GET['q']??'')); $from=(string)($_GET['from']??''); $to=(string)($_GET['to']??'');
$page=max(1,(int)($_GET['page']??1)); $perPage=10;
$validDate=static fn(string $date):bool=>$date===''||(bool)preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$date);
if(!$validDate($from)||!$validDate($to)||($from!==''&&$to!==''&&$from>$to)){http_response_code(400);exit('Invalid date range.');}
$where=[];$params=[]; if(!$isAdmin){$where[]='p.created_by=?';$params[]=$userId;}
if($search!==''){$where[]='(p.sku LIKE ? OR p.product_name LIKE ?)';$term='%'.$search.'%';array_push($params,$term,$term);}
if($from!==''){$where[]='p.created_at>=?';$params[]=$from.' 00:00:00';}
if($to!==''){$where[]='p.created_at<DATE_ADD(?, INTERVAL 1 DAY)';$params[]=$to;}
$filterSql=$where?' WHERE '.implode(' AND ',$where):'';
$count=$pdo->prepare('SELECT COUNT(*) FROM products p'.$filterSql);$count->execute($params);$totalRows=(int)$count->fetchColumn();
$totalPages=max(1,(int)ceil($totalRows/$perPage));$page=min($page,$totalPages);
$sql='SELECT p.*,u.email AS creator_email FROM products p LEFT JOIN users u ON u.id=p.created_by'.$filterSql.' ORDER BY p.id DESC LIMIT '.$perPage.' OFFSET '.(($page-1)*$perPage);
$q=$pdo->prepare($sql);$q->execute($params);$products=$q->fetchAll();
$moveWhere=[];$moveParams=[];if(!$isAdmin){$moveWhere[]='p.created_by=?';$moveParams[]=$userId;}
if($from!==''){$moveWhere[]='sm.created_at>=?';$moveParams[]=$from.' 00:00:00';}
if($to!==''){$moveWhere[]='sm.created_at<DATE_ADD(?, INTERVAL 1 DAY)';$moveParams[]=$to;}
$moveSql=$moveWhere?' WHERE '.implode(' AND ',$moveWhere):'';
$q=$pdo->prepare('SELECT sm.*,p.sku,p.product_name,u.email AS creator_email FROM stock_movements sm JOIN products p ON p.id=sm.product_id LEFT JOIN users u ON u.id=sm.created_by'.$moveSql.' ORDER BY sm.id DESC LIMIT 20');
$q->execute($moveParams);$movements=$q->fetchAll();
$edit=null;
if(isset($_GET['edit'])){if(!$isAdmin){http_response_code(403);exit('Only administrators can edit products.');}$q=$pdo->prepare('SELECT * FROM products WHERE id=?');$q->execute([(int)$_GET['edit']]);$edit=$q->fetch()?:null;}
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Inventory Management</title><link rel="stylesheet" href="assets/app.css">
<style>body{font:16px system-ui;max-width:1100px;margin:30px auto;padding:0 16px}section{margin:22px 0}input,select,button{padding:9px;margin:4px}table{width:100%;border-collapse:collapse}td,th{padding:9px;border-bottom:1px solid #ddd}.low{font-weight:bold}
*{box-sizing:border-box}body{font-family:system-ui,sans-serif;max-width:1180px;margin:28px auto;padding:0 18px;color:#172033;background:#f4f7fb;line-height:1.55}h1{font-size:clamp(1.6rem,4vw,2.2rem)}h2{font-size:1.2rem}input,select,button{font:inherit;border:1px solid #cbd5e1;border-radius:8px;padding:10px 12px;max-width:100%}input:focus,select:focus{outline:3px solid #bfdbfe;border-color:#2563eb}button{background:#1d4ed8;color:white;border-color:#1d4ed8;font-weight:600;cursor:pointer}button:hover{background:#1e40af}a{color:#1d4ed8;text-decoration:none}a:hover{text-decoration:underline}table{width:100%;border-collapse:collapse;background:white;border-radius:10px;overflow:hidden}th,td{padding:12px;text-align:left;border-bottom:1px solid #e5eaf0;vertical-align:top}th{background:#edf2f8;color:#344256}section,.panel,header,.stat{background:white;border:1px solid #e2e8f0;border-radius:12px;padding:18px;margin:16px 0;box-shadow:0 2px 8px rgba(15,23,42,.04)}.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:12px}.stat strong{display:block;font-size:1.8rem}form[method=get]{display:flex;gap:8px;align-items:center;flex-wrap:wrap}form[method=get] input{flex:1;min-width:150px}nav{display:flex;gap:14px;flex-wrap:wrap;padding:8px 0}.low{color:#b42318;font-weight:700}button:focus-visible,a:focus-visible{outline:3px solid #93c5fd;outline-offset:2px}@media(max-width:640px){body{margin:12px auto;padding:0 12px}section,.panel,header{padding:13px}table{display:block;overflow-x:auto;white-space:nowrap}input,select{width:100%}}
</style>
<header class="topbar"><div><header><h1>Inventory Management System</h1><nav><a href="index.php">Inventory</a><?php if($isAdmin):?><a href="admin-dashboard.php">Admin dashboard</a><?php endif;?></nav></header><p class="muted">Track products, stock and movements.</p></div><span class="notice"><?= $isAdmin ? "Administrator view" : "Staff view" ?></span></header><?php if($message!==""):?><p class="error" role="alert"><?=e($message)?></p><?php endif;?><p><?= $isAdmin ? 'Administrator: viewing all products and stock activity.' : 'Staff: viewing only products and stock activity for products you created.' ?></p>
<section class="panel"><h2><?= $edit?'Edit product':'Add product' ?></h2><form method="post" class="toolbar"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="<?=$edit?'update':'create'?>"><?php if($edit):?><input type="hidden" name="id" value="<?=(int)$edit['id']?>"><?php endif;?>
<input name="sku" placeholder="SKU" required value="<?=e((string)($edit['sku']??''))?>"><input name="product_name" placeholder="Product name" required value="<?=e((string)($edit['product_name']??''))?>"><input type="number" step=".01" min="0" name="unit_price" placeholder="Unit price" required value="<?=e((string)($edit['unit_price']??''))?>"><input type="number" min="0" name="reorder_level" value="<?=e((string)($edit['reorder_level']??5))?>"><button>Save product</button></form></section>
<section class="panel"><h2>Record stock movement</h2><form method="post" class="toolbar"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="stock"><select name="product_id" required><?php foreach($products as $p):?><option value="<?=(int)$p['id']?>"><?=e($p['sku'].' - '.$p['product_name'])?></option><?php endforeach;?></select><select name="movement_type"><option value="IN">Stock in</option><option value="OUT">Stock out</option></select><input type="number" min="1" max="1000000" name="quantity" required><input name="note" maxlength="255" placeholder="Note"><button>Record movement</button></form></section>
<section class="panel"><h2>Products</h2><form method="get" class="toolbar"><input name="q" placeholder="Search SKU or product name" value="<?=e($search)?>"><label>From <input type="date" name="from" value="<?=e($from)?>"></label><label>To <input type="date" name="to" value="<?=e($to)?>"></label><button>Filter</button> <a href="<?=e($_SERVER['PHP_SELF'])?>">Clear</a></form><p class="muted">Showing <?=count($products)?> of <?=$totalRows?> products · Page <?=$page?> of <?=$totalPages?></p><div class="table-wrap"><table><tr><th>SKU</th><th>Name</th><th>Quantity</th><th>Reorder level</th><th>Price</th><th>Created by</th><?php if($isAdmin):?><th>Actions</th><?php endif;?></tr><?php foreach($products as $p):?><tr><td><?=e($p['sku'])?></td><td><?=e($p['product_name'])?></td><td class="<?=((int)$p['quantity']<=(int)$p['reorder_level'])?'low':''?>"><?=(int)$p['quantity']?></td><td><?=(int)$p['reorder_level']?></td><td><?=e((string)$p['unit_price'])?></td><td><?=e((string)($p['creator_email']??'Legacy record'))?></td><?php if($isAdmin):?><td><a href="?edit=<?=(int)$p['id']?>">Edit</a><form method="post" style="display:inline" onsubmit="return confirm(&quot;Delete this record?&quot;)"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$p['id']?>"><button>Delete</button></form></td><?php endif;?></tr><?php endforeach;?></table></div><nav class="pagination"><?php if($page>1):?><a href="?<?=e(http_build_query(array_merge($_GET,['page'=>$page-1])))?>">Previous</a><?php endif;?> <?php if($page<$totalPages):?><a href="?<?=e(http_build_query(array_merge($_GET,['page'=>$page+1])))?>">Next</a><?php endif;?></nav></section>
<section class="panel"><h2>Recent stock movements</h2><div class="table-wrap"><table><tr><th>Date</th><th>SKU</th><th>Product</th><th>Type</th><th>Qty</th><th>Note</th><th>Recorded by</th></tr><?php foreach($movements as $m):?><tr><td><?=e($m['created_at'])?></td><td><?=e($m['sku'])?></td><td><?=e($m['product_name'])?></td><td><?=e($m['movement_type'])?></td><td><?=(int)$m['quantity']?></td><td><?=e((string)$m['note'])?></td><td><?=e((string)($m['creator_email']??'Legacy record'))?></td></tr><?php endforeach;?></table></div></section>
<script>document.querySelectorAll("form input[name=action][value=delete]").forEach(function(el){el.form.addEventListener("submit",function(event){if(!confirm("Delete this product? This cannot be undone.")){event.preventDefault();}});});</script></body></html>
