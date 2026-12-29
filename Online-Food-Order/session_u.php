<?php
require 'connection.php';
$conn = Connect();

session_start();

$user_check = $_SESSION['login_user2'] ?? '';

$login_session = null;
if ($user_check !== '') {
  // SQL Query To Fetch Complete Information Of User
  $query = "SELECT username FROM CUSTOMER WHERE username = '" . $conn->real_escape_string($user_check) . "'";
  $ses_sql = $conn->query($query);
  $row = $ses_sql ? $ses_sql->fetch_assoc() : null;
  $login_session = $row['username'] ?? null;
}


?>