<?php
// One public metadata renderer. Keep parameters out of canonical URLs unless they select a resource.
require_once __DIR__.'/brand.php';
function lfPages(): array {
    return ['index.php'=>'Digital services','about.php'=>'About','faq.php'=>'Frequently asked questions',
        'services.php'=>'Services','products.php'=>'Digital store','contact.php'=>'Contact','blog.php'=>'Articles',
        'login.php'=>'Sign in','register.php'=>'Create an account','api-docs.php'=>'API documentation','terms.php'=>'Terms of service'];
}
function lfMetaRow(PDO $db,string $page): array {
    $route=$page==='index.php'?'/':'/'.$page;
    return lfQuery($db,'SELECT * FROM site_seo WHERE page_name=? OR page_url=? OR page_url=? ORDER BY (page_name=?) DESC,id DESC LIMIT 1',
        [$page,$route,lfBase($route),$page])->fetch(PDO::FETCH_ASSOC)?:[];
}
function lfMeta(PDO $db,string $page,array $details=[]): string {
    $b=lfBrand();
    $pages=lfPages();
    $data=isset($pages[$page])?lfMetaRow($db,$page):[];
    $title=trim($data['meta_title']??'')?:($details['title']??(($pages[$page]??'Page').' · '.$b['site_name']));
    $desc=trim($data['meta_description']??'')?:($details['description']??match($page) {
        'index.php'=>$b['hero_text'],'about.php'=>mb_substr($b['owner_bio'],0,180),
        'services.php'=>'Browse available services, prices, quantity limits and refill options.',
        'contact.php'=>'Send a project inquiry to '.$b['site_name'].'.',
        'login.php'=>'Sign in to manage orders, payments and support requests.',
        default=>($pages[$page]??'Digital services').' from '.$b['site_name'].'.'
    });
    $keywords=trim($data['meta_keywords']??'');
    $url=lfBase($details['path']??($page==='index.php'?'':$page));
    $image=$details['image']??lfImage($b['show_owner']==='1' && $b['owner_image']!=='' && in_array($page,['index.php','about.php'])?'owner_image':'site_logo');
    $out='<title>'.lfE($title).'</title><meta name="description" content="'.lfE($desc).'">';
    if ($keywords!=='') $out.='<meta name="keywords" content="'.lfE($keywords).'">';
    $out.='<link rel="canonical" href="'.lfE($url).'">';
    foreach (['title'=>$title,'description'=>$desc,'image'=>$image,'url'=>$url,'site_name'=>$b['site_name'],'type'=>isset($details['article'])?'article':'website'] as $name=>$value)
        $out.='<meta property="og:'.$name.'" content="'.lfE($value).'">';
    $out.='<meta name="twitter:card" content="summary_large_image">';
    if (in_array($page,['login.php','register.php'],true) || http_response_code()===404) $out.='<meta name="robots" content="noindex,follow">';
    $schema=['@context'=>'https://schema.org','@type'=>'WebPage','name'=>$title,'url'=>$url,'description'=>$desc];
    if ($page==='index.php') {
        $schema['@type']='WebSite';
        if ($b['show_owner']==='1') $schema['author']=['@type'=>'Person','name'=>$b['owner_name'],'url'=>lfBase('about.php')];
    }
    if (isset($details['article'])) {
        $schema['@type']='BlogPosting';$schema['headline']=$title;$schema['image']=$image;
        $schema['datePublished']=$details['article'];
    }
    if (isset($details['schema'])) $schema=array_replace($schema,$details['schema']);
    return $out.'<script type="application/ld+json">'.json_encode($schema,JSON_HEX_TAG|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE).'</script>';
}
function lfStart(PDO $db,array $details=[]): void {
    $page=basename($_SERVER['SCRIPT_NAME']);
    $base=lfE(lfBase());
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo lfMeta($db,$page,$details);
    echo '<link href="'.lfE(lfAsset('assets/css/lf.css')).'" rel="stylesheet"><link href="'.lfE(lfAsset('assets/css/public.css')).'" rel="stylesheet">';
    echo '<script defer src="'.lfE(lfAsset('assets/js/lf.js')).'"></script>';
    lfDesignHead();
    echo '</head><body class="il-public">';
    lfPublicNav();
}
function lfFinish(): void {
    lfPublicFooter();
    echo '</body></html>';
}
