<?php
require_once __DIR__.'/includes/helpers.php';
require_once __DIR__.'/includes/meta.php';
$b=lfBrand();
$fields=['name'=>90,'email'=>190,'subject'=>150,'message'=>4000];
$posted=[];
$error='';
$sent=$_SESSION['lf_inquiry_sent']??null;
unset($_SESSION['lf_inquiry_sent']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken((string)($_POST['csrf_token']??''))) throw new DomainException('Please refresh the form and try again.');
        foreach ($fields as $name=>$max) {
            $posted[$name]=trim((string)($_POST[$name]??''));
            if ($posted[$name]==='' || mb_strlen($posted[$name])>$max) throw new DomainException('Please check the '.$name.' field.');
        }
        if (!filter_var($posted['email'],FILTER_VALIDATE_EMAIL)) throw new DomainException('Enter a valid email address.');
        if (time()-($_SESSION['lf_inquiry_time']??0)<60 ||
            lfQuery($db,'SELECT COUNT(*) FROM lf_inquiries WHERE email=? AND created_at>DATE_SUB(NOW(),INTERVAL 1 HOUR)',[$posted['email']])->fetchColumn()>=5) {
            throw new DomainException('Please wait before sending another inquiry.');
        }
        lfQuery($db,'INSERT INTO lf_inquiries(name,email,subject,message) VALUES(?,?,?,?)',array_values($posted));
        $_SESSION['lf_inquiry_sent']=(int)$db->lastInsertId();
        $_SESSION['lf_inquiry_time']=time();
        header('Location: contact.php',true,303);exit;
    } catch (Throwable $e) {
        $error=$e instanceof DomainException?$e->getMessage():'Your message could not be saved. Please try again later.';
    }
}
lfStart($db);
?>
<main class="il-wrap il-page il-columns">
<div data-enter><small class="il-kicker"><?=lfIcon('support',17)?> Contact</small>
<h1 class="il-heading">Tell me about your project.</h1>
<p class="il-copy">Include your goals, timeline and budget. For an existing order, open a support ticket so the conversation stays linked to your account.</p>
<div class="il-contact-list">
<?php if ($b['show_contact']==='1' && $b['whatsapp_number']):?><a class="il-path" href="https://wa.me/<?=lfE($b['whatsapp_number'])?>"><span class="il-badge"><?=lfIcon('support')?></span><span><b>WhatsApp</b><small>+<?=lfE($b['whatsapp_number'])?></small></span><?=lfIcon('out',17)?></a><?php endif; ?>
<?php if ($b['show_contact']==='1' && $b['contact_email']):?><a class="il-path" href="mailto:<?=lfE($b['contact_email'])?>"><span class="il-badge"><?=lfIcon('send')?></span><span><b>Email</b><small><?=lfE($b['contact_email'])?></small></span></a><?php endif; ?>
<a class="il-path" href="user/tickets.php"><span class="il-badge"><?=lfIcon('order')?></span><span><b>Order support</b><small><?=isLoggedIn()?'Your support tickets':'Sign in to open a ticket'?></small></span><?=lfIcon('arrow',17)?></a>
</div></div>
<form class="lf-card il-form" method="post">
<?php if ($sent):?><p role="status">Message saved. Your inquiry number is #<?=(int)$sent?>.</p><?php endif;?>
<?php if ($error):?><p role="alert"><?=lfE($error)?></p><?php endif;?>
<input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
<?php foreach ($fields as $name=>$max):?><label><?=ucfirst($name)?>
<?php if ($name==='message'):?><textarea name="message" rows="5" maxlength="4000" required><?=lfE($posted[$name]??'')?></textarea>
<?php else:?><input name="<?=$name?>" type="<?=$name==='email'?'email':'text'?>" maxlength="<?=$max?>" required value="<?=lfE($posted[$name]??'')?>"><?php endif;?></label><?php endforeach;?>
<button type="submit">Send inquiry</button>
</form></main>
<?php lfFinish();
