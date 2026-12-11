<?php
if(PHP_SAPI!=='cli') {http_response_code(403);exit;}
require_once __DIR__.'/../includes/config.php'; require_once __DIR__.'/../includes/exam_timer.php';
$ids=$pdo->query("SELECT a.id FROM exam_attempts a JOIN exams e ON e.id=a.exam_id WHERE a.status='in_progress' AND NOW()>=LEAST(a.deadline_at,COALESCE(e.end_time,a.deadline_at))")->fetchAll(PDO::FETCH_COLUMN);
foreach($ids as $id) {try{process_attempt($pdo,(int)$id,null);}catch(Throwable $e){error_log($e->getMessage());}}
