<?php
include '_header.php';

$error = '';
$success = '';

// Handle Password Change
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $current_pass = $_POST['current_password'];
    $new_pass = $_POST['new_password'];
    $confirm_pass = $_POST['confirm_password'];
    
    // Get current user
    $stmt = $db->prepare("SELECT password_hash FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!verifyCsrfToken((string)($_POST['csrf_token']??''))) {
        $error='Refresh the page and try again.';
    } elseif ($new_pass !== $confirm_pass) {
        $error = 'New passwords do not match.';
    } elseif (strlen($new_pass) < 12) {
        $error = 'New password must be at least 12 characters long.';
    } elseif (password_verify($current_pass, $user['password_hash'])) {
        // Update password
        $new_hash = password_hash($new_pass,defined('PASSWORD_ARGON2ID')?PASSWORD_ARGON2ID:PASSWORD_DEFAULT);
        $stmt = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $stmt->execute([$new_hash, $_SESSION['user_id']]);
        $success = 'Password changed successfully!';
    } else {
        $error = 'Incorrect current password.';
    }
}
?>

<div class="il-panel" style="max-width:640px;display:flex;align-items:center;gap:16px;margin-bottom:18px">
    <img src="<?=lfE(lfImage($is_super_admin?'owner_image':'site_logo'))?>" alt="" width="74" height="74" style="object-fit:cover;border-radius:50%;border:2px solid var(--il-rule)">
    <div><span class="il-kicker"><?=lfE(lfBrand()['site_name'])?></span><h1 class="il-heading" style="font-size:26px;margin:4px 0;overflow-wrap:anywhere"><?=lfE($is_super_admin?lfBrand()['owner_name']:'Staff profile')?></h1>
    <?php if (hasPermission('access_settings')):?><a href="theme_editor.php" style="color:var(--il-tone)">Edit brand profile</a><?php endif;?></div></div>

<?php if ($error): ?><div class="message error"><?php echo $error; ?></div><?php endif; ?>
<?php if ($success): ?><div class="message success"><?php echo $success; ?></div><?php endif; ?>

<div class="il-panel" style="max-width:640px">
    <h2>Change Password</h2>
    <form action="profile.php" method="POST" class="il-form"><input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
        <input type="hidden" name="change_password" value="1">
        
        <div class="form-group">
            <label for="current_password">Current Password</label>
            <input type="password" id="current_password" name="current_password" class="form-control" required>
        </div>
        <div class="form-group">
            <label for="new_password">New Password</label>
            <input type="password" id="new_password" name="new_password" class="form-control" required>
        </div>
        <div class="form-group">
            <label for="confirm_password">Confirm New Password</label>
            <input type="password" id="confirm_password" name="confirm_password" class="form-control" required>
        </div>
        
        <button type="submit" class="il-action">Update Password</button>
    </form>
</div>

<?php include '_footer.php'; ?>
