<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/iron_core.php';
requireAdmin();
activateIronCore();
$actorId=(int)$_SESSION['user_id'];
$actor=lfQuery($db,"SELECT role,is_admin FROM users WHERE id=? AND status='active'",[$actorId])->fetch();
$isOwner=$actor && $actor['role']==='admin';
if (!$actor || (!$isOwner && (!$actor['is_admin'] || $actor['role']!=='staff' || !(hasPermission('view_users') || hasPermission('add_balance'))))) {
    http_response_code(403); exit('User management access required.');
}
$canBalance=hasPermission('add_balance');
$canEdit=hasPermission('edit_users');
$canBan=hasPermission('ban_users');
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $caps=['edit_user'=>$canEdit,'send_single_mail'=>$canEdit,'send_verify'=>$canEdit,'bulk_verify_mail'=>$isOwner,
        'ban_user_action'=>$canBan,'unban_id'=>$canBan,'update_balance'=>$canBalance,
        'delete_id'=>$isOwner,'save_specific_rate'=>$canEdit];
    $actions=array_intersect_key($caps,$_POST);
    $operation=array_key_first($actions);
    if (count($actions)!==1 || !$actions[$operation] || !verifyCsrfToken((string)($_POST['lf_csrf']??''))) {
        http_response_code(403);exit('Access denied or form expired. Refresh the list.');
    }
    if ($operation!=='bulk_verify_mail') {
        $targetId=(int)($_POST[in_array($operation,['unban_id','delete_id','send_verify'],true)?$operation:'user_id']??0);
        $target=lfQuery($db,"SELECT id,role,is_admin FROM users WHERE id=?",[$targetId])->fetch();
        if (!$target || (!$isOwner && ($target['role']!=='user' || $target['is_admin'])) ||
            (in_array($operation,['ban_user_action','delete_id'],true) && ($targetId===$actorId || $target['role']==='admin'))) {
            http_response_code(403);exit('Action unavailable for this account.');
        }
    }
    logActivity('users','Requested '.$operation.' for '.($targetId??'unverified accounts'));
}

// --- HELPER// --- HELPER: Search Highlighting ---
function highlight($text, $search) {
    if (empty($search)) return htmlspecialchars($text ?? '');
    $escaped_search = preg_quote($search, '/');
    return preg_replace(
        "/($escaped_search)/i", 
        '<span class="search-highlight">$1</span>', 
        htmlspecialchars($text ?? '')
    );
}


// Fetch Provider & Services Data
try {
    $providers_data = $db->query("SELECT id, name FROM smm_providers WHERE is_active=1")->fetchAll(PDO::FETCH_ASSOC);
    // Services with Website's Base Rates AND API Cost (base_price)
    $services_data = $db->query("SELECT id, provider_id, category, name, base_price, service_rate FROM smm_services WHERE is_active=1 AND manually_deleted=0")->fetchAll(PDO::FETCH_ASSOC);
} catch(Exception $e) {
    $providers_data = [];
    $services_data = [];
}

$error = '';
$success = '';

// --- 1. ACTION HANDLERS ---

// A. EDIT USER
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_user'])) {
    $uid = (int)$_POST['user_id'];
    $name=mb_substr(trim((string)$_POST['name']),0,150);
    $email = sanitize($_POST['email']);
    $role=$isOwner && $uid!==$actorId?(string)($_POST['role']??''):$target['role'];
    if (!in_array($role,['admin','user','staff'],true) || !filter_var($email,FILTER_VALIDATE_EMAIL)) {
        $_SESSION['flash_error']='Check the account role and email.';
        header('Location: users.php',true,303);exit;
    }
    $adminFlag=(int)($role==='admin' || ($role==='staff' && $target['role']==='staff' && $target['is_admin']));
    $note=trim((string)$_POST['admin_note']);
    $badge = isset($_POST['is_verified_badge']) ? 1 : 0;
    $email_verified = isset($_POST['is_verified']) ? 1 : 0; 

    $rate_val = abs((float)$_POST['rate_value']); 
    $rate_type = $_POST['rate_type']; 
    $final_rate = ($rate_type == 'discount') ? -$rate_val : $rate_val;

    try {
        $stmt = $db->prepare("UPDATE users SET name=?, email=?, permissions=IF(role=?,permissions,NULL), role=?, is_admin=?, custom_rate=?, admin_note=?, is_verified_badge=?, is_verified=? WHERE id=?");
        $stmt->execute([$name, $email, $role, $role, $adminFlag, $final_rate, $note, $badge, $email_verified, $uid]);
        $_SESSION['flash_success'] = "User #$uid updated successfully.";
    } catch (Exception $e) { $_SESSION['flash_error'] = 'Changes could not be saved.'; }
    
    header('Location: users.php',true,303);exit;
}

// B. SEND SINGLE EMAIL
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_single_mail'])) {
    $uid = (int)$_POST['user_id'];
    $subject = sanitize($_POST['subject']);
    $msg = $_POST['message']; 
    
    $u = $db->query("SELECT email, name FROM users WHERE id=$uid")->fetch();
    if ($u) {
        $mail_res = sendEmail($u['email'], $u['name'], $subject, $msg);
        if ($mail_res['success']) {
            $_SESSION['flash_success'] = "Email sent to " . htmlspecialchars($u['email']);
        } else {
            $_SESSION['flash_error'] = "Mail Failed: " . $mail_res['message'];
        }
    }
    header('Location: users.php',true,303);exit;
}

// C. SEND VERIFICATION EMAIL (Single)
if (isset($_POST['send_verify'])) {
    $uid = (int)$_POST['send_verify'];
    $u = $db->query("SELECT * FROM users WHERE id=$uid")->fetch();
    
    if ($u && $u['is_verified'] == 0) {
        $token = $u['verification_token'];
        if(empty($token)) {
            $token = bin2hex(random_bytes(32));
            $db->prepare("UPDATE users SET verification_token = ? WHERE id = ?")->execute([$token, $uid]);
        }

        $verify_link = SITE_URL . '/verify.php?token=' . $token;
        $subject = "Verify Your Account - " . (lfBrand()['site_name']);
        $body = "Hi " . lfE($u['name']) . ",<br><br>Your account is pending verification. Please click below to verify:<br><br>";
        $body .= "<a href='$verify_link' style='background:#0071e3;color:#fff;padding:10px 20px;text-decoration:none;border-radius:5px;'>Verify Now</a>";
        
        if(sendEmail($u['email'], $u['name'], $subject, $body)['success']) {
            $_SESSION['flash_success'] = "Verification link sent to " . htmlspecialchars($u['email']);
        } else {
            $_SESSION['flash_error'] = "Failed to send email.";
        }
    } else {
        $_SESSION['flash_error'] = "User already verified.";
    }
    header('Location: users.php',true,303);exit;
}

// D. BULK VERIFICATION EMAIL
if (isset($_POST['bulk_verify_mail'])) {
    $unverified_users = $db->query("SELECT * FROM users WHERE is_verified = 0 AND status = 'active'")->fetchAll();
    $count = 0;
    
    foreach($unverified_users as $u) {
        $token = $u['verification_token'];
        if(empty($token)) {
            $token = bin2hex(random_bytes(32));
            $db->prepare("UPDATE users SET verification_token = ? WHERE id = ?")->execute([$token, $u['id']]);
        }
        $verify_link = SITE_URL . '/verify.php?token=' . $token;
        $subject = "Action Required: Verify Account";
        $body = "Hi " . lfE($u['name']) . ",<br><br>Please verify your account to continue using our services.<br><br><a href='$verify_link'>Verify Here</a>";
        
        if(sendEmail($u['email'], $u['name'], $subject, $body)['success']) {
            $count++;
        }
    }
    $_SESSION['flash_success'] = "Sent $count verification emails.";
    header('Location: users.php',true,303);exit;
}

// E. MANUAL BAN
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['ban_user_action'])) {
    $uid = (int)$_POST['user_id'];
    $reason = sanitize($_POST['ban_reason']);
    $show_contact = isset($_POST['show_contact']) ? 1 : 0; 
    
    $db->prepare("UPDATE users SET status = 'banned', ban_reason = ?, ban_show_contact = ?, remember_token = NULL WHERE id = ?")->execute([$reason, $show_contact, $uid]);
    
    $_SESSION['flash_success'] = "User BANNED. Reason: $reason";
    header('Location: users.php',true,303);exit;
}

// F. UNBAN USER
if (isset($_POST['unban_id'])) {
    $uid = (int)$_POST['unban_id'];
    $db->prepare("UPDATE users SET status = 'active', ban_reason = NULL, ban_show_contact = 0 WHERE id = ?")->execute([$uid]);
    $_SESSION['flash_success'] = "Account activated. Email verification is unchanged.";
    header('Location: users.php',true,303);exit;
}

