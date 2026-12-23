<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/iron_core.php';
requireAdmin();
activateIronCore();
if (!hasPermission('access_settings')) { http_response_code(403); exit; }
$brand=lfBrand();
$defaults=lfBrandDefaults();
$colors=['theme_primary'=>'Primary','theme_hover'=>'Deep accent','theme_accent'=>'Highlight','bg_color'=>'Page','card_color'=>'Surface','text_color'=>'Text','text_muted_color'=>'Secondary text'];
$fields=['site_name'=>['Brand name',60],'owner_name'=>['Display name',70],'hero_heading'=>['Headline',110],
    'hero_text'=>['Introduction',350],'owner_bio'=>['About me',1200],'contact_email'=>['Public email',150],
    'whatsapp_number'=>['WhatsApp number with country code',23],'pwa_name'=>['App name (optional)',60],'pwa_short_name'=>['Short app name (optional)',20]];
$uploads=['site_logo'=>'Logo','site_favicon'=>'Browser icon','owner_image'=>'Portrait'];
$options=['show_owner'=>'Show profile','show_contact'=>'Show contact shortcuts','ui_motion'=>'Enable animations'];
$notice='';
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $created=[];
    try {
        if (!verifyCsrfToken((string)($_POST['csrf_token']??''))) throw new DomainException('Refresh the editor and try again.');
        lfAtomic($db,function() use($db,$brand,$defaults,$fields,$colors,$options,$uploads,&$created) {
            lfQuery($db,"SELECT setting_value FROM settings WHERE setting_key='site_name' FOR UPDATE")->fetchColumn();
            $live=$db->query('SELECT setting_key,setting_value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
            $live=array_intersect_key($live,$defaults);
            ksort($live);
            if (!hash_equals(hash('sha256',serialize($live)),(string)($_POST['revision']??''))) throw new DomainException('Settings have changed in another tab. Refresh before publishing.');
            $next=$brand;
            if (($_POST['action']??'')==='undo') {
                $backup=lfQuery($db,"SELECT setting_value FROM settings WHERE setting_key='brand_undo' FOR UPDATE")->fetchColumn();
                $saved=json_decode($backup?:'null',true);
                if (!is_array($saved)) throw new DomainException('No previous version saved.');
                $next=array_replace($defaults,array_intersect_key($saved,$defaults));
            } else {
                foreach ($fields as $k=>[$label,$max]) {
                    $value=trim((string)($_POST[$k]??''));
                    if (mb_strlen($value)>$max || ($value==='' && in_array($k,['site_name','hero_heading','owner_name'],true))) throw new DomainException("Check $label.");
                    $next[$k]=$value;
                }
                if ($next['contact_email']!=='' && !filter_var($next['contact_email'],FILTER_VALIDATE_EMAIL)) throw new DomainException('Check your email address.');
                if ($next['whatsapp_number']!=='' && !preg_match('/^\+?\d{9,15}$/D',$next['whatsapp_number'])) throw new DomainException('Enter 9–15 digits with a country code.');
                foreach ($colors as $k=>$label) {
                    $color=(string)($_POST[$k]??'');
                    if (!preg_match('/^#[0-9a-f]{6}$/iD',$color)) throw new DomainException("Check $label.");
                    $next[$k]=$color;
                }
                foreach ($options as $k=>$label) $next[$k]=isset($_POST[$k])?'1':'0';
                $next['ui_radius']=(string)max(4,min(36,(int)($_POST['ui_radius']??22)));
                $next['theme_default']=($_POST['theme_default']??'')==='dark'?'dark':'light';
                $next['ui_font']=in_array($_POST['ui_font']??'',['System','Inter','Outfit','Manrope','Georgia'],true)?$_POST['ui_font']:'System';
                foreach ($uploads as $k=>$name) {
                    if (isset($_POST['remove_'.$k])) $next[$k]='';
                    $file=$_FILES[$k]??[];
                    if (($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) continue;
                    if ($file['error']!==UPLOAD_ERR_OK || $file['size']>3145728 || !is_uploaded_file($file['tmp_name'])) throw new DomainException("Check $name. Maximum size is 3 MB.");
                    $info=@getimagesize($file['tmp_name']);
                    $ext=[IMAGETYPE_PNG=>'png', IMAGETYPE_JPEG=>'jpg',IMAGETYPE_WEBP=>'webp'][$info[2]??0]??'';
                    if (!$ext || $info[0]*$info[1]>20000000 || ($k==='site_favicon' && $info[0]!==$info[1])) throw new DomainException('Use a PNG, JPEG or WebP up to 20 megapixels. Browser icons must be square.');
                    $new='brand-'.bin2hex(random_bytes(12)).'.'.$ext;
                    $dest=__DIR__.'/../assets/img/'.$new;
                    if (!move_uploaded_file($file['tmp_name'],$dest)) throw new DomainException("Could not store $name.");
                    $created[]=$dest;
                    $next[$k]=$new;
                }
            }
            $save=$db->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
            $next['brand_undo']=json_encode($brand,JSON_THROW_ON_ERROR);
            foreach ($next as $k=>$v) $save->execute([$k,$v]);

        });
        logActivity('branding','Published site appearance');
        header('Location: theme_editor.php?published=1',true,303);exit;
    } catch (Throwable $e) {
        foreach ($created as $path) @unlink($path);
        $error=$e instanceof DomainException?$e->getMessage():'Could not publish the changes.';
    }
}
$revision=array_intersect_key($GLOBALS['settings'],$defaults);
ksort($revision);
include '_header.php';
?>
<style>
.il-studio{display:grid;grid-template-columns:minmax(0,1fr) minmax(285px,.87fr);gap:20px;max-width:1200px;margin:auto}
.il-studio .lf-card{max-width:none;margin:0}
.il-studio .lf-card h2{margin:26px 0 12px;font-size:18px}
.il-studio .il-controls{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,143px),1fr));gap:0 14px}
.il-studio input[type=color]{height:52px;cursor:pointer;padding:3px!important}
.il-studio .il-sample{position:sticky;top:24px;align-self:start;overflow:hidden}
.il-studio .il-preview{padding:25px;border:1px solid var(--il-rule);background:var(--il-canvas);color:var(--il-ink);border-radius:var(--il-r);font-family:var(--il-font);overflow-wrap:anywhere}
.il-preview [data-field=hero_heading]{font-size:clamp(25px,3vw,42px);margin:22px 0 10px;line-height:1.08;letter-spacing:-.048em}
.il-preview p{color:var(--il-muted)}.il-preview img{height:42px;max-width:140px;object-fit:contain}
.il-studio .il-preview strong{color:var(--il-primary);display:block;margin-top:10px}.il-studio .il-preview .il-panel{padding:19px}
.il-studio .il-preview .il-action{cursor:default}
.il-studio .il-check{display:flex;align-items:center;gap:10px}
.il-check input[type=checkbox]{width:18px;height:18px}
.il-studio [type=range]{padding:0!important}
.il-studio .il-options{display:flex;gap:8px;flex-wrap:wrap;margin-block:16px}
.il-studio .il-options button{min-height:38px;font-size:13px;padding:7px 12px}
@media(max-width:900px){.il-studio{display:flex;flex-direction:column}.il-studio .il-sample{position:static;width:100%;order:-1}.il-studio .il-preview{padding:14px}}
</style>
<section class="il-studio">
<form class="lf-card" method="post" enctype="multipart/form-data" id="il-brand-form">
<small>SITE CONTENT</small><h1>Brand & appearance</h1>
<p>One design for the public site, customer area and administration. Published changes appear on the next page load.</p>
<?php if ($error): ?><p role="alert"><?=lfE($error)?></p><?php elseif (isset($_GET['published'])): ?><p role="status">Changes published.</p><?php endif;?>
<input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
<input type="hidden" name="revision" value="<?=hash('sha256',serialize($revision))?>">
<h2>Brand and homepage</h2>
<?php foreach ($fields as $k=>[$label,$max]): ?>
<label><?=lfE($label)?>
<?php if ($max>200): ?><textarea name="<?=$k?>" rows="4" maxlength="<?=$max?>"><?=lfE($brand[$k])?></textarea>
<?php else: ?><input name="<?=$k?>" value="<?=lfE($brand[$k])?>" maxlength="<?=$max?>" <?=in_array($k,['site_name','owner_name','hero_heading'])?'required':''?> type="<?=$k==='contact_email'?'email':'text'?>"><?php endif; ?></label>
<?php endforeach; ?>
<h2>Images</h2><p>PNG, JPEG or WebP up to 3 MB each. Use a square browser icon.</p>
<?php foreach ($uploads as $k=>$label): ?>
<label><?=$label?><input name="<?=$k?>" type="file" accept="image/png,image/jpeg,image/webp"></label>
<?php if ($brand[$k]): ?><label class="il-check"><input name="remove_<?=$k?>" type="checkbox">Remove current <?=strtolower($label)?></label><?php endif; ?>
<?php endforeach; ?>
<h2>Color and type</h2>
<div class="il-options"><button type="button" data-preset="iris" class="il-light">Iris</button><button type="button" data-preset="plum" class="il-light">Plum</button><button type="button" data-preset="orchid" class="il-light">Orchid</button></div>
<div class="il-controls">
<?php foreach ($colors as $k=>$label): ?><label><?=$label?><input name="<?=$k?>" type="color" value="<?=$brand[$k]?>"></label><?php endforeach; ?>
<label>Font<select name="ui_font"><?php foreach (['System','Inter','Outfit','Manrope','Georgia'] as $f): ?><option <?=$brand['ui_font']===$f?'selected':''?>><?=$f?></option><?php endforeach;?></select></label>
<label>Default mode<select name="theme_default"><?php foreach (['light','dark'] as $v): ?><option value="<?=$v?>" <?=$brand['theme_default']===$v?'selected':''?>><?=ucfirst($v)?></option><?php endforeach;?></select></label>
</div>
<label>Corner radius<input type="range" min="4" max="36" name="ui_radius" value="<?=$brand['ui_radius']?>"></label>
<?php foreach ($options as $k=>$label): ?><label class="il-check"><input name="<?=$k?>" type="checkbox" <?=$brand[$k]==='1'?'checked':''?>><?=$label?></label><?php endforeach; ?>
<button type="submit" name="action" value="publish">Publish changes</button>
<?php if (!empty($GLOBALS['settings']['brand_undo'])): ?><button type="submit" name="action" value="undo" formnovalidate onclick="return confirm('Restore the previous brand settings?')">Restore previous version</button><?php endif; ?>
</form>
<aside class="il-sample">
<div class="il-preview" id="il-preview">
<div class="il-panel">
<img data-image="site_logo" src="<?=lfE(lfImage('site_logo'))?>" alt="Logo">
<strong data-field="site_name"></strong>
<h2 data-field="hero_heading"></h2><p data-field="hero_text"></p>
<span class="il-action">Browse services <?=lfIcon('arrow',16)?></span>
<div id="il-owner-sample" style="margin-top:20px"><img data-image="owner_image" src="<?=lfE(lfImage('owner_image'))?>" alt="Portrait"><strong data-field="owner_name"></strong></div>
</div></div>
<div class="il-options"><a href="../index.php" target="_blank" class="il-light">Open homepage</a><a class="il-light" href="site_seo.php">Page metadata</a></div>
<p>Browser icon <img data-image="site_favicon" src="<?=lfE(lfImage('site_favicon'))?>" width="28" height="28" alt="Current browser icon"></p>
<p>Site address <b><?=lfE(SITE_URL)?></b></p>
<p>On a domain move, update SITE_URL in includes/config.php and the Google callback address.</p>
</aside></section>
<script src="<?=lfE(lfAsset('assets/js/editor.js'))?>"></script>
<?php include '_footer.php';
