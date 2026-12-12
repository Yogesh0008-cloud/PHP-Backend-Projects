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
    $ids = $pdo->prepare('SELECT id,email,role FROM users WHERE email IN (?,?)');
    $ids->execute([$adminEmail,$staffEmail]);
    $users = $ids->fetchAll(PDO::FETCH_UNIQUE);
    $adminId = (int)$users[$adminEmail]['id'];
    $staffId = (int)$users[$staffEmail]['id'];
    expect($users[$adminEmail]['role'] === 'admin' && $users[$staffEmail]['role'] === 'staff', 'Admin and staff users are stored with expected roles.');

    $insert = $pdo->prepare('INSERT INTO students(full_name,email,phone,created_by) VALUES(?,?,?,?)');
    $insert->execute(['Integration Student A',"a-{$suffix}@example.test",'111',$adminId]);
    $adminStudentId = (int)$pdo->lastInsertId();
    $insert->execute(['Integration Student B',"b-{$suffix}@example.test",'222',$staffId]);
    $staffStudentId = (int)$pdo->lastInsertId();
    expect($adminStudentId > 0 && $staffStudentId > 0, 'Student records are inserted and receive IDs.');

    $q = $pdo->prepare('SELECT COUNT(*) FROM students WHERE created_by=?');
    $q->execute([$staffId]);
    expect((int)$q->fetchColumn() === 1, 'Staff ownership query returns only the staff member record.');
    $q = $pdo->query('SELECT COUNT(*) FROM students WHERE email LIKE "a-%@example.test" OR email LIKE "b-%@example.test"');
    expect((int)$q->fetchColumn() === 2, 'Admin-wide query can see both test records.');

    $pdo->prepare('UPDATE students SET full_name=? WHERE id=?')->execute(['Updated Integration Student',$adminStudentId]);
    $q=$pdo->prepare('SELECT full_name FROM students WHERE id=?');$q->execute([$adminStudentId]);
    expect($q->fetchColumn() === 'Updated Integration Student', 'Student record can be updated.');
    $pdo->prepare('DELETE FROM students WHERE id=?')->execute([$adminStudentId]);
    $q=$pdo->prepare('SELECT COUNT(*) FROM students WHERE id=?');$q->execute([$adminStudentId]);
    expect((int)$q->fetchColumn() === 0, 'Student record can be deleted.');
    echo "PASS: {$checks} student database integration checks.\n";
} finally {
    $pdo->rollBack();
}
