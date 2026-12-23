<?php
// Keep public appearance data separate from settings that contain credentials.
function lfE($value): string {
    return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function lfBase(string $path=''): string {
    return rtrim(SITE_URL,'/').'/'.ltrim($path,'/');
}
// Cache each shared asset by its deployed content, even when an archive preserves timestamps.
function lfAsset(string $path): string {
    static $versions=[];
    $versions[$path]??=substr(hash_file('sha256',__DIR__.'/../'.$path),0,12);
    return lfBase($path.'?v='.$versions[$path]);
}
function lfBrandDefaults(): array {
    return [
        'site_name'=>'Israr Liaqat','owner_name'=>'Israr Liaqat','site_logo'=>'','site_favicon'=>'',
        'owner_image'=>'Mypic.webp','whatsapp_number'=>'923097856447','contact_email'=>'',
        'hero_heading'=>'Social media services, made personal.',
        'hero_text'=>'Explore my services, check the price for your project and follow every order from your own dashboard.',
        'owner_bio'=>'I work with creators, independent businesses and agencies. Tell me what you want to achieve, and I’ll help you choose a service that fits your goals and budget.',
        'theme_primary'=>'#6324ce','theme_hover'=>'#4820a6','theme_accent'=>'#a482fb',
        'bg_color'=>'#faf9ff','card_color'=>'#ffffff','text_color'=>'#201634','text_muted_color'=>'#665d79',
        'ui_radius'=>'22','ui_font'=>'System','ui_motion'=>'1','theme_default'=>'light',
        'show_owner'=>'1','show_contact'=>'1','pwa_name'=>'','pwa_short_name'=>''
    ];
}
function lfBrand(): array {
    $v=lfBrandDefaults();
    $s=$GLOBALS['settings']??[];
    $aliases=['theme_primary'=>'clr_primary','theme_accent'=>'clr_secondary','bg_color'=>'clr_body',
        'card_color'=>'clr_card','text_color'=>'clr_text','text_muted_color'=>'clr_muted'];
    foreach ($v as $k=>$default) {
        $x=trim((string)($s[$k]??$s[$aliases[$k]??'']??$default));
        if ($default!=='' && $default[0]==='#' && !preg_match('/^#[a-f0-9]{6}$/Di',$x)) $x=$default;
        $v[$k]=$x;
    }
    if ($v['site_name']==='') $v['site_name']=$v['owner_name']?:'Digital services';
    $v['ui_radius']=(string)max(4,min(36,(int)$v['ui_radius']));
    if (!in_array($v['ui_font'],['System','Inter','Outfit','Manrope','Georgia'],true)) $v['ui_font']='System';
    $v['whatsapp_number']=preg_replace('/\D/','',$v['whatsapp_number']);
    if (preg_match('/^03\d{9}$/D',$v['whatsapp_number'])) $v['whatsapp_number']='92'.substr($v['whatsapp_number'],1);
    if (!filter_var($v['contact_email'],FILTER_VALIDATE_EMAIL)) $v['contact_email']='';
    foreach (['site_logo','site_favicon','owner_image'] as $k) {
        $file=$v[$k];
        if (!preg_match('/^[a-zA-Z0-9 _.()-]+\.(?:png|webp|jpe?g|ico)$/iD',$file) ||
            !is_file(__DIR__.'/../assets/img/'.$file)) $v[$k]='';
    }
    return $v;
}
function lfImage(string $key): string {
    $b=lfBrand();
    if (in_array($key,['site_favicon','site_logo','owner_image'],true) && !empty($b[$key])) return lfBase('assets/img/'.rawurlencode($b[$key]));
    return lfBase('brand_icon.php?v='.substr(hash('sha256',$b['site_name'].$b['theme_primary']),0,10));
}
function lfLogo(): string {
    $b=lfBrand();
    if ($b['site_logo']!=='') return '<img class="il-logo" src="'.lfE(lfImage('site_logo')).'" alt="'.lfE($b['site_name']).'">';
    return '<span class="il-wordmark"><img src="'.lfE(lfImage('site_logo')).'" alt="" width="37" height="37"><span>'.lfE($b['site_name']).'</span></span>';
}
function lfIcon(string $name,int $size=22): string {
    static $paths=[
        'eye'=>'M2 12q10-16 20 0-10 16-20 0ZM15 12a3 3 0 1 1-6 0 3 3 0 1 1 6 0',
        'eye-off'=>'M3 3l18 18M9 5q7-2 13 7l-3 4M6 7q-2 2-4 5 6 9 14 7M10 10a3 3 0 0 0 4 4',
        'mail'=>'M3 5h18v14H3ZM3 6l9 7 9-7',
        'palette'=>'M12 3a9 9 0 1 0 0 18c2 0 2-2 1-3-1-2 .2-3 2-3h2c3 0 4-2 4-4 0-4-4-8-9-8ZM7 12h.4M9 8h.4M13 7h.4M17 10h.4',
        'globe'=>'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0M3 12h18M12 3q-8 9 0 18 8-9 0-18Z',
        'sliders'=>'M3 7h6m4 0h8M3 17h10m4 0h4M9 7a2 2 0 1 0 4 0 2 2 0 1 0-4 0M13 17a2 2 0 1 0 4 0 2 2 0 1 0-4 0',
        'inbox'=>'M3 12l4-8h10l4 8v7H3zM3 12h5l2 3h4l2-3h5',
        'sound'=>'M3 10v4M7 6v12M12 3v18M17 6v12M21 10v4',
        'play'=>'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0M10 8l6 4-6 4V8Z',
        'message'=>'M5 4h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H9l-6 3V6a2 2 0 0 1 2-2ZM8 9h8M8 13h5',
        'shield'=>'M12 3l8 3v5c0 5-4 8-8 10-4-2-8-5-8-10V6l8-3ZM8.5 12l2.5 2.5 4.5-5',
        'lock'=>'M5 10h14v11H5zM8 10V7a4 4 0 1 1 8 0v3M12 14v3',
        'edit'=>'M4 16 16 4l4 4L8 20H4v-4ZM13 7l4 4M13 20h7',
        'bookmark'=>'M6 4h12v17l-6-4-6 4V4Z',
        'copy'=>'M8 8h13v13H8zM4 16H3V3h13v1',
        'repeat'=>'M3 11a9 9 0 1 1 2.5 7M3 4v7h7',
        'close'=>'m6 6 12 12M6 18 18 6','arrow'=>'M4 12h16m-6-6 6 6-6 6','out'=>'M5 19 19 5M5 5h14v14',
        'menu'=>'M3 6h18M3 12h18M3 18h18','plus'=>'M12 4v16m-8-8h16',
        'moon'=>'M20.7 13.8A9 9 0 0 1 10.2 3.3 9 9 0 1 0 20.7 13.8Z',
        'sun'=>'M17 12a5 5 0 1 1-10 0 5 5 0 1 1 10 0M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5',
        'user'=>'M20 21v-2a6 6 0 0 0-6-6h-4a6 6 0 0 0-6 6v2M16 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0Z',
        'wallet'=>'M3 7V6a2 2 0 0 1 2-2h13v3M3 7h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2ZM21 11h-5a2 2 0 0 0 0 4h5',
        'grid'=>'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
        'layers'=>'m12 3 10 5-10 5L2 8zM2 12l10 5 10-5M2 16l10 5 10-5',
        'chart'=>'M3 3v18h18M7 15l4-5 3 3 7-9m-6 0h6v6',
        'bag'=>'M4 8h16l1 13H3zM8 10V7a4 4 0 0 1 8 0v3',
        'support'=>'M21 11a9 9 0 0 1-12 8.5L3 21l1.5-5A9 9 0 1 1 21 11ZM8 11h.1m3.9 0h.1m3.9 0h.1',
        'search'=>'M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0Zm-2 5 6 6',
        'order'=>'M8 3H5v18h14V3h-3M9 2h6v4H9zM9 11h6m-6 5h4',
        'check'=>'m4 12 5 5L20 6','clock'=>'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0M12 6v6l4 2',
        'code'=>'m7 7-5 5 5 5m10-10 5 5-5 5m-3-14-4 18',
        'send'=>'M21 3 3 10l8 3 3 8 7-18ZM11 13 21 3',
        'down'=>'M12 3v13m-5-5 5 5 5-5M3 16v5h18v-5',
        'home'=>'M3 10 12 3l9 7v11h-6v-7H9v7H3Z',
        'spark'=>'M11 4Q12 12 20 13Q12 14 11 22Q10 14 2 13Q10 12 11 4ZM19 2v6m-3-3h6'
    ];
    return '<svg aria-hidden="true" width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="'.($paths[$name]??$paths['grid']).'"/></svg>';
}
function lfModeButton(): string {
    return '<button type="button" class="il-mode" aria-label="Switch color theme" aria-pressed="false" title="Switch color theme">'.lfIcon('moon',19).lfIcon('sun',19).'</button>';
}
function lfDesignHead(string $area='public'): void {
    static $sent=false;
    if ($sent) return;
    $sent=true;
    $b=lfBrand();
    $font=$b['ui_font']==='System'?'system-ui':$b['ui_font'];
    $fonts=in_array($font,['Inter','Manrope','Outfit'],true)?[$font]:[];
    if ($area==='admin' && basename($_SERVER['SCRIPT_NAME'])==='theme_editor.php') $fonts=['Inter','Manrope','Outfit'];
    if ($fonts) {
        $families=array_map(static fn($f)=>'family='.$f.':wght@400;500;600;700;800',$fonts);
        echo '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?'.implode('&amp;',$families).'&amp;display=swap">';
    }
    $vars=['primary'=>'theme_primary','deep'=>'theme_hover','accent'=>'theme_accent','canvas'=>'bg_color',
        'paper'=>'card_color','ink'=>'text_color','muted'=>'text_muted_color'];
    $styles='--il-r:'.$b['ui_radius'].'px;--il-font:'.$font.',system-ui,sans-serif;';
    foreach ($vars as $name=>$key) $styles.='--il-'.$name.':'.$b[$key].';';
    $base=lfE(lfBase());
    echo '<link rel="icon" href="'.lfE(lfImage('site_favicon')).'"><link rel="apple-touch-icon" href="'.lfE(lfImage('site_favicon')).'">';
    echo '<meta name="theme-color" content="'.$b['theme_primary'].'"><link rel="manifest" href="'.$base.'manifest.php">';
    if ($area==='admin' || $area==='customer') echo '<meta name="robots" content="noindex,nofollow">';
    echo '<style>html:root{'.$styles.'}</style>';
    $cfg=['mode'=>$b['theme_default']==='dark'?'dark':'light','area'=>$area,'motion'=>$b['ui_motion']==='1','base'=>lfBase()];
    if (in_array($area,['customer','admin'],true)) echo '<link rel="stylesheet" href="'.lfE(lfAsset('assets/css/workspace.css')).'">';
    echo '<script>window.ilConfig='.json_encode($cfg,JSON_HEX_TAG|JSON_HEX_AMP).';</script>';
    echo '<script src="'.lfE(lfAsset('assets/js/brand.js')).'"></script><link rel="stylesheet" href="'.lfE(lfAsset('assets/css/brand.css')).'">';
}
function lfPublicNav(): void {
    $paths=['index.php'=>'Home','services.php'=>'Services','products.php'=>'Store','about.php'=>'About','blog.php'=>'Articles','contact.php'=>'Contact'];
    $base=lfE(lfBase());
    echo '<nav aria-label="Main" class="lf-public-nav"><div class="lf-public-bar"><a class="lf-brand" href="'.$base.'">'.lfLogo().'</a>';
    echo '<div id="lf-public-links" class="lf-public-links">';
    foreach ($paths as $p=>$text) echo '<a href="'.$base.$p.'"'.(basename($_SERVER['SCRIPT_NAME'])===$p?' aria-current="page"':'').'>'.$text.'</a>';
    echo '<a href="'.$base.'faq.php">FAQ</a></div>'.lfModeButton();
    $signed=isset($_SESSION['user_id']);
    echo '<a class="lf-button" href="'.$base.($signed?(!empty($_SESSION['is_admin'])?'panel/':'user/'):'login.php').'">'.($signed?'Dashboard':'Sign in').'</a>';
    echo '<button class="lf-toggle" aria-label="Open menu" aria-expanded="false" aria-controls="lf-public-links">'.lfIcon('menu').'</button></div></nav>';
}
function lfPublicFooter(): void {
    $base=lfE(lfBase());
    echo '<footer class="il-foot"><span>© '.date('Y').' '.lfE(lfBrand()['site_name']).'</span>';
    foreach (['services'=>'Services','api-docs'=>'API docs','terms'=>'Terms','faq'=>'FAQ','contact'=>'Contact'] as $p=>$title)
        echo '<a href="'.$base.$p.'.php">'.$title.'</a>';
    echo '</footer>';
}