// G. UPDATE BALANCE
if (isset($_POST['update_balance'])) {
    $uid = (int)$_POST['user_id'];
    $amount = (float)$_POST['amount'];
    $type = $_POST['type']; 
    $reason = sanitize($_POST['reason']);
    
    try {
        if (!in_array($type,['add','deduct'],true) || !is_finite($amount) || $amount<0.01 || $amount>99999999.99) throw new DomainException('Check the adjustment amount and direction.');
        lfAtomic($db,function() use($db,$uid,$amount,$type,$reason) {
            lfQuery($db,'INSERT INTO lf_adjustments(admin_id,user_id,amount) VALUES(?,?,?)',[$_SESSION['user_id'],$uid,$type==='add'?$amount:-$amount]);
            $id=$db->lastInsertId();
            $wallet=new Wallet($db);
            if ($type==='add') $wallet->addCredit($uid,$amount,'admin_adjust',$id,$reason);
            elseif (!$wallet->addDebit($uid,$amount,'admin_adjust',$id,$reason)) throw new DomainException('Insufficient balance.');
        });
        $_SESSION['flash_success']='Balance updated.';
    } catch (Throwable $e) { $_SESSION['flash_error']=$e instanceof DomainException?$e->getMessage():'Adjustment failed.'; }
    header('Location: users.php',true,303);exit;
}

// I. DELETE USER
if (isset($_POST['delete_id'])) {
    $id = (int)$_POST['delete_id'];
    try {
        lfAtomic($db,function() use ($db,$id) {
            $balance=lfQuery($db,"SELECT balance FROM users WHERE id=? AND role<>'admin' FOR UPDATE",[$id])->fetchColumn();
            if ($balance===false || (float)$balance!=0) throw new DomainException('Only an account with a zero balance can be deleted.');
            foreach (['smm_orders','orders','wallet_ledger','payments','tickets'] as $table) {
                if (lfQuery($db,"SELECT 1 FROM $table WHERE user_id=? LIMIT 1",[$id])->fetchColumn()) {
                    throw new DomainException('This account has activity. Suspend it to keep its records.');
                }
            }
            lfQuery($db,"DELETE FROM users WHERE id=? AND role<>'admin'",[$id]);
        });
        $_SESSION['flash_success']='Account deleted.';
    } catch (Throwable $e) {
        $_SESSION['flash_error']=$e instanceof DomainException?$e->getMessage():'Account still has linked records.';
    }
    header('Location: users.php',true,303);exit;
}

// K. MULTI-SELECT DYNAMIC CUSTOM RATES (NEW)
if (isset($_POST['save_specific_rate'])) {
    $uid = (int)$_POST['user_id'];
    $type = $_POST['target_type']; // provider, category, service
    
    $rate_val = abs((float)$_POST['rate_value']);
    $rate_action = $_POST['rate_type']; 
    $final_rate = ($rate_action == 'discount') ? -$rate_val : $rate_val;

    // Collect array of targets based on type
    $targets = [];
    if ($type == 'provider') {
        if (!empty($_POST['provider_id'])) $targets[] = $_POST['provider_id'];
    } elseif ($type == 'category') {
        $targets = $_POST['categories'] ?? [];
    } elseif ($type == 'service') {
        $targets = $_POST['services'] ?? [];
    }

    if (!empty($targets)) {
        try {
            $db->beginTransaction();
            foreach ($targets as $target_id) {
                if (empty($target_id)) continue;
                
                if ($rate_val == 0) { 
                    // Remove Custom Rate
                    $db->prepare("DELETE FROM user_custom_rates WHERE user_id=? AND target_type=? AND target_id=?")->execute([$uid, $type, $target_id]);
                } else {
                    // Apply Custom Rate
                    $db->prepare("INSERT INTO user_custom_rates (user_id, target_type, target_id, custom_rate) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE custom_rate=?")->execute([$uid, $type, $target_id, $final_rate, $final_rate]);
                }
            }
            $db->commit();
            if ($rate_val == 0) {
                $_SESSION['flash_success'] = ucfirst($type)." custom rates removed for ".count($targets)." item(s).";
            } else {
                $_SESSION['flash_success'] = ucfirst($type)." custom rates applied to ".count($targets)." item(s).";
            }
        } catch (Exception $e) {
            $db->rollBack();
            $_SESSION['flash_error'] = "Custom rates could not be saved.";
        }
    } else {
        $_SESSION['flash_error'] = "Please select at least one target (Checkbox) for " . $type;
    }
    header('Location: users.php',true,303);exit;
}

// Flash Messages
if (isset($_SESSION['flash_success'])) { $success = $_SESSION['flash_success']; unset($_SESSION['flash_success']); }
if (isset($_SESSION['flash_error'])) { $error = $_SESSION['flash_error']; unset($_SESSION['flash_error']); }

// --- FETCH DATA ---
$stats = $db->query("SELECT COUNT(*) as total, SUM(balance) as wallet_total, SUM(CASE WHEN status='active' THEN 1 ELSE 0 END) as active, SUM(CASE WHEN status='banned' THEN 1 ELSE 0 END) as banned, SUM(CASE WHEN is_verified=0 THEN 1 ELSE 0 END) as unverified FROM users")->fetch();

$search = $_GET['search'] ?? '';
$role_filter = $_GET['role'] ?? '';
$where = "1";
$params = [];

if ($search) {
    $where .= " AND (name LIKE ? OR email LIKE ? OR id = ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = $search; 
}
if ($role_filter) {
    $where .= " AND role = ?";
    $params[] = $role_filter;
}

$page = (int)($_GET['page'] ?? 1);
$page=max(1,$page);
$per_page = 15; 
$offset = ($page - 1) * $per_page;
$total_count = $db->prepare("SELECT COUNT(id) FROM users WHERE $where");
$total_count->execute($params);
$total_rows = $total_count->fetchColumn();
$total_pages = ceil($total_rows / $per_page);

$sql = "SELECT u.id,u.name,u.email,u.role,u.is_admin,u.is_verified,u.is_verified_badge,u.admin_note,u.custom_rate,u.balance,u.status,u.ban_reason,u.last_login,u.last_ip,
    COALESCE((SELECT SUM(total_price) FROM orders WHERE user_id=u.id AND status<>'cancelled'),0)+
    COALESCE((SELECT SUM(charge-COALESCE(refund_paid,0)) FROM smm_orders WHERE user_id=u.id),0) AS total_spent FROM users u WHERE $where ORDER BY u.id DESC LIMIT $per_page OFFSET $offset";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();
include '_header.php';
?>

