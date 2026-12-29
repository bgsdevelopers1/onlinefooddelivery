<?php

if(!isset($_SESSION))
  {
    session_start();
  }

include 'connection.php';
$conn = Connect();

$F_ID = $_GET['id'];
$action = $_GET['action'];




$sql = "SELECT quantity FROM food WHERE F_id = ".$F_ID;

$result = $conn->query($sql);


if($result){

  if($obj = $result->fetch_assoc()) {

    switch($action) {

      case "add":
      if($_SESSION['cart'][$F_ID]+1 <= $row["quantity"])
        $_SESSION['cart'][$F_ID]++;
      break;

      case "remove":
      $_SESSION['cart'][$F_ID]--;
      if($_SESSION['cart'][$F_ID] == 0)
        unset($_SESSION['cart'][$F_ID]);
        break;



    }
  }
}



header("location:cart.php");

?>
