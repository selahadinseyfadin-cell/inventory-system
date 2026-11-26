<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit;
}

// Load language system early so $lang is available before header.php
require_once __DIR__ . "/lang.php";