<link href="https://fonts.googleapis.com/css2?family=sf-pro-display:wght@400;500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<style>
    :root {
        --ios-bg: #F5F5F7;
        --ios-card: #FFFFFF;
        --ios-text: #1D1D1F;
        --ios-text-sec: #86868B;
        --ios-blue: #0071E3;
        --ios-blue-hover: #0077ED;
        --ios-red: #FF3B30;
        --ios-green: #34C759;
        --ios-orange: #FF9500;
        --ios-border: #D2D2D7;
        --ios-shadow: 0 4px 12px rgba(0, 0, 0, 0.04);
        --ios-radius: 12px;
        --font-stack: -apple-system, BlinkMacSystemFont, "SF Pro Text", "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
    }

    * { box-sizing: border-box; }
    body {
        background-color: var(--ios-bg);
        font-family: var(--font-stack);
        color: var(--ios-text);
        margin: 0;
        padding: 0;
        overflow-x: hidden;
        -webkit-font-smoothing: antialiased;
    }

    .ios-container { width: min(100%, 1200px); margin: 0 auto; padding: 30px 20px; }

    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 30px; }
    .stat-card {
        background: var(--ios-card); border-radius: var(--ios-radius); padding: 24px; box-shadow: var(--ios-shadow); transition: transform 0.2s ease, box-shadow 0.2s ease; border: 1px solid rgba(0,0,0,0.02); display: flex; flex-direction: column; justify-content: center;
    }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(0,0,0,0.08); }
    .stat-label { font-size: 13px; font-weight: 600; color: var(--ios-text-sec); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px; }
    .stat-value { font-size: 28px; font-weight: 700; color: var(--ios-text); letter-spacing: -0.5px; }
    .stat-icon { font-size: 24px; margin-bottom: 10px; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; border-radius: 10px; }

    .si-blue { background: rgba(0, 113, 227, 0.1); color: var(--ios-blue); }
    .si-green { background: rgba(52, 199, 89, 0.1); color: var(--ios-green); }
    .si-red { background: rgba(255, 59, 48, 0.1); color: var(--ios-red); }
    .si-orange { background: rgba(255, 149, 0, 0.1); color: var(--ios-orange); }

    .toolbar { display: flex; justify-content: space-between; align-items: center; background: var(--ios-card); padding: 16px; border-radius: var(--ios-radius); margin-bottom: 24px; box-shadow: var(--ios-shadow); flex-wrap: wrap; gap: 16px; }
    .search-wrap { display: flex; align-items: center; gap: 10px; flex: 1; max-width: 500px; }

    .ios-input, .ios-select { background: #F5F5F7; border: 1px solid transparent; border-radius: 8px; padding: 10px 14px; font-size: 14px; color: var(--ios-text); outline: none; transition: all 0.2s; }
    .ios-input:focus, .ios-select:focus { background: #FFF; border-color: var(--ios-blue); box-shadow: 0 0 0 3px rgba(0, 113, 227, 0.15); }

    .ios-btn { padding: 10px 18px; border-radius: 8px; font-size: 13px; font-weight: 600; border: none; cursor: pointer; transition: all 0.2s ease; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
    .btn-primary { background: var(--ios-blue); color: #fff; }
    .btn-primary:hover { background: var(--ios-blue-hover); transform: scale(1.02); }
    .btn-danger { background: rgba(255, 59, 48, 0.1); color: var(--ios-red); }
    .btn-danger:hover { background: var(--ios-red); color: #fff; transform: scale(1.02); }

    .table-responsive { background: var(--ios-card); border-radius: var(--ios-radius); box-shadow: var(--ios-shadow); overflow: hidden; border: 1px solid rgba(0,0,0,0.03); }
    .table-scroll { width: 100%; overflow-x: auto; }
    .ios-table { width: 100%; border-collapse: collapse; min-width: 900px; }
    .ios-table th { text-align: left; padding: 16px 20px; font-size: 12px; font-weight: 600; color: var(--ios-text-sec); text-transform: uppercase; border-bottom: 1px solid var(--ios-border); background: rgba(245, 245, 247, 0.5); }
    .ios-table td { padding: 16px 20px; vertical-align: middle; border-bottom: 1px solid #F0F0F0; font-size: 14px; color: var(--ios-text); transition: background 0.1s; }
    .ios-table tr:hover td { background: #FAFAFC; }
    .ios-table tr:last-child td { border-bottom: none; }

    .user-info { display: flex; align-items: center; gap: 14px; }
    .avatar-circle { width: 44px; height: 44px; border-radius: 50%; background: linear-gradient(135deg, #E0E7FF 0%, #F5F7FF 100%); color: var(--ios-blue); display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 16px; border: 2px solid #fff; box-shadow: 0 2px 8px rgba(0,0,0,0.05); }
    .u-meta h4 { margin: 0; font-size: 14px; font-weight: 600; color: var(--ios-text); }
    .u-meta span { display: block; font-size: 12px; color: var(--ios-text-sec); margin-top: 2px; }
    .search-highlight { background-color: #FFF2CC; color: #B45309; border-radius: 2px; padding: 0 2px; }

    .badge { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; display: inline-block; }
    .badge-user { background: #F2F2F7; color: #636366; }
    .badge-admin { background: #E4EFFF; color: #0071E3; }
    .badge-staff { background: #F0FDF4; color: #15803D; }

    .status-pill { display: inline-flex; align-items: center; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 500; }
    .st-active { background: rgba(52, 199, 89, 0.1); color: var(--ios-green); }
    .st-banned { background: rgba(255, 59, 48, 0.1); color: var(--ios-red); }
    
    .action-row { display: flex; gap: 8px; justify-content: flex-end; }
    .icon-btn { width: 32px; height: 32px; border-radius: 8px; display: flex; align-items: center; justify-content: center; background: #fff; border: 1px solid #D1D1D6; color: #636366; cursor: pointer; transition: all 0.2s; text-decoration: none; }
    .icon-btn:hover { background: #F2F2F7; transform: translateY(-1px); color: #000; }
    
    .dropdown { position: relative; display: inline-block; }
    .dropdown-content { display: none; position: absolute; right: 0; top: 36px; background-color: white; min-width: 180px; box-shadow: 0 10px 30px rgba(0,0,0,0.12); border-radius: 12px; z-index: 100; padding: 8px; border: 1px solid rgba(0,0,0,0.04); animation: fadein 0.2s; }
    @keyframes fadein { from { opacity:0; transform: translateY(5px); } to { opacity:1; transform:translateY(0); } }
    .dropdown-content a, .dropdown-content button { color: var(--ios-text); padding: 10px 12px; text-decoration: none; display: flex; align-items: center; gap: 8px; font-size: 13px; border-radius: 8px; width: 100%; text-align: left; background: none; border: none; cursor: pointer; }
    .dropdown-content a:hover, .dropdown-content button:hover { background-color: #F5F5F7; }
    .dropdown-content.show {display:block;position:fixed;z-index:1600;top:auto;right:auto;overflow-y:auto;max-height:min(380px,72vh);width:220px;background:var(--il-paper);border-color:var(--il-rule)}
    .dropdown-content.show button{color:var(--il-ink);min-height:40px}
    .dropdown-content.show button:hover{background:var(--il-glow)}
    .dropdown-content.show form{margin:0}
    .dropdown-content.show [name=delete_id]{color:var(--il-tone);border-top:1px solid var(--il-rule)}
    .ios-select:disabled{opacity:.8}
    .dropdown-content.show {display:block}

    .pagination { padding: 15px 20px; border-top: 1px solid #F0F0F0; display: flex; justify-content: space-between; align-items: center; }
    
    .modal-backdrop { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.4); backdrop-filter: blur(8px); z-index: 1000; display: none; align-items: center; justify-content: center; }
    .modal-content { background: #fff; padding: 30px; border-radius: 20px; width: 100%; max-width: 500px; box-shadow: 0 20px 40px rgba(0,0,0,0.2); position: relative; animation: slideUp 0.3s cubic-bezier(0.16, 1, 0.3, 1); max-height: 90vh; overflow-y: auto; }
    @keyframes slideUp { from { transform: scale(0.95) translateY(10px); opacity: 0; } to { transform: scale(1) translateY(0); opacity: 1; } }

    .form-group { margin-bottom: 16px; }
    .form-label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: var(--ios-text-sec); }
    .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }

    .toast { padding: 16px; border-radius: 12px; margin-bottom: 20px; font-size: 14px; font-weight: 500; display: flex; align-items: center; gap: 10px; }
    .toast-success { background: #F0FDF4; color: #166534; border: 1px solid #BBF7D0; }
    .toast-error { background: #FEF2F2; color: #991B1B; border: 1px solid #FECACA; }
    
    /* 🌟 MULTI-SELECT CUSTOM DROPDOWNS & UI */
    .ios-segmented-control { display: flex; background: #E5E5EA; padding: 3px; border-radius: 10px; margin-bottom: 20px; }
    .ios-segmented-control label { flex: 1; text-align: center; position: relative; cursor: pointer; margin: 0; }
    .ios-segmented-control input { position: absolute; opacity: 0; }
    .ios-segmented-control span { display: block; padding: 8px 0; font-size: 13px; font-weight: 600; color: #8E8E93; border-radius: 8px; transition: 0.2s; z-index: 2; position: relative; }
    .ios-segmented-control input:checked + span { background: #fff; color: #1D1D1F; box-shadow: 0 2px 6px rgba(0,0,0,0.08); }

    .rate-step { background: #FAFAFC; border: 1px solid #E5E5EA; border-radius: 12px; padding: 16px; margin-bottom: 15px; position: relative; }

    .custom-dropdown { position: relative; width: 100%; }
    .custom-dropdown-header { background: #fff; border: 1px solid #D2D2D7; padding: 12px 14px; border-radius: 8px; cursor: pointer; display: flex; justify-content: space-between; align-items: center; font-size: 14px; color: var(--ios-text); transition: 0.2s; }
    .custom-dropdown-header:hover { border-color: var(--ios-blue); box-shadow: 0 0 0 3px rgba(0, 113, 227, 0.1); }
    .custom-dropdown-body { position: absolute; top: 100%; left: 0; width: 100%; background: #fff; border: 1px solid #D2D2D7; border-radius: 8px; margin-top: 6px; z-index: 1000; box-shadow: 0 10px 30px rgba(0,0,0,0.12); display: none; overflow: hidden; animation: fadein 0.2s; }
    .custom-dropdown-body.show { display: block; }
    .custom-dropdown-body input.ios-input { margin: 10px; width: calc(100% - 20px); border: 1px solid #E5E5EA; background: #F9F9FB; }
    .custom-dropdown-list { list-style: none; margin: 0; padding: 0; max-height: 220px; overflow-y: auto; }
    /* Make list items full click area */
    .custom-dropdown-list li { padding: 0; border-bottom: 1px solid #F5F5F7; transition: background 0.1s; }
    .custom-dropdown-list li label { padding: 12px 16px; display: flex; align-items: center; width: 100%; cursor: pointer; margin: 0; font-size: 13px; line-height: 1.4; }
    .custom-dropdown-list li:hover { background: #F0F7FF; }

    .preview-box { margin-top: 10px; font-size: 13px; color: var(--ios-text-sec); padding: 12px; background: #fff; border-radius: 8px; border: 1px dashed #D2D2D7; text-align: center; }

    @media (max-width: 768px) {
        .form-row { grid-template-columns: 1fr; }
        .ios-container { padding: 15px 10px; }
        .stat-card { padding: 16px; }
        .ios-segmented-control span { font-size: 12px; }
    }

    .il-site .il-roster .il-section-head{gap:10px;flex-wrap:wrap;margin-bottom:20px}
    .il-site .il-roster .il-heading{font-size:clamp(26px,3vw,36px);margin:0}
    .il-site .il-roster .ios-btn.btn-primary{justify-content:center}
    .il-roster .il-contacts{display:flex;gap:8px;flex-wrap:wrap}
    .il-site .il-roster .stat-card .stat-icon,.il-site .il-roster .il-contacts .ios-btn,.il-site .il-roster .avatar-circle{background:var(--il-glow)!important;color:var(--il-tone)!important;border:0!important}
    .il-site .il-roster .stat-icon svg{width:21px;height:21px}
    .il-site .il-roster :is(.ios-btn,.icon-btn){min-height:40px}
    .il-site .il-roster .icon-btn{width:42px;height:42px;background:var(--il-glow);color:var(--il-tone);border:0;border-radius:13px}
    .il-site .il-roster .toolbar{gap:12px;flex-wrap:wrap}
    .il-site .il-roster :is(.toast,.user-info,.u-meta){max-width:100%;min-width:0;overflow-wrap:anywhere}
    .il-site .il-roster .toast{display:flex;opacity:1}
    .il-site .il-roster .search-wrap{min-width:0;flex-wrap:wrap}
    .il-site .il-roster .search-wrap input{flex:1 1 165px;min-width:0}
    .il-site .dropdown-content.show{margin:0;inset:auto;box-sizing:border-box;color:var(--il-ink);background:var(--il-paper);border:1px solid var(--il-rule);position:fixed}
    .il-site .dropdown-content.show form{display:block}
    .il-site .dropdown-content.show :is(a,button){color:var(--il-ink)}
    .il-site .dropdown-content.show button:hover{background:var(--il-glow)}
    .il-site .modal-backdrop .modal-content{max-height:90dvh;overflow-y:auto}
    @media(max-width:760px) {
        .il-site .il-roster{padding:0;margin:16px auto}
        .il-site .il-roster .stats-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
        .il-site .il-roster .stat-card{padding:14px!important;min-width:0}
        .il-site .il-roster .stat-card .stat-value{font-size:clamp(18px,4vw,23px);overflow-wrap:anywhere}
        .il-site .il-roster .stat-label{font-size:11px}
        .il-site .il-roster .toolbar{display:grid;grid-template-columns:minmax(0,1fr);padding:14px}
        .il-site .il-roster .toolbar .search-wrap{display:grid;grid-template-columns:minmax(0,1fr) 50px}
        .il-site .il-roster .toolbar .search-wrap input{width:100%!important}
        .il-site .il-roster .toolbar .search-wrap select{grid-column:1/-1;width:100%}
        .il-site .il-roster .toolbar select{flex:auto}
        .il-site .il-roster :is(.table-responsive,.table-scroll,.ios-table,.ios-table tbody){display:block;min-width:0!important;width:100%;overflow:visible;box-sizing:border-box}
        .il-site .il-roster .table-responsive{background:transparent!important;border:0;box-shadow:none}
        .il-site .il-roster .ios-table thead{position:absolute;clip-path:inset(50%);width:1px;height:1px;overflow:hidden}
        .il-site .il-roster .ios-table tr{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;padding:16px;margin-bottom:14px;border-radius:var(--il-r);background:var(--il-paper);border:1px solid var(--il-rule);box-shadow:var(--il-shadow)}
        .il-site .il-roster .ios-table td{white-space:normal!important;overflow-wrap:anywhere;display:block;padding:0!important;min-width:0;max-width:100%;border:0}
        .il-site .il-roster .ios-table td:nth-child(3){text-align:right}
        .il-site .il-roster .ios-table td:nth-child(5){text-align:right}
        .il-site .il-roster .ios-table td:is(:first-child,:last-child){grid-column:1/-1}
        .il-site .il-roster .action-row{padding-top:12px;border-top:1px solid var(--il-rule);justify-content:flex-start}
        .il-site .il-roster .action-row .dropdown{margin-left:auto}
        .il-site .il-roster .u-meta :is(h4,span){white-space:normal;overflow-wrap:anywhere}
        .il-site .il-roster .ios-table td div{color:var(--il-ink)!important}
        .il-site .modal-backdrop .modal-content{box-sizing:border-box;max-width:calc(100vw - 22px);padding:20px}
    }
</style>

<div class="ios-container il-roster">
    <div class="il-section-head">
        <h1 class="il-heading">Users</h1>
        <?php if ($isOwner):?><a class="il-light" href="staff_manager.php"><?=lfIcon('layers',16)?> Staff access</a><?php endif;?>
    </div>

    <?php if($success): ?><div class="toast toast-success"><?=lfIcon('check',18)?> <?= lfE($success) ?></div><?php endif; ?>
    <?php if($error): ?><div class="toast toast-error"><?=lfIcon('support',18)?> <?= lfE($error) ?></div><?php endif; ?>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon si-blue"><?=lfIcon('user',18)?></div>
            <div class="stat-label">Total Users</div>
            <div class="stat-value"><?= number_format($stats['total']) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon si-green"><?=lfIcon('wallet',18)?></div>
            <div class="stat-label">Wallet Holdings</div>
            <div class="stat-value"><?= formatCurrency($stats['wallet_total']) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon si-red"><?=lfIcon('close',18)?></div>
            <div class="stat-label">Banned Users</div>
            <div class="stat-value"><?= number_format($stats['banned']) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon si-orange"><?=lfIcon('send',18)?></div>
            <div class="stat-label">Unverified</div>
            <div class="stat-value"><?= number_format($stats['unverified']) ?></div>
        </div>
    </div>

    <div class="toolbar">
        <form class="search-wrap" method="GET" action="users.php">
            <input type="text" name="search" class="ios-input" placeholder="Search name, email, ID..." aria-label="Search users" value="<?= htmlspecialchars($search) ?>">
            <button type="submit" aria-label="Search users" class="ios-btn btn-primary" style="padding: 10px 14px;"><?=lfIcon('search',18)?></button>
            <select aria-label="Filter by role" name="role" class="ios-select" onchange="this.form.submit()">
                <option value="">All Roles</option>
                <option value="user" <?= $role_filter=='user'?'selected':'' ?>>User</option>
                <option value="staff" <?= $role_filter=='staff'?'selected':'' ?>>Staff</option>
                <option value="admin" <?= $role_filter=='admin'?'selected':'' ?>>Admin</option>
            </select>
        </form>
        
        <div class="il-contacts">
            <a href="whatsapp_leads.php" class="ios-btn" style="background: rgba(52, 199, 89, 0.1); color: var(--ios-green); border: 1px solid rgba(52,199,89,0.3);">
                <?=lfIcon('support',18)?> WhatsApp Leads
            </a>

            <?php if($isOwner && $stats['unverified'] > 0): ?>
            <form method="POST" onsubmit="return confirm('Send verification email to <?= $stats['unverified'] ?> users?');" style="margin:0;">
                <input type="hidden" name="lf_csrf" value="<?=generateCsrfToken()?>">
                <button type="submit" name="bulk_verify_mail" class="ios-btn btn-danger">
                    <?=lfIcon('send',18)?> Email Pending (<?= $stats['unverified'] ?>)
                </button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="table-responsive">
        <div class="table-scroll">
            <table class="ios-table">
                <thead>
                    <tr>
                        <th>User Identity</th>
                        <th>Role / Global Rate</th>
                        <th>Wallet</th>
                        <th>Status</th>
                        <th>Activity</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($users)): ?>
                        <tr><td colspan="6" style="text-align:center; padding:50px; color:#86868B;">No matching users.</td></tr>
                    <?php else: ?>
                        <?php foreach($users as $u): 
                            $initial = !empty($u['name']) ? strtoupper(substr($u['name'], 0, 1)) : '?';
                            $role_cls = match($u['role']) { 'admin'=>'badge-admin', 'staff'=>'badge-staff', default=>'badge-user' };
                            $rate_display = "<span style='color:#86868B; font-size:11px;'>Standard</span>";
                            if($u['custom_rate'] < 0) $rate_display = "<span style='color:var(--ios-green); font-weight:700; font-size:11px;'>".abs($u['custom_rate'])."% OFF PROFIT</span>";
                            if($u['custom_rate'] > 0) $rate_display = "<span style='color:var(--ios-red); font-weight:700; font-size:11px;'>+".abs($u['custom_rate'])."% EXTRA PROFIT</span>";
                        ?>
                        <tr>
                            <td>
                                <div class="user-info">
                                    <div class="avatar-circle"><?= lfE($initial) ?></div>
                                    <div class="u-meta">
                                        <h4>
                                            <?= highlight($u['name'], $search) ?>
                                            <?php if($u['is_verified_badge']): ?><?=lfIcon('check',18)?><?php endif; ?>
                                        </h4>
                                        <span><?= highlight($u['email'], $search) ?></span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= $role_cls ?>"><?= ucfirst($u['role']) ?></span>
                                <div style="margin-top:4px;"><?= $rate_display ?></div>
                            </td>
                            <td>
                                <div style="font-weight:700; color:#1D1D1F;"><?= formatCurrency($u['balance']) ?></div>
                                <div style="font-size:11px; color:#86868B;">Spent: <?= formatCurrency($u['total_spent']??0) ?></div>
                            </td>
                            <td>
                                <?php if($u['status']=='active'): ?>
                                    <span class="status-pill st-active"><i class="fa-solid fa-circle" style="font-size:6px; margin-right:6px;"></i> Active</span>
                                <?php else: ?>
                                    <span class="status-pill st-banned"><i class="fa-solid fa-circle" style="font-size:6px; margin-right:6px;"></i> Banned</span>
                                    <?php if($u['ban_reason']): ?><div style="font-size:10px; color:#FF3B30; margin-top:2px; max-width:140px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?= htmlspecialchars($u['ban_reason']) ?>"><?= htmlspecialchars($u['ban_reason']) ?></div><?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="font-size:12px; color:#1D1D1F;"><?= $u['last_login'] ? date('M j, H:i', strtotime($u['last_login'])) : 'Never' ?></div>
                                <div style="font-size:11px; color:#86868B;"><?= lfE($u['last_ip'] ?? 'No IP') ?></div>
                            </td>
                            <td style="text-align:right;">
                                <?php
                                $id=(int)$u['id'];
                                $editable=$isOwner || ($u['role']==='user' && !$u['is_admin']);
                                $displayName=lfE(json_encode($u['name']?:'User #'.$id,JSON_INVALID_UTF8_SUBSTITUTE));
                                ?>
                                <div class="action-row">
                                    <?php if ($editable && $canEdit):?>
                                        <button class="icon-btn" onclick="openEdit(<?=lfE(json_encode($u,JSON_INVALID_UTF8_SUBSTITUTE))?>)" aria-label="Edit account" title="Edit account"><?=lfIcon('user',17)?></button>
                                    <?php endif;?>
                                    <?php if ($editable && $canBalance):?>
                                        <button class="icon-btn" onclick="openFunds(<?=$id?>,<?=$displayName?>)" aria-label="Manage funds" title="Manage funds"><?=lfIcon('wallet',17)?></button>
                                    <?php endif;?>
                                    <?php if ($editable && ($canEdit || ($canBan && $u['role']!=='admin'))):?>
                                    <div class="dropdown">
                                        <button class="icon-btn" onclick="toggleDrop(this)" aria-label="More account actions"><?=lfIcon('menu',17)?></button>
                                        <div class="dropdown-content">
                                            <?php if ($canEdit):?>
                                            <button onclick="openSpecificRate(<?=$id?>,<?=$displayName?>)"><?=lfIcon('chart',16)?> Custom rates</button>
                                            <button onclick="openMail(<?=$id?>,<?=lfE(json_encode($u['email']))?>)"><?=lfIcon('send',16)?> Send email</button>
                                            <?php if (!$u['is_verified']):?>
                                            <form method="post" onsubmit="return confirm('Send a verification link?')">
                                                <input type="hidden" name="lf_csrf" value="<?=generateCsrfToken()?>">
                                                <button name="send_verify" value="<?=$id?>">Send verification link</button>
                                            </form>
                                            <?php endif; endif;?>
                                            <?php if ($canBan && $u['role']!=='admin' && $id!==$actorId):?>
                                            <?php if ($u['status']==='active'):?>
                                                <button onclick="openBanModal(<?=$id?>,<?=$displayName?>)">Suspend account</button>
                                            <?php else:?>
                                                <form method="post" onsubmit="return confirm('Reactivate this account?')">
                                                    <input type="hidden" name="lf_csrf" value="<?=generateCsrfToken()?>">
                                                    <button name="unban_id" value="<?=$id?>">Reactivate account</button>
                                                </form>
                                            <?php endif;?>
                                            <?php if ($isOwner):?>
                                                <form method="post" onsubmit="return confirm('Permanently delete this account? This cannot be undone.')">
                                                    <input type="hidden" name="lf_csrf" value="<?=generateCsrfToken()?>">
                                                    <button name="delete_id" value="<?=$id?>">Delete account</button>
                                                </form>
                                            <?php endif; endif;?>
                                        </div>
                                    </div>
                                    <?php endif;?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <?php if($total_pages > 1): ?>
        <div class="pagination">
            <span style="font-size:13px; color:var(--ios-text-sec);">Page <b><?= $page ?></b> of <?= $total_pages ?></span>
            <div style="display:flex; gap:8px;">
                <?php if($page > 1): ?><a href="?page=<?= $page-1 ?>&search=<?= urlencode($search) ?>&role=<?= urlencode($role_filter) ?>" class="ios-btn" style="background:#fff; border:1px solid #D1D1D6;">Previous</a><?php endif; ?>
                <?php if($page < $total_pages): ?><a href="?page=<?= $page+1 ?>&search=<?= urlencode($search) ?>&role=<?= urlencode($role_filter) ?>" class="ios-btn" style="background:#fff; border:1px solid #D1D1D6;">Next</a><?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<div id="editModal" class="modal-backdrop">
    <div class="modal-content">
        <span class="close-modal" onclick="closeModal('editModal')" style="float:right; cursor:pointer; font-size:20px;">&times;</span>
        <h3 style="margin:0 0 20px 0;">Edit User (Global Rates)</h3>
        <form method="POST">
            <input type="hidden" name="lf_csrf" value="<?=generateCsrfToken()?>">
            <input type="hidden" name="edit_user" value="1"><input type="hidden" name="user_id" id="edit_uid">
            <div class="form-row">
                <div><label class="form-label">Full Name</label><input type="text" name="name" id="edit_name" class="ios-input" style="width:100%;" required></div>
                <div><label class="form-label">Email</label><input type="email" name="email" id="edit_email" class="ios-input" style="width:100%;" required></div>
            </div>
            <div class="form-group" style="margin-top:15px;">
                <label class="form-label">Role</label>
                <select name="role" id="edit_role" <?=!$isOwner?'disabled':''?> class="ios-select" style="width:100%;">
                    <option value="user">User</option><option value="admin">Admin</option><option value="staff">Staff</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Global Rates</label>
                <div style="display:flex; gap:10px;">
                    <select name="rate_type" id="edit_rate_type" class="ios-select"><option value="discount">Discount (-)</option><option value="premium">Surcharge (+)</option></select>
                    <input type="number" name="rate_value" id="edit_rate_val" class="ios-input" placeholder="%" step="0.01" style="flex:1;">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Admin Note</label>
                <textarea name="admin_note" id="edit_note" class="ios-input" rows="2" style="width:100%;"></textarea>
            </div>
            <div style="margin-top:15px; display:flex; flex-direction:column; gap:10px;">
                <label style="display:flex; align-items:center; gap:8px; cursor:pointer;"><input type="checkbox" name="is_verified_badge" id="edit_badge"> <span style="font-size:14px; color:#0071E3;">Verified Badge (Blue Tick)</span></label>
                <label style="display:flex; align-items:center; gap:8px; cursor:pointer;"><input type="checkbox" name="is_verified" id="edit_email_verified"> <span style="font-size:14px; color:#34C759;">Email Verified Status</span></label>
            </div>
            <button type="submit" class="ios-btn btn-primary" style="width:100%; justify-content:center; margin-top:20px;">Save Changes</button>
        </form>
    </div>
</div>

<div id="specificRateModal" class="modal-backdrop">
    <div class="modal-content">
        <span class="close-modal" onclick="closeModal('specificRateModal')" style="float:right; cursor:pointer; font-size:20px;">&times;</span>
        <h3 style="margin:0 0 10px 0;">Specific Custom Rate</h3>
        <p id="rateUserName" style="margin-bottom:15px; color:#86868B;"></p>
        
        <form method="POST">
            <input type="hidden" name="lf_csrf" value="<?=generateCsrfToken()?>">
            <input type="hidden" name="save_specific_rate" value="1">
            <input type="hidden" name="user_id" id="specific_rate_uid">
            
            <div class="ios-segmented-control">
                <label>
                    <input type="radio" name="target_type" value="provider" onchange="updateTargetLevel()">
                    <span>1. Provider</span>
                </label>
                <label>
                    <input type="radio" name="target_type" value="category" onchange="updateTargetLevel()">
                    <span>2. Categories</span>
                </label>
                <label>
                    <input type="radio" name="target_type" value="service" onchange="updateTargetLevel()" checked>
                    <span>3. Services</span>
                </label>
            </div>
            
            <div class="rate-step" id="wrap_provider" style="display:none;">
                <label class="form-label">Select Provider</label>
                <select name="provider_id" id="rate_provider" class="ios-select" style="width:100%; background:#fff; border:1px solid #D2D2D7;" onchange="loadCategoriesFromProvider()">
                    <option value="">-- Select Provider --</option>
                    <?php foreach($providers_data as $p): ?>
                        <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="rate-step" id="wrap_category">
                <label class="form-label">Select API Provider Categories (Multi-Select)</label>
                
                <div class="custom-dropdown" id="cat_dropdown_wrapper">
                    <div class="custom-dropdown-header" onclick="toggleCatDropdown()">
                        <span id="cat_dropdown_text">-- Select Categories (0) --</span>
                        <i class="fa-solid fa-chevron-down" style="color:#86868B;"></i>
                    </div>
                    <div class="custom-dropdown-body" id="cat_dropdown_body">
                        <input type="text" id="cat_search" class="ios-input" placeholder="Search category..." onkeyup="filterCategories()">
                        <ul class="custom-dropdown-list" id="cat_list">
                            <li style="padding:12px; color:#888;">Select a Provider First</li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="rate-step" id="wrap_service">
                <label class="form-label">Select Services (My Rates) (Multi-Select)</label>
                
                <div class="custom-dropdown" id="service_dropdown_wrapper">
                    <div class="custom-dropdown-header" onclick="toggleServiceDropdown()">
                        <span id="service_dropdown_text">-- Select Services (0) --</span>
                        <i class="fa-solid fa-chevron-down" style="color:#86868B;"></i>
                    </div>
                    <div class="custom-dropdown-body" id="service_dropdown_body">
                        <input type="text" id="service_search" class="ios-input" placeholder="Search service by name or ID..." onkeyup="filterServices()">
                        <ul class="custom-dropdown-list" id="service_list">
                            <li style="padding:12px; color:#888;">Select categories first</li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="form-group" style="margin-top:20px;">
                <label class="form-label">Discount or Surcharge (%)</label>
                <div style="display:flex; gap:10px;">
                    <select name="rate_type" id="m_rate_type" class="ios-select" style="background:#F5F5F7;" onchange="updatePreview()">
                        <option value="discount">Discount (-)</option>
                        <option value="premium">Surcharge (+)</option>
                    </select>
                    <input type="number" name="rate_value" id="m_rate_value" class="ios-input" placeholder="%" step="0.01" style="flex:1; background:#F5F5F7;" required oninput="updatePreview()">
                </div>
                
                <div id="rate_preview" class="preview-box">
                    Enter percentage to see real-time price preview.
                </div>
            </div>
            <button type="submit" class="ios-btn btn-primary" style="width:100%; justify-content:center; margin-top:10px; padding:14px; font-size:15px;">Save Custom Rate(s)</button>
        </form>
    </div>
</div>

<div id="banModal" class="modal-backdrop">
    <div class="modal-content">
        <span class="close-modal" onclick="closeModal('banModal')" style="float:right; cursor:pointer;">&times;</span>
        <h3 style="margin:0 0 10px 0; color:var(--ios-red);">Ban User</h3>
        <p id="banUserName" style="margin-bottom:20px; color:#86868B;"></p>
        <form method="POST">
            <input type="hidden" name="lf_csrf" value="<?=generateCsrfToken()?>">
            <input type="hidden" name="ban_user_action" value="1"><input type="hidden" name="user_id" id="ban_uid">
            <label class="form-label">Reason</label>
            <textarea name="ban_reason" class="ios-input" rows="3" style="width:100%;" required placeholder="Reason for suspension..."></textarea>
            <div style="margin-top:15px;">
                <label style="display:flex; align-items:center; gap:8px; cursor:pointer;"><input type="checkbox" name="show_contact" value="1"> <span style="font-size:14px;">Allow WhatsApp Contact Support</span></label>
            </div>
            <button type="submit" class="ios-btn btn-danger" style="width:100%; justify-content:center; margin-top:20px;">Confirm Ban</button>
        </form>
    </div>
</div>

<div id="fundsModal" class="modal-backdrop">
    <div class="modal-content">
        <span class="close-modal" onclick="closeModal('fundsModal')" style="float:right; cursor:pointer;">&times;</span>
        <h3 style="margin:0 0 10px 0;">Manage Wallet</h3>
        <p id="fundUser" style="margin-bottom:20px; color:#86868B;"></p>
        <form method="POST">
            <input type="hidden" name="lf_csrf" value="<?=generateCsrfToken()?>">
            <input type="hidden" name="update_balance" value="1"><input type="hidden" name="user_id" id="fund_uid">
            <div class="form-group"><label class="form-label">Type</label><select name="type" class="ios-select" style="width:100%;"><option value="add">Add Funds (+)</option><option value="deduct">Deduct Funds (-)</option></select></div>
            <div class="form-group"><label class="form-label">Amount</label><input type="number" name="amount" class="ios-input" style="width:100%;" step="any" required></div>
            <div class="form-group"><label class="form-label">Note</label><input type="text" name="reason" class="ios-input" style="width:100%;" placeholder="e.g. Refund" required></div>
            <button type="submit" class="ios-btn btn-primary" style="width:100%; justify-content:center;">Process Transaction</button>
        </form>
    </div>
</div>

<div id="mailModal" class="modal-backdrop">
    <div class="modal-content">
        <span class="close-modal" onclick="closeModal('mailModal')" style="float:right; cursor:pointer;">&times;</span>
        <h3 style="margin:0 0 10px 0;">Send Email</h3>
        <p id="mailUser" style="margin-bottom:20px; color:#86868B;"></p>
        <form method="POST">
            <input type="hidden" name="lf_csrf" value="<?=generateCsrfToken()?>">
            <input type="hidden" name="send_single_mail" value="1"><input type="hidden" name="user_id" id="mail_uid">
            <div class="form-group"><label class="form-label">Subject</label><input type="text" name="subject" class="ios-input" style="width:100%;" required></div>
            <div class="form-group"><label class="form-label">Message</label><textarea name="message" class="ios-input" rows="4" style="width:100%;" required></textarea></div>
            <button type="submit" class="ios-btn btn-primary" style="width:100%; justify-content:center;">Send Message</button>
        </form>
    </div>
</div>

<script>
// JSON Data safely passed from PHP to JS
const servicesData = <?= json_encode($services_data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

// State Tracking
let providerCats = [];
let currentServices = [];

let selectedCategories = new Set();
let selectedServices = new Set();
let selectedServiceCosts = {}; // ADDED FOR PROFIT LOGIC
let selectedServiceRates = {}; 

// Stop Click inside dropdowns from closing them
document.getElementById('cat_dropdown_body').addEventListener('click', e => e.stopPropagation());
document.getElementById('service_dropdown_body').addEventListener('click', e => e.stopPropagation());

function updateTargetLevel() {
    let type = document.querySelector('input[name="target_type"]:checked').value;
    let pWrap = document.getElementById('wrap_provider');
    let cWrap = document.getElementById('wrap_category');
    let sWrap = document.getElementById('wrap_service');
    
    // Always show provider so they can filter
    pWrap.style.display = 'block'; 
    document.getElementById('rate_provider').required = true;
    
    if (type === 'provider') {
        cWrap.style.display = 'none';
        sWrap.style.display = 'none';
    } else if (type === 'category') {
        cWrap.style.display = 'block';
        sWrap.style.display = 'none';
    } else if (type === 'service') {
        cWrap.style.display = 'block';
        sWrap.style.display = 'block';
    }
    updatePreview();
}

function loadCategoriesFromProvider() {
    let provider = document.getElementById('rate_provider').value;
    
    // Clear old selections
    selectedCategories.clear();
    selectedServices.clear();
    selectedServiceCosts = {};
    selectedServiceRates = {};
    document.getElementById('cat_dropdown_text').innerText = '-- Select Categories (0) --';
    document.getElementById('service_dropdown_text').innerText = '-- Select Services (0) --';
    
    if (provider) {
        // Find Provider's Standard Categories directly from servicesData
        providerCats = [...new Set(servicesData.filter(s => s.provider_id == provider).map(s => s.category))];
        renderCatList(providerCats);
    } else {
        providerCats = [];
        document.getElementById('cat_list').innerHTML = '<li style="padding:12px; color:#888;">Select a Provider First</li>';
        document.getElementById('service_list').innerHTML = '<li style="padding:12px; color:#888;">Select categories first</li>';
    }
    updatePreview();
}

// App Icon Matcher
function getAppIcon(name) {
    let n = name.toLowerCase();
    if(n.includes('instagram') || n.includes('ig')) return '<i class="fa-brands fa-instagram" style="color:#E1306C; font-size:16px;"></i>';
    if(n.includes('facebook') || n.includes('fb')) return '<i class="fa-brands fa-facebook" style="color:#1877F2; font-size:16px;"></i>';
    if(n.includes('tiktok')) return '<i class="fa-brands fa-tiktok" style="color:#000000; font-size:16px;"></i>';
    if(n.includes('youtube') || n.includes('yt')) return '<i class="fa-brands fa-youtube" style="color:#FF0000; font-size:16px;"></i>';
    if(n.includes('twitter') || n.includes('x.com')) return '<i class="fa-brands fa-x-twitter" style="color:#000000; font-size:16px;"></i>';
    if(n.includes('telegram') || n.includes('tg')) return '<i class="fa-brands fa-telegram" style="color:#0088cc; font-size:16px;"></i>';
    if(n.includes('spotify')) return '<i class="fa-brands fa-spotify" style="color:#1DB954; font-size:16px;"></i>';
    if(n.includes('snapchat')) return '<i class="fa-brands fa-snapchat" style="color:#FFFC00; text-shadow:0 0 1px #000; font-size:16px;"></i>';
    return '<i class="fa-solid fa-folder-open" style="color:var(--ios-blue); font-size:16px;"></i>';
}

// === CUSTOM MULTI-SELECT CATEGORY DROPDOWN LOGIC ===
function toggleCatDropdown() {
    let body = document.getElementById('cat_dropdown_body');
    body.classList.toggle('show');
    if (body.classList.contains('show')) document.getElementById('cat_search').focus();
}

function filterCategories() {
    let q = document.getElementById('cat_search').value.toLowerCase();
    let filtered = providerCats.filter(c => c.toLowerCase().includes(q));
    renderCatList(filtered);
}

function renderCatList(arr) {
    let list = document.getElementById('cat_list');
    list.innerHTML = '';
    
    if (arr.length === 0) {
        list.innerHTML = '<li style="padding:12px; color:#888;">No categories found</li>';
        return;
    }
    
    let selectAllLi = document.createElement('li');
    selectAllLi.innerHTML = `<label style="font-weight:bold; color:var(--ios-blue);">
        <input type="checkbox" id="cat_select_all" onchange="toggleAllCats(this, '${arr.join('||')}')" style="margin-right:8px;"> Select / Deselect All Listed
    </label>`;
    list.appendChild(selectAllLi);

    arr.forEach(c => {
        let li = document.createElement('li');
        let isChecked = selectedCategories.has(c) ? 'checked' : '';
        li.innerHTML = `<label>
            <input type="checkbox" name="categories[]" value="${c}" class="cat-cb" ${isChecked} onchange="handleCatChange('${c.replace(/'/g, "\\'")}', this.checked)" style="margin-right:8px;">
            <span>${getAppIcon(c)} ${c}</span>
        </label>`;
        list.appendChild(li);
    });
}

function handleCatChange(cat, isChecked) {
    if(isChecked) selectedCategories.add(cat);
    else selectedCategories.remove(cat);
    updateCatUI();
}

function toggleAllCats(cb, arrStr) {
    let arr = arrStr.split('||');
    arr.forEach(c => {
        if(cb.checked) selectedCategories.add(c);
        else selectedCategories.delete(c);
    });
    let cbs = document.querySelectorAll('.cat-cb');
    cbs.forEach(el => el.checked = cb.checked);
    updateCatUI();
}

function updateCatUI() {
    document.getElementById('cat_dropdown_text').innerHTML = `<b style="color:var(--ios-blue);">${selectedCategories.size} Categories Selected</b>`;
    
    // Refresh Services based on selected Categories
    let provider = document.getElementById('rate_provider').value;
    currentServices = servicesData.filter(s => s.provider_id == provider && selectedCategories.has(s.category));
    
    // Remove unselected from Service Set
    let activeSvcIds = new Set(currentServices.map(s => s.id));
    selectedServices.forEach(id => {
        if(!activeSvcIds.has(id)) {
            selectedServices.delete(id);
            delete selectedServiceRates[id];
            delete selectedServiceCosts[id]; // UPDATED
        }
    });
    
    updateServiceUI();
    renderServiceList(currentServices);
}


// === CUSTOM MULTI-SELECT SERVICE DROPDOWN LOGIC ===
function toggleServiceDropdown() {
    let body = document.getElementById('service_dropdown_body');
    body.classList.toggle('show');
    if (body.classList.contains('show')) document.getElementById('service_search').focus();
}

function filterServices() {
    let q = document.getElementById('service_search').value.toLowerCase();
    let filtered = currentServices.filter(s => 
        s.name.toLowerCase().includes(q) || s.id.toString().includes(q)
    );
    renderServiceList(filtered);
}

function renderServiceList(arr) {
    let list = document.getElementById('service_list');
    list.innerHTML = '';
    
    if (arr.length === 0) {
        list.innerHTML = '<li style="padding:12px; color:#888;">No services found for selected categories</li>';
        return;
    }

    // Build array string of IDs including Base Price for profit calculation
    let idsArrStr = arr.map(s => `${s.id}|${s.base_price}|${s.service_rate}`).join('||');
    
    let selectAllLi = document.createElement('li');
    selectAllLi.innerHTML = `<label style="font-weight:bold; color:var(--ios-blue);">
        <input type="checkbox" id="svc_select_all" onchange="toggleAllSvcs(this, '${idsArrStr}')" style="margin-right:8px;"> Select / Deselect All Listed
    </label>`;
    list.appendChild(selectAllLi);

    arr.forEach(s => {
        let li = document.createElement('li');
        let isChecked = selectedServices.has(s.id) ? 'checked' : '';
        let price = parseFloat(s.service_rate).toFixed(2);
        
        li.innerHTML = `<label style="align-items:flex-start;">
            <input type="checkbox" name="services[]" value="${s.id}" class="svc-cb" style="margin-top:4px; margin-right:8px;" ${isChecked} onchange="handleSvcChange(${s.id}, ${s.base_price}, ${s.service_rate}, this.checked)">
            <div style="flex:1; display:flex; justify-content:space-between; width:100%;">
                <span><b>ID: ${s.id}</b> - ${s.name}</span>
                <span style="color:var(--ios-green); font-weight:700; white-space:nowrap; margin-left:10px;">Rs ${price}</span>
            </div>
        </label>`;
        list.appendChild(li);
    });
}

function handleSvcChange(id, cost, rate, isChecked) {
    if(isChecked) {
        selectedServices.add(id);
        selectedServiceCosts[id] = parseFloat(cost);
        selectedServiceRates[id] = parseFloat(rate);
    } else {
        selectedServices.delete(id);
        delete selectedServiceCosts[id];
        delete selectedServiceRates[id];
    }
    updateServiceUI();
}

function toggleAllSvcs(cb, arrStr) {
    let arr = arrStr.split('||');
    arr.forEach(item => {
        let parts = item.split('|');
        let id = parseInt(parts[0]);
        let cost = parseFloat(parts[1]);
        let rate = parseFloat(parts[2]);
        if(cb.checked) {
            selectedServices.add(id);
            selectedServiceCosts[id] = cost;
            selectedServiceRates[id] = rate;
        } else {
            selectedServices.delete(id);
            delete selectedServiceCosts[id];
            delete selectedServiceRates[id];
        }
    });
    let cbs = document.querySelectorAll('.svc-cb');
    cbs.forEach(el => el.checked = cb.checked);
    updateServiceUI();
}

function updateServiceUI() {
    document.getElementById('service_dropdown_text').innerHTML = `<b style="color:var(--ios-blue);">${selectedServices.size} Services Selected</b>`;
    updatePreview();
}


// === 🚀 LIVE REAL TIME PROFIT CALCULATOR LOGIC ===
function updatePreview() {
    let val = parseFloat(document.getElementById('m_rate_value').value) || 0;
    let type = document.getElementById('m_rate_type').value;
    let previewEl = document.getElementById('rate_preview');
    let targetType = document.querySelector('input[name="target_type"]:checked').value;
    
    if (val === 0) {
        previewEl.innerHTML = "Enter percentage to see real-time price preview.";
        previewEl.style.color = "var(--ios-text-sec)";
        return;
    }

    if (targetType === 'service') {
        if (selectedServices.size === 0) {
            previewEl.innerHTML = "Please select at least one service above to see preview.";
            previewEl.style.color = "var(--ios-orange)";
            return;
        }
        
        // Single Service Detail View
        if (selectedServices.size === 1) {
            let sId = Array.from(selectedServices)[0];
            let cost = selectedServiceCosts[sId];
            let rate = selectedServiceRates[sId];
            let profit = rate - cost;

            if (profit <= 0) {
                previewEl.innerHTML = `<span style="color:var(--ios-red);">Warning: Base Price is equal to or less than API Cost. Discount logic won't apply to avoid loss.</span>`;
                return;
            }

            let finalPercent = type === 'discount' ? -val : val;
            let adjustedProfit = profit * (1 + (finalPercent / 100));
            let finalPrice = cost + adjustedProfit;
            let actualProfit = (finalPrice - cost).toFixed(2);
            
            if (type === 'discount') {
                previewEl.innerHTML = `API Cost: Rs ${cost.toFixed(2)} | Current Profit: Rs ${profit.toFixed(2)}<br><br>Selling Rate: Rs ${rate.toFixed(2)} &nbsp;➔&nbsp; <b style="font-size:16px; color:var(--ios-green);">New Price: Rs ${finalPrice.toFixed(2)}</b> <br><small style="color:var(--ios-green); font-weight:600; display:block; margin-top:4px;"><i class="fa-solid fa-arrow-trend-down"></i> User gets discount, Your New Profit is safe: Rs ${actualProfit}</small>`;
            } else {
                previewEl.innerHTML = `API Cost: Rs ${cost.toFixed(2)} | Current Profit: Rs ${profit.toFixed(2)}<br><br>Selling Rate: Rs ${rate.toFixed(2)} &nbsp;➔&nbsp; <b style="font-size:16px; color:var(--ios-red);">New Price: Rs ${finalPrice.toFixed(2)}</b> <br><small style="color:var(--ios-red); font-weight:600; display:block; margin-top:4px;"><i class="fa-solid fa-arrow-trend-up"></i> Price increased, Your New Profit: Rs ${actualProfit}</small>`;
            }
        } else {
            // Multiple Services Summary
            let verb = type === 'discount' ? 'decrease' : 'increase';
            let clr = type === 'discount' ? 'var(--ios-green)' : 'var(--ios-red)';
            previewEl.innerHTML = `<b style="font-size:15px; color:${clr};">${selectedServices.size} Services Selected</b><br><small style="color:${clr}; display:block; margin-top:4px;">PROFIT MARGINS of selected services will ${verb} by ${val}% (API Costs remain safe 100%)</small>`;
        }

    } else if (targetType === 'category') {
        if (selectedCategories.size === 0) {
            previewEl.innerHTML = "Please select at least one category above to see preview.";
            previewEl.style.color = "var(--ios-orange)";
            return;
        }
        let verb = type === 'discount' ? 'decrease' : 'increase';
        let clr = type === 'discount' ? 'var(--ios-green)' : 'var(--ios-red)';
        previewEl.innerHTML = `<b style="font-size:15px; color:${clr};">${selectedCategories.size} Categories Selected</b><br><small style="color:${clr}; display:block; margin-top:4px;">Profit margins of all services inside these categories will ${verb} by ${val}%</small>`;
        
    } else {
        // Generic Provider Preview
        let verb = type === 'discount' ? 'decrease' : 'increase';
        let clr = type === 'discount' ? 'var(--ios-green)' : 'var(--ios-red)';
        let pVal = document.getElementById('rate_provider').value;
        if(pVal) {
            previewEl.innerHTML = `<b style="font-size:15px; color:${clr};">Entire Provider Selected</b><br><small style="color:${clr}; display:block; margin-top:4px;">Profit margins of ALL services linked to this provider will ${verb} by ${val}%</small>`;
        } else {
            previewEl.innerHTML = "Select a provider above.";
        }
    }
}

// Close Dropdowns on outside click
window.onclick = function(e) {
    if (!e.target.closest('#cat_dropdown_wrapper')) {
        let cBody = document.getElementById('cat_dropdown_body');
        if(cBody) cBody.classList.remove('show');
    }
    if (!e.target.closest('#service_dropdown_wrapper')) {
        let sBody = document.getElementById('service_dropdown_body');
        if(sBody) sBody.classList.remove('show');
    }
    if (!e.target.closest('.dropdown')) {
        dismissAccountMenu();
    }
    if (e.target.classList.contains('modal-backdrop')) {
        e.target.style.display = 'none';
    }
}

// Modal Handlers
function openSpecificRate(id, name) { 
    document.getElementById('specific_rate_uid').value = id; 
    document.getElementById('rateUserName').innerText = name; 
    
    // Reset Everything
    document.querySelector('input[name="target_type"][value="service"]').checked = true;
    document.getElementById('rate_provider').value = '';
    document.getElementById('m_rate_value').value = '';
    
    selectedCategories.clear();
    selectedServices.clear();
    selectedServiceCosts = {};
    selectedServiceRates = {};
    
    document.getElementById('cat_dropdown_text').innerText = '-- Select Categories (0) --';
    document.getElementById('service_dropdown_text').innerText = '-- Select Services (0) --';
    
    document.getElementById('cat_list').innerHTML = '<li style="padding:12px; color:#888;">Select a Provider First</li>';
    document.getElementById('service_list').innerHTML = '<li style="padding:12px; color:#888;">Select categories first</li>';

    updateTargetLevel();
    openModal('specificRateModal'); 
}

function openModal(id) { document.getElementById(id).style.display = 'flex'; }
function closeModal(id) { document.getElementById(id).style.display = 'none'; }
function dismissAccountMenu() {
    document.querySelectorAll('.action-row .dropdown-content.show').forEach(el=>{
        if(el.hidePopover && el.matches(':popover-open'))el.hidePopover();
        el.classList.remove('show');
    });
}
document.addEventListener('keydown',e=>{if(e.key==='Escape')dismissAccountMenu()});
window.addEventListener('resize',dismissAccountMenu);
document.addEventListener('click',e=>{ if(e.target.closest('.dropdown-content button'))dismissAccountMenu(); });
function toggleDrop(btn) {
    let content = btn.nextElementSibling;
    const already=content.classList.contains('show');
    dismissAccountMenu();
    if (!already) {
        if (content.showPopover) {
            content.popover='manual';
            content.showPopover();
        }
        content.classList.add('show');
        const r=btn.getBoundingClientRect();
        content.style.left=Math.max(10,Math.min(innerWidth-230,r.right-220))+'px';
        content.style.top=Math.max(10,Math.min(innerHeight-content.offsetHeight-10,r.bottom+6))+'px';
    }
}

function openEdit(u) {
    document.getElementById('edit_uid').value = u.id;
    document.getElementById('edit_name').value = u.name;
    document.getElementById('edit_email').value = u.email;
    document.getElementById('edit_role').value = u.role || 'user';
    document.getElementById('edit_role').disabled = !<?=json_encode($isOwner)?> || Number(u.id)===<?=$actorId?>;
    document.getElementById('edit_note').value = u.admin_note;
    document.getElementById('edit_badge').checked = (u.is_verified_badge == 1);
    document.getElementById('edit_email_verified').checked = (u.is_verified == 1);
    let rate = parseFloat(u.custom_rate);
    if(rate < 0) {
        document.getElementById('edit_rate_type').value = 'discount';
        document.getElementById('edit_rate_val').value = Math.abs(rate);
    } else {
        document.getElementById('edit_rate_type').value = 'premium';
        document.getElementById('edit_rate_val').value = rate;
    }
    openModal('editModal');
}

function openBanModal(id, name) { document.getElementById('ban_uid').value = id; document.getElementById('banUserName').innerText = name; openModal('banModal'); }
function openFunds(id, name) { document.getElementById('fund_uid').value = id; document.getElementById('fundUser').innerText = name; openModal('fundsModal'); }
function openMail(id, email) { document.getElementById('mail_uid').value = id; document.getElementById('mailUser').innerText = email; openModal('mailModal'); }
</script>

<?php include '_footer.php'; ?>