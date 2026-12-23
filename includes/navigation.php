<?php
// Both user layouts use the same database menu. A new install gets sensible defaults.
function lfMenu(PDO $db,bool $public): array {
    $base=rtrim(SITE_URL,'/');
    $items=[];
    $hidden=[];
    if (!$public) {
        $rows=$db->query('SELECT * FROM navigation ORDER BY sort_order,id')->fetchAll(PDO::FETCH_ASSOC);
        $index=[];$paths=[];
        foreach ($rows as $r) {
            $path=trim($r['link']);
            if (!$r['is_active']) { $hidden[$path]=true;continue; }
            $path=match($path) {
                'services.php','smm_services.php'=>$base.'/services.php',
                'api_docs.php','api-docs.php'=>$base.'/api-docs.php',
                'premium_store.php','products.php'=>$base.'/products.php',
                'faq.php','contact.php','blog.php','terms.php','about.php'=>$base.'/'.$path,
                'dashboard.php'=>'index.php',
                'add_funds.php'=>'add-funds.php',
                default=>$path
            };
            if (!preg_match('~^(?:https://|http://localhost|http://127\.0\.0\.1|/|#|[a-z0-9_.-]+\.php(?:[?#]|$))~i',$path)) continue;
            if (str_starts_with($path,'//')) continue;
            if (preg_match('~^[a-z0-9_-]+\.php~i',$path) && !is_file(__DIR__.'/../user/'.parse_url($path,PHP_URL_PATH))) continue;
            if ($path!=='#' && isset($paths[$path])) continue;
            $paths[$path]=true;
            $r['link']=sanitize($path);
            $r['label']=sanitize($r['label']);
            $r['icon']=preg_replace('/[^a-z0-9 _-]/i','',$r['icon']??'');
            $r['icon_color']=preg_match('/^#[0-9a-f]{6}$/i',$r['icon_color']??'')?$r['icon_color']:'#6528c6';
            $r['children']=[];
            $index[$r['id']]=$r;
        }
        foreach ($index as $id=>$r) {
            $parent=$r['parent_id'];
            if ($parent && isset($index[$parent]) && !$index[$parent]['parent_id']) $index[$parent]['children'][]=$r;
        }
        foreach ($index as $id=>$r) {
            if (!$r['parent_id'] || !isset($index[$r['parent_id']]) || $index[$r['parent_id']]['parent_id']) $items[$id]=$r;
        }
    }
    $fallback=$public?['Home'=>'index','Services'=>'services','Articles'=>'blog','FAQ'=>'faq','Contact'=>'contact','Sign in'=>'login']:
        ['New order'=>'smm_order','Orders'=>'smm_history','Add funds'=>'add-funds','Support'=>'tickets'];
    if (!$items && !$hidden) {
        foreach ($fallback as $label=>$path) $items[]=['id'=>count($items)+1,'label'=>$label,'link'=>($public?$base.'/':'').$path.'.php','icon'=>'','icon_color'=>'','children'=>[]];
    }
    if (!$public) {
        $more=[];
        foreach ($items as $id=>$r) {
            if (!$r['children'] && $r['link']==='#') { unset($items[$id]);continue; }
            if (!$r['children'] && ($r['placement']??'main')==='more') { $more[]=$r;unset($items[$id]); }
        }
        $shortcuts=['favorites'=>'star','wallet'=>'wallet','my_downloads'=>'store','refills'=>'clock','rent_panel'=>'globe','mass_order'=>'layer-group','transfer'=>'wallet','api'=>'code','smm_dashboard'=>'chart-line'];
        foreach (['Saved services'=>'favorites','Wallet activity'=>'wallet','Downloads'=>'my_downloads','Refills'=>'refills','Rent a panel'=>'rent_panel','Mass order'=>'mass_order','Transfer'=>'transfer','API'=>'api','Order dashboard'=>'smm_dashboard'] as $label=>$file) {
            if (empty($paths[$file.'.php']) && empty($hidden[$file.'.php'])) $more[]=['id'=>$file,'label'=>$label,'link'=>$file.'.php','icon'=>$shortcuts[$file],'icon_color'=>'','children'=>[]];
        }
        if ($more) $items['more']=['id'=>'more','label'=>'More','link'=>'#','icon'=>'','icon_color'=>'','children'=>$more];
    }
    return $items;
}
