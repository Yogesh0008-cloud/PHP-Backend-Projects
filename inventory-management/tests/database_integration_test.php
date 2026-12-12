<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
$pdo = database();
$pdo->beginTransaction();
$checks = 0;
function expect(bool $ok, string $message): void {
    global $checks;
    if (!$ok) { throw new RuntimeException("FAIL: {$message}"); }
    $checks++;
}
try {
    $suffix = bin2hex(random_bytes(5));
    $adminEmail = "admin-{$suffix}@example.test";
    $staffEmail = "staff-{$suffix}@example.test";
    $pdo->prepare("INSERT INTO users(email,password_hash,role) VALUES(?,?,'admin'),(?,?,'staff')")
        ->execute([$adminEmail, password_hash('TestPass123!', PASSWORD_DEFAULT), $staffEmail, password_hash('TestPass123!', PASSWORD_DEFAULT)]);
    $q=$pdo->prepare('SELECT email,id,role FROM users WHERE email IN (?,?)');$q->execute([$adminEmail,$staffEmail]);
    $users=$q->fetchAll(PDO::FETCH_UNIQUE);
    $adminId=(int)$users[$adminEmail]['id'];$staffId=(int)$users[$staffEmail]['id'];
    expect($users[$adminEmail]['role']==='admin' && $users[$staffEmail]['role']==='staff', 'Admin and staff users are stored with expected roles.');

    $insert=$pdo->prepare('INSERT INTO products(sku,product_name,quantity,reorder_level,unit_price,created_by) VALUES(?,?,0,5,?,?)');
    $insert->execute(["SKU-{$suffix}",'Integration Product',0,$staffId]);
    $productId=(int)$pdo->lastInsertId();
    expect($productId>0, 'Product can be created with staff ownership.');

    $pdo->prepare('INSERT INTO stock_movements(product_id,created_by,movement_type,quantity,note) VALUES(?,?,?,?,?)')
        ->execute([$productId,$staffId,'IN',20,'Integration stock in']);
    $pdo->prepare('UPDATE products SET quantity=quantity+? WHERE id=?')->execute([20,$productId]);
    $pdo->prepare('INSERT INTO stock_movements(product_id,created_by,movement_type,quantity,note) VALUES(?,?,?,?,?)')
        ->execute([$productId,$staffId,'OUT',4,'Integration stock out']);
    $pdo->prepare('UPDATE products SET quantity=quantity-? WHERE id=?')->execute([4,$productId]);
    $q=$pdo->prepare('SELECT quantity FROM products WHERE id=?');$q->execute([$productId]);
    expect((int)$q->fetchColumn()===16, 'Stock-in and stock-out update product quantity correctly.');

    $q=$pdo->prepare('SELECT COUNT(*) FROM stock_movements WHERE product_id=? AND created_by=?');$q->execute([$productId,$staffId]);
    expect((int)$q->fetchColumn()===2, 'Both stock movements are stored with their creator.');
    $q=$pdo->prepare('SELECT COUNT(*) FROM products WHERE created_by=?');$q->execute([$staffId]);
    expect((int)$q->fetchColumn()===1, 'Staff ownership query returns only staff-owned products.');

    $pdo->rollBack();
    $q=$pdo->prepare('SELECT COUNT(*) FROM products WHERE sku=?');$q->execute(["SKU-{$suffix}"]);
    expect((int)$q->fetchColumn()===0, 'Database transaction rollback removes test product and movements.');
    echo "PASS: {$checks} inventory database integration checks.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
