<?php
function process_attempt(PDO $pdo, int $id, ?int $student, array $answers=[], bool $finish=false, bool $auto=false): array {
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare("SELECT a.*, GREATEST(0,TIMESTAMPDIFF(SECOND,NOW(),LEAST(a.deadline_at,COALESCE(e.end_time,a.deadline_at)))) AS remaining, NOW() >= LEAST(a.deadline_at,COALESCE(e.end_time,a.deadline_at)) AS expired FROM exam_attempts a JOIN exams e ON e.id=a.exam_id WHERE a.id=? FOR UPDATE");
        $q->execute([$id]); $a=$q->fetch();
        if (!$a || ($student!==null && (int)$a['student_id']!==$student) || !$a['deadline_at']) throw new RuntimeException('Invalid attempt');
        if ($a['status']==='in_progress') {
            if (!$a['expired']) {
                $save=$pdo->prepare("INSERT INTO student_answers (attempt_id,question_id,choice_id,is_correct,marks_awarded) SELECT ?,q.id,c.id,0,0 FROM questions q JOIN choices c ON c.question_id=q.id WHERE q.exam_id=? AND q.id=? AND c.id=? ON DUPLICATE KEY UPDATE choice_id=VALUES(choice_id),is_correct=0,marks_awarded=0");
                foreach($answers as $qid=>$cid) if(ctype_digit((string)$qid) && is_scalar($cid) && ctype_digit((string)$cid)) $save->execute([$id,$a['exam_id'],$qid,$cid]);
            }
            if ($finish || $a['expired']) {
                $q=$pdo->prepare("UPDATE student_answers sa JOIN questions q ON q.id=sa.question_id JOIN choices c ON c.id=sa.choice_id AND c.question_id=q.id SET sa.is_correct=c.is_correct,sa.marks_awarded=IF(c.is_correct=1,q.marks,0) WHERE sa.attempt_id=? AND q.exam_id=?"); $q->execute([$id,$a['exam_id']]);
                $q=$pdo->prepare('SELECT COALESCE(SUM(marks_awarded),0) FROM student_answers WHERE attempt_id=?'); $q->execute([$id]); $score=(float)$q->fetchColumn();
                $q=$pdo->prepare('SELECT COALESCE(SUM(marks),0) FROM questions WHERE exam_id=?'); $q->execute([$a['exam_id']]); $max=(float)$q->fetchColumn();
                $a['status']=($auto || $a['expired'])?'auto_submitted':'submitted';
                $q=$pdo->prepare('UPDATE exam_attempts SET score=?,percentage=?,status=?,submitted_at=NOW() WHERE id=?'); $q->execute([$score,$max?min(100,round(100*$score/$max,2)):0,$a['status'],$id]);
            }
        }
        $pdo->commit(); return ['status'=>$a['status'],'remaining'=>(int)$a['remaining']];
    } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
