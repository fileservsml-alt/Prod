<?php
// Initialize the session
require_once "config.php";
checkAuth();
require_once __DIR__ . '/config.php';

// Check if the user is logged in, if not then redirect him to login page
if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
	header("location: index.php");
	exit;
}

if (isset($_POST['createpassaporte'])) {
	$maloteid = $_POST['maloteid'];  // The ID of the item clicked from the table
	$loteid = $_POST['loteid'];
	// You can modify this query to insert a new record based on the existing one
	$pass_query = "SELECT COUNT(*) AS pass_count FROM tblmalotes WHERE Passaporte <> '0'";
	$pass_result = mysqli_query($link, $pass_query);
	$pass_row = mysqli_fetch_array($pass_result,MYSQLI_ASSOC);
	$maxofpass = $pass_row["pass_count"];
	$pass_seq = $maxofpass + 1;
	
	$query_lot = "UPDATE tblmalotes SET Lote = '$loteid', Passaporte = '$pass_seq' WHERE MaloteID = '$maloteid'";
	
	if (mysqli_query($link, $query_lot)) {
		header("location: editarlote.php?loteid=$loteid");
	} else {
		echo "Error: " . mysqli_error($link);
	}
}
?>