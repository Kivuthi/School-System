<?php
session_start(); require_once __DIR__.'/../includes/config.php'; require_once __DIR__.'/../includes/exam_timer.php';
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD']!=='POST' || ($_SESSION['role']??'')!=='student' || empty($_SESSION['user_id']) || empty($_SESSION['exam_csrf']) || !hash_equals($_SESSION['exam_csrf'],(string)($_POST['csrf']??''))) {http_response_code(403);exit;}
try {echo json_encode(process_attempt($pdo,(int)($_POST['attempt_id']??0),(int)$_SESSION['user_id'],(array)($_POST['answers']??[])));} catch(Throwable $e){error_log($e->getMessage());http_response_code(400);echo '{}';}
