<?php
session_start();
require_once "../config/db.php";

$result = $conn->query("SELECT * FROM notifications WHERE user_role='admin' ORDER BY created_at DESC");
?>

<!DOCTYPE html>
<html>
<head>
    <title>Admin Notifications</title>
    <meta http-equiv="refresh" content="2"> <!-- Auto refresh every 2 sec -->
    <link href="../assets/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>

<div class="container mt-4">
    <h3>Notifications</h3>

    <?php while($row = $result->fetch_assoc()): ?>
        <div class="card mb-2 <?= $row['is_read'] ? 'bg-light' : 'bg-warning' ?>">
            <div class="card-body">
                <h5><?= htmlspecialchars($row['title']) ?></h5>
                <p><?= htmlspecialchars($row['message']) ?></p>
                <small><?= $row['created_at'] ?></small>

                <?php if(!$row['is_read']): ?>
                    <a href="mark_read.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-dark">Mark as Read</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endwhile; ?>
</div>

</body>
</html>