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
if ($isAdmin) {
 $products=$pdo->query('SELECT p.*,u.email AS creator_email FROM products p LEFT JOIN users u ON u.id=p.created_by ORDER BY p.id DESC')->fetchAll();
 $movements=$pdo->query('SELECT sm.*,p.sku,p.product_name,u.email AS creator_email FROM stock_movements sm JOIN products p ON p.id=sm.product_id LEFT JOIN users u ON u.id=sm.created_by ORDER BY sm.id DESC LIMIT 20')->fetchAll();
} else {
 $q=$pdo->prepare('SELECT p.*,u.email AS creator_email FROM products p LEFT JOIN users u ON u.id=p.created_by WHERE p.created_by=? ORDER BY p.id DESC');$q->execute([$userId]);$products=$q->fetchAll();
 $q=$pdo->prepare('SELECT sm.*,p.sku,p.product_name,u.email AS creator_email FROM stock_movements sm JOIN products p ON p.id=sm.product_id LEFT JOIN users u ON u.id=sm.created_by WHERE p.created_by=? ORDER BY sm.id DESC LIMIT 20');$q->execute([$userId]);$movements=$q->fetchAll();
}
$edit=null;
if(isset($_GET['edit'])){if(!$isAdmin){http_response_code(403);exit('Only administrators can edit products.');}$q=$pdo->prepare('SELECT * FROM products WHERE id=?');$q->execute([(int)$_GET['edit']]);$edit=$q->fetch()?:null;}
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Inventory Management</title>
<style>body{font:16px system-ui;max-width:1100px;margin:30px auto;padding:0 16px}section{margin:22px 0}input,select,button{padding:9px;margin:4px}table{width:100%;border-collapse:collapse}td,th{padding:9px;border-bottom:1px solid #ddd}.low{font-weight:bold}</style>
<h1>Inventory Management System</h1><p><?=e($message)?></p><p><?= $isAdmin ? 'Administrator: viewing all products and stock activity.' : 'Staff: viewing only products and stock activity for products you created.' ?></p>
<section><h2><?= $edit?'Edit product':'Add product' ?></h2><form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="<?=$edit?'update':'create'?>"><?php if($edit):?><input type="hidden" name="id" value="<?=(int)$edit['id']?>"><?php endif;?>
<input name="sku" placeholder="SKU" required value="<?=e((string)($edit['sku']??''))?>"><input name="product_name" placeholder="Product name" required value="<?=e((string)($edit['product_name']??''))?>"><input type="number" step=".01" min="0" name="unit_price" placeholder="Unit price" required value="<?=e((string)($edit['unit_price']??''))?>"><input type="number" min="0" name="reorder_level" value="<?=e((string)($edit['reorder_level']??5))?>"><button>Save product</button></form></section>
<section><h2>Stock movement</h2><form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="stock"><select name="product_id" required><?php foreach($products as $p):?><option value="<?=(int)$p['id']?>"><?=e($p['sku'].' - '.$p['product_name'])?></option><?php endforeach;?></select><select name="movement_type"><option value="IN">Stock in</option><option value="OUT">Stock out</option></select><input type="number" min="1" max="1000000" name="quantity" required><input name="note" maxlength="255" placeholder="Note"><button>Record movement</button></form></section>
<section><h2>Products</h2><table><tr><th>SKU</th><th>Name</th><th>Quantity</th><th>Reorder level</th><th>Price</th><th>Created by</th><?php if($isAdmin):?><th>Actions</th><?php endif;?></tr><?php foreach($products as $p):?><tr><td><?=e($p['sku'])?></td><td><?=e($p['product_name'])?></td><td class="<?=((int)$p['quantity']<=(int)$p['reorder_level'])?'low':''?>"><?=(int)$p['quantity']?></td><td><?=(int)$p['reorder_level']?></td><td><?=e((string)$p['unit_price'])?></td><td><?=e((string)($p['creator_email']??'Legacy record'))?></td><?php if($isAdmin):?><td><a href="?edit=<?=(int)$p['id']?>">Edit</a><form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$p['id']?>"><button>Delete</button></form></td><?php endif;?></tr><?php endforeach;?></table></section>
<section><h2>Recent stock movements</h2><table><tr><th>Date</th><th>SKU</th><th>Product</th><th>Type</th><th>Qty</th><th>Note</th><th>Recorded by</th></tr><?php foreach($movements as $m):?><tr><td><?=e($m['created_at'])?></td><td><?=e($m['sku'])?></td><td><?=e($m['product_name'])?></td><td><?=e($m['movement_type'])?></td><td><?=(int)$m['quantity']?></td><td><?=e((string)$m['note'])?></td><td><?=e((string)($m['creator_email']??'Legacy record'))?></td></tr><?php endforeach;?></table></section>
