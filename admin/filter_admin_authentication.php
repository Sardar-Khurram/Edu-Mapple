<?php
session_start();

// Check if user is logged in
if(!isset($_SESSION["user_id"])){
    header("Location: ../authentication/login.php");
    exit();
}

// Check if user has admin role
if(!isset($_SESSION["user_role"]) || $_SESSION["user_role"] !== "admin"){
    header("Location: ../authentication/login.php");
    exit();
}
?>