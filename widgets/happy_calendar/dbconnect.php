<?php
$db['host'] = "localhost";
$db['name'] = "inhappyorg";
$db['user'] = "root";
$db['pass'] = "happy9191";
$db['port'] = "3306";
$dbconn = isConnectDb($db);

function isConnectDb($db)
{
        $dbconn = @new mysqli($db['host'],$db['user'],$db['pass'],$db['name'],$db['port']);
        if ($dbconn instanceof mysqli) {
            @$dbconn->set_charset('utf8mb4');
        }
	if (mysqli_connect_errno()) {
	   printf("Connect failed: %s\n", mysqli_connect_error());
	   exit();
	} else {
	  return $dbconn;
	}
}

?>
