<?php
// Initialize the session
require_once "config.php";
checkAuth();

$username = $_SESSION['username'] ?? 'Unknown User';
$currenttime = date('Y-m-d H:i:s');

if (isset($_POST['remfromcarga'])) {
	$maloteid = $_POST['maloteid'];  // The ID of the item clicked from the table
	$cargaid = $_POST['cargaid'];
	// You can modify this query to insert a new record based on the existing one
	$query = "UPDATE tblmalotes SET Carga = '0', edited_by = '$username', edited_at = '$currenttime' WHERE MaloteID = '$maloteid'";
	if (mysqli_query($link, $query)) {
		header("location: editarcarga.php?carga=$cargaid");
	} else {
		echo "Error: " . mysqli_error($link);
	}
}

if (isset($_POST['addtocarga'])) {
	$smaloteid = $_POST['smaloteid'];  // The ID of the item clicked from the table
	$cargaid = $_POST['cargaid'];
	// You can modify this query to insert a new record based on the existing one
	$query_carg = "UPDATE tblmalotes SET Carga = '$cargaid', edited_by = '$username', edited_at = '$currenttime' WHERE MaloteID = '$smaloteid'";
	if (mysqli_query($link, $query_carg)) {
		header("location: editarcarga.php?carga=$cargaid");
	} else {
		echo "Error: " . mysqli_error($link);
	}
}
?>