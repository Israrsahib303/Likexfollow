<?php
require_once __DIR__.'/includes/helpers.php';
require_once __DIR__.'/includes/customer_auth.php';
require_once __DIR__.'/includes/google_config.php';
header('Cache-Control: private, no-store');
require_once __DIR__.'/includes/meta.php';
if (isset($_GET['product']) && (int)$_GET['product']>0) {
    $_SESSION['lf_intent']=['product'=>(int)$_GET['product'],'until'=>time()+900];
}
if (isset($_GET['service']) && (int)$_GET['service']>0) {
    $_SESSION['lf_intent']=['service'=>(int)$_GET['service'],'quantity'=>max(0,(int)($_GET['quantity']??0)),'until'=>time()+900];
}

$error=match($_GET['error']??'') {
    'google_link'=>'Sign in with your existing password to connect Google. You can also leave the box unchecked to sign in normally.',
    'google_failed'=>'Google sign-in could not be completed. Try again.',
    'otp_mail'=>'A sign-in code could not be sent. Wait a minute or contact support.',
    default=>isset($_GET['banned'])?'Account unavailable. Contact support.':''
};
$ban_reason='';
$ban_contact=0;
$ip_address=$_SERVER['REMOTE_ADDR']??'';
if ($_SERVER['REQUEST_METHOD']==='GET' && !isset($_SESSION['lf_google_link']) && !isLoggedIn() && isset($_COOKIE['remember_me'])) {
    if (lfResumeCustomer($db,(string)$_COOKIE['remember_me'])) redirect('user/index.php');
    lfRememberCookie('');
}

function getLoginAttempts($db, $ip) {
    $stmt = $db->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND attempt_time > (NOW() - INTERVAL 15 MINUTE)");
    $stmt->execute([$ip]);
    return $stmt->fetchColumn();
}
function logFailedAttempt($db, $ip) {
    $db->prepare("INSERT INTO login_attempts (ip_address) VALUES (?)")->execute([$ip]);
}
function clearLoginAttempts($db, $ip) {
    $db->prepare("DELETE FROM login_attempts WHERE ip_address = ?")->execute([$ip]);
}

if ($_SERVER['REQUEST_METHOD']==='POST') {
    $email=trim((string)($_POST['email']??''));
    if (getLoginAttempts($db,$ip_address)>=5) $error='Too many attempts. Try again in 15 minutes.';
    elseif (!verifyCsrfToken((string)($_POST['csrf_token']??''))) $error='Refresh this page before signing in.';
    else {
        $u=lfQuery($db,"SELECT * FROM users WHERE email=?",[$email])->fetch();
        if (!$u || !password_verify((string)($_POST['password']??''),$u['password_hash'])) {
            logFailedAttempt($db,$ip_address);
            $error='Invalid email or password.';
        } elseif ($u['is_admin'] || $u['role']==='admin') {
            $error='Use the administrator sign-in page for this account.';
        } elseif ($u['status']!=='active') {
            $ban_reason=$u['ban_reason']?:'Your account is suspended.';
            $ban_contact=(int)$u['ban_show_contact'];
            $error='Account suspended.';
        } else {
            clearLoginAttempts($db,$ip_address);
            try {
                if (isset($_POST['connect_google']) && ($_SESSION['lf_google_link']['id']??null)===(int)$u['id']) {
                    $_SESSION['lf_google_link']['confirmed']=true;
                } else unset($_SESSION['lf_google_link']);
                if ($u['two_step_auth']) {
                    session_regenerate_id(true);
                    lfSendCode($db,(int)$u['id'],'login');
                    redirect('verify_login.php');
                }
                lfEnterCustomer($db,$u,isset($_POST['remember_me']));
                redirect('user/index.php');
            } catch (DomainException $e) { $error=$e->getMessage(); }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <?=lfMeta($db,basename(__FILE__))?>




    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        :root {
            --primary: #4f46e5;
            --primary-hover: #4338ca;
            --primary-light: #eef2ff;
            --text-dark: #1e293b;
            --text-light: #64748b;
            --border: #e2e8f0;
            --bg: #f8fafc;
            --radius-box: 24px;
            --radius-input: 14px;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }

        body {
            background-color: var(--bg);
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        /* --- ✨ SMOOTH LOGIN CARD --- */
        .login-card {
            background: white;
            width: 100%;
            max-width: 400px;
            padding: 35px 30px;
            border-radius: var(--radius-box);
            box-shadow: 0 20px 40px -10px rgba(0, 0, 0, 0.08), 0 0 0 1px rgba(0,0,0,0.03);
            position: relative;
            transform: translateY(0);
            transition: transform 0.3s ease;
        }

        /* Header Area */
        .header { text-align: center; margin-bottom: 30px; }
        .logo { height: 42px; margin-bottom: 12px; object-fit: contain; transition: transform 0.3s; }
        .logo:hover { transform: scale(1.05); }
        .brand-title { font-size: 1.4rem; font-weight: 800; color: var(--text-dark); margin: 0; letter-spacing: -0.5px; }
        .welcome-text { font-size: 0.9rem; color: var(--text-light); margin-top: 5px; font-weight: 500; }

        /* Form Groups */
        .form-group { position: relative; margin-bottom: 16px; }
        
        .input-icon {
            position: absolute; left: 16px; top: 50%; transform: translateY(-50%);
            color: #94a3b8; font-size: 1rem; transition: color 0.2s;
        }

        .toggle-password {
            position: absolute; right: 16px; top: 50%; transform: translateY(-50%);
            color: #94a3b8; cursor: pointer; font-size: 1rem; transition: color 0.2s;
        }
        .toggle-password:hover { color: var(--primary); }

        /* Smooth Inputs */
        .form-input {
            width: 100%;
            padding: 14px 45px; /* Comfortable padding */
            border: 2px solid var(--border);
            border-radius: var(--radius-input);
            font-size: 0.95rem; font-weight: 500; color: var(--text-dark);
            outline: none; background: #fff;
            transition: all 0.2s ease-in-out;
        }

        .form-input:focus {
            border-color: var(--primary);
            background: #fff;
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1);
        }
        .form-input:focus + .input-icon { color: var(--primary); }

        /* Options Row */
        .options-row {
            display: flex; justify-content: space-between; align-items: center;
            font-size: 0.85rem; margin-bottom: 20px;
        }
        
        .remember-label {
            display: flex; align-items: center; gap: 8px; color: var(--text-light);
            cursor: pointer; font-weight: 500;
        }
        .remember-label input {
            accent-color: var(--primary); width: 16px; height: 16px; cursor: pointer;
        }
        
        .forgot-link { color: var(--primary); text-decoration: none; font-weight: 600; transition: 0.2s; }
        .forgot-link:hover { text-decoration: underline; color: var(--primary-hover); }

        /* --- 💡 SMART TOOLTIP CSS --- */
        [data-tooltip]:hover::after {
            content: attr(data-tooltip);
            position: absolute;
            bottom: 115%; left: 50%; transform: translateX(-50%);
            background: #1e293b; color: #fff;
            padding: 6px 12px; border-radius: 8px;
            font-size: 0.75rem; font-weight: 600;
            white-space: nowrap; opacity: 0; animation: tooltipFade 0.3s forwards;
            pointer-events: none; z-index: 10;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
        }
        [data-tooltip]:hover::before { /* Tiny Arrow */
            content: ''; position: absolute; bottom: 105%; left: 50%; transform: translateX(-50%);
            border: 5px solid transparent; border-top-color: #1e293b;
            opacity: 0; animation: tooltipFade 0.3s forwards;
        }
        @keyframes tooltipFade { to { opacity: 1; transform: translateX(-50%) translateY(-5px); } }

        /* Buttons */
        .btn-primary {
            width: 100%;
            background: var(--primary);
            color: white;
            padding: 14px;
            border: none;
            border-radius: var(--radius-input);
            font-weight: 700; font-size: 1rem;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 4px 6px -1px rgba(79, 70, 229, 0.2);
        }
        .btn-primary:hover { 
            background: var(--primary-hover); 
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(79, 70, 229, 0.3);
        }

        .divider {
            display: flex; align-items: center; color: #cbd5e1; 
            font-size: 0.8rem; margin: 25px 0; font-weight: 600; text-transform: uppercase;
        }
        .divider::before, .divider::after { content: ''; flex: 1; height: 1px; background: #e2e8f0; }
        .divider span { padding: 0 15px; color: #94a3b8; }

        .btn-google {
            display: flex; align-items: center; justify-content: center; gap: 10px;
            width: 100%; padding: 12px;
            background: #fff; border: 1px solid var(--border);
            border-radius: var(--radius-input);
            color: var(--text-dark); font-size: 0.95rem; font-weight: 600;
            text-decoration: none; transition: 0.2s;
        }
        .btn-google:hover { background: #f8fafc; border-color: #cbd5e1; }

        /* Footer */
        .card-footer {
            text-align: center;
            margin-top: 25px;
            font-size: 0.9rem;
            color: var(--text-light);
            font-weight: 500;
        }
        .card-footer a { color: var(--primary); font-weight: 700; text-decoration: none; }
        .card-footer a:hover { text-decoration: underline; }

        /* Error Box */
        .error-msg {
            background: #fee2e2; border: 1px solid #fecaca; color: #b91c1c;
            padding: 10px; border-radius: 10px; font-size: 0.85rem; text-align: center;
            margin-bottom: 20px; font-weight: 600;
            display: flex; align-items: center; justify-content: center; gap: 8px;
        }

        /* --- CUSTOM GLASS POPUP (FOR BANNED USER) --- */
        .glass-popup-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.7); backdrop-filter: blur(8px); display: none; justify-content: center; align-items: center; z-index: 9999; animation: fadeIn 0.3s ease; }
        .glass-popup { background: rgba(255, 255, 255, 0.9); width: 90%; max-width: 350px; padding: 30px; border-radius: 20px; text-align: center; border: 1px solid rgba(255,255,255,0.5); box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5); animation: zoomIn 0.3s cubic-bezier(0.16, 1, 0.3, 1); }
        .gp-icon { width: 60px; height: 60px; background: #fee2e2; color: #ef4444; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.8rem; margin: 0 auto 15px; }
        .gp-title { font-size: 1.4rem; font-weight: 800; color: #1e293b; margin: 0 0 10px; }
        .gp-text { font-size: 0.95rem; color: #64748b; line-height: 1.5; margin-bottom: 25px; }
        
        .gp-btn { width: 100%; padding: 12px; background: #334155; color: white; font-weight: 700; border: none; border-radius: 12px; cursor: pointer; transition: 0.2s; }
        .gp-btn:hover { background: #1e293b; transform: translateY(-2px); }
        
        .gp-btn-wa { background: #25D366; color: white; margin-bottom: 10px; display: flex; align-items: center; justify-content: center; gap: 8px; text-decoration: none; border-radius: 12px; font-weight: 700; padding: 12px; transition: 0.2s; }
        .gp-btn-wa:hover { background: #1ebc59; transform: translateY(-2px); }

        @keyframes fadeIn { from { opacity:0; } to { opacity:1; } }
        @keyframes zoomIn { from { transform: scale(0.8); opacity: 0; } to { transform: scale(1); opacity: 1; } }
    </style>
<link rel="stylesheet" href="<?=lfE(lfAsset('assets/css/lf.css'))?>">
    <script defer src="<?=lfE(lfAsset('assets/js/lf.js'))?>"></script>
<?php lfDesignHead('auth'); ?>
<link rel="stylesheet" href="<?=lfE(lfAsset('assets/css/access.css'))?>">
<script defer src="<?=lfE(lfAsset('assets/js/access.js'))?>"></script>
</head>
<body class="il-auth">
    <div class="il-air" aria-hidden="true"></div>
    <template id="il-eye-icons"><?=lfIcon('eye',19)?><?=lfIcon('eye-off',19)?></template>
    <a href="./" class="auth-home"><?=lfIcon('home',16)?> Home</a>

    <div class="login-card">
        
        <div class="header">
            <a href="./" class="il-auth-brand"><?=lfLogo()?></a>
            <h1>Welcome back</h1>
            <p class="welcome-text">Sign in to manage your orders.</p>
        </div>

        <?php if ($error && empty($ban_reason)): ?>
            <div class="error-msg">
                <?=lfIcon('support',18)?> <?=lfE($error)?>
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST" id="loginForm">
            <?php if (($_SESSION['lf_google_link']['expires']??0)>=time()): ?>
            <label><input type="checkbox" name="connect_google" value="1"> Connect my verified Google account after sign-in</label>
            <?php endif; ?>
            <input type="hidden" name="csrf_token" value="<?php echo generateCsrfToken(); ?>">
            
            <div class="form-group" data-tooltip="Enter your registered email">
                <span class="input-icon"><?=lfIcon('mail',18)?></span>
                <input type="email" name="email" id="email" autocomplete="username" class="form-input" aria-label="Email address" placeholder="Email address" required value="<?= lfE($email ?? '') ?>">
            </div>

            <div class="form-group" data-tooltip="Enter your secure password">
                <span class="input-icon"><?=lfIcon('lock',18)?></span>
                <input type="password" name="password" id="password" autocomplete="current-password" class="form-input" aria-label="Password" placeholder="Password" required>
            </div>

            <div class="options-row">
                <label class="remember-label" data-tooltip="Keeps you logged in for 30 days">
                    <input type="checkbox" name="remember_me" checked> Remember me
                </label>
                <a href="forgot_password.php" class="forgot-link">Forgot password?</a>
            </div>

            <button type="submit" class="btn-primary" >Sign in <?=lfIcon('arrow',18)?></button>
        </form>

        <?php if (function_exists('getGoogleLoginUrl') && $gUrl = getGoogleLoginUrl()): ?>
            <div class="divider"><span>OR CONTINUE WITH</span></div>
            <a href="<?=lfE($gUrl)?>" class="btn-google" data-tooltip="Fast login via Google account">
                <img src="https://www.svgrepo.com/show/475656/google-color.svg" width="18" alt=""> Sign in with Google
            </a>
        <?php endif; ?>

        <div class="card-footer">
            New here? <a href="register.php">Create an account</a>
        </div>
    </div>

    <div id="banPopup" class="glass-popup-overlay">
        <div class="glass-popup">
            <div class="gp-icon"><i class="fa-solid fa-ban"></i></div>
            <h2 class="gp-title">Account Suspended</h2>
            <p class="gp-text" id="banMsg">Your account has been restricted.</p>
            
            <a href="#" id="banWaBtn" target="_blank" class="gp-btn-wa" style="display:none;">
                <i class="fa-brands fa-whatsapp"></i> Contact Support
            </a>
            
            <button class="gp-btn" onclick="document.getElementById('banPopup').style.display='none'">Understand</button>
        </div>
    </div>

    <script>
        // --- HANDLE BAN POPUP ---
        <?php if(!empty($ban_reason)): ?>
            const reason = <?=json_encode($ban_reason,JSON_HEX_TAG|JSON_INVALID_UTF8_SUBSTITUTE)?>;
            const allowContact = <?= $ban_contact ?>;
            const adminWa = <?=json_encode(lfBrand()['whatsapp_number'])?>;

            document.getElementById('banMsg').innerText = reason;
            
            if(allowContact == 1 && adminWa !== '') {
                const btn = document.getElementById('banWaBtn');
                btn.style.display = 'flex';
                btn.href = "https://wa.me/" + adminWa.replace(/[^0-9]/g, '');
            }
            
            document.getElementById('banPopup').style.display = 'flex';
        <?php endif; ?>

        try {localStorage.removeItem('beast_bio_auth');} catch {}
    </script>

</body>
</html>