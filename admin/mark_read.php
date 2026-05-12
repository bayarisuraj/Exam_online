<?php
require_once "../config/db.php";

$id = $_GET['id'];

$conn->query("UPDATE notifications SET is_read = 1 WHERE id = $id");

header("Location: notifications.php");
exit();