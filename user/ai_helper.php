<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/AiEngine.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
try {
    $uid=(int)($_SESSION['user_id']??0);
    if ($_SERVER['REQUEST_METHOD']!=='POST' || !$uid || (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'],(string)($_POST['csrf_token']??'')))) throw new DomainException('Refresh the page and sign in again.');
    if (!lfQuery($db,"SELECT id FROM users WHERE id=? AND status='active'",[$uid])->fetchColumn()) throw new DomainException('Account unavailable.');
    $task=(string)($_POST['tool_id']??'');
    $input=trim((string)($_POST['user_input']??''));
    if ($input==='' || mb_strlen($input)>2000) throw new DomainException('Enter a brief up to 2,000 characters.');
    if ($task==='notice') {
        if (!isAdmin()) throw new DomainException('Administrator access required.');
    } elseif (($GLOBALS['settings']['ai_tools_enabled']??'1')!=='1') throw new DomainException('Tools are disabled.');
    if ($task==='finder') {
        echo json_encode(['services'=>lfFindServices($db,$uid,$input)],JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
    $engine=new AiEngine($db);
    if (!$engine->current()) throw new DomainException('AI writing is not configured.');
    $hits=lfAtomic($db,function() use ($uid,$db) {
        lfQuery($db,"INSERT INTO lf_ai_quota(user_id,window_start,hits) VALUES(?,NOW(),1)
             ON DUPLICATE KEY UPDATE hits=IF(window_start<=NOW()-INTERVAL 1 HOUR,1,hits+1),
             window_start=IF(window_start<=NOW()-INTERVAL 1 HOUR,NOW(),window_start)",[$uid]);
        return (int)lfQuery($db,'SELECT hits FROM lf_ai_quota WHERE user_id=?',[$uid])->fetchColumn();
    });
    if ($hits>30) throw new DomainException('Hourly writing limit reached. Try again later.');
    $brand=lfBrand()['site_name'];
    session_write_close();
    echo json_encode(['reply'=>$engine->respond($task,$input,$brand)],JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    http_response_code(422);
    echo json_encode(['error'=>$e instanceof DomainException?$e->getMessage():'Writing tools are temporarily unavailable.']);
}

