<?php




include('session_m.php');

if(!isset($login_session)){
header('Location: managerlogin.php'); 
}




if (!empty($_POST['checkbox']) && is_array($_POST['checkbox'])) {
  $cheks = implode("','", array_map([$conn, 'real_escape_string'], $_POST['checkbox']));
  $sql = "UPDATE FOOD SET `options` = 'DISABLE' WHERE F_ID in ('$cheks')";
  $result = $conn->query($sql) or die($conn->error);
}

header('Location: delete_food_items.php');
$conn->close();


?>