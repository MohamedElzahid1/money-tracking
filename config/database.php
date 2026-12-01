<?php

$hostname = "localhost";
$username = "root";
$password = "";
$dbname = "finance_tracker";

try{
    $con = new mysqli($hostname,$username,$password,$dbname);
    if($con->connect_error){
        throw new Exception($con->connect_error);
    }
    // utf8mb4 supports every character, including emoji
    $con->set_charset("utf8mb4");
}catch(Exception $e){
    // Log the details, but only show visitors a simple message
    error_log("Database connection error: ".$e->getMessage());
    $message = "Could not connect to the database. Please try again later.";
    if(function_exists('sendResponse')){
        sendResponse(['error' => $message], 500);
    }
    http_response_code(500);
    die($message);
}

?>