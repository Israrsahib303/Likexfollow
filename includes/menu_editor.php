<?php
if (!isset($adminShortcuts)) { http_response_code(404); exit; }
require_once __DIR__.'/helpers.php';
require_once __DIR__.'/iron_core.php';
require_once __DIR__.'/insights.php';
require_once __DIR__.'/admin_pages.php';
requireAdmin();
activateIronCore();
if (!hasPermission('access_settings')) { http_response_code(403);exit; }

$targets=$adminShortcuts?lfAdminPages():array_map(static fn($link)=>$link[1],lfBuyerLinks());
// Public routes are stored relative to the configured domain.
if (!$adminShortcuts) {
    unset($targets['../index.php'],$targets['../services.php'],$targets['../faq.php']);
    $targets+=['services.php'=>'Service catalog','about.php'=>'About','contact.php'=>'Contact','products.php'=>'Store',
        'api-docs.php'=>'API documentation','faq.php'=>'Help center','blog.php'=>'Articles','#'=>'Menu group'];
}
asort($targets,SORT_NATURAL|SORT_FLAG_CASE);
$table=$adminShortcuts?'admin_menus':'navigation';
$flag=$adminShortcuts?'status':'is_active';
$colorField=$adminShortcuts?'color':'icon_color';
$here=$adminShortcuts?'admin_menu_manager.php':'menus.php';
$title=$adminShortcuts?'Admin shortcuts':'Customer navigation';
$icons=['house'=>'Home','grid'=>'Grid','wallet'=>'Wallet','clock'=>'History','layer-group'=>'Layers','plus'=>'Plus','headset'=>'Support','user'=>'Profile','list'=>'List','globe'=>'Website','store'=>'Store','star'=>'Star','code'=>'Code','chart-line'=>'Analytics'];
$loadMenu=static function(bool $lock=false) use ($table,$flag,$colorField,$db) {
    $rows=$db->query("SELECT *, $flag AS enabled, $colorField AS shade FROM $table ORDER BY sort_order,id".($lock?' FOR UPDATE':''))->fetchAll(PDO::FETCH_ASSOC);
    return array_column($rows,null,'id');
};
$revision=static fn($rows)=>hash('sha256',serialize($rows));
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken((string)($_POST['csrf_token']??''))) throw new DomainException('Refresh the editor and try again.');
        lfAtomic($db,static function() use ($db,$table,$flag,$adminShortcuts,$targets,$icons,$loadMenu,$revision) {
            $rows=$loadMenu(true);
            if ($revision($rows)!==($_POST['revision']??'')) throw new DomainException('The menu changed in another window. Review the current links before saving.');
            $id=(int)($_POST['id']??0);
            if ($id && !isset($rows[$id])) throw new DomainException('Choose an existing link.');
            $action=(string)($_POST['action']??'');
            if ($action==='sort') {
                $order=array_map('intval',explode(',',$_POST['sequence']??''));
                $keys=array_keys($rows);
                if (count($keys)!==count($order) || array_diff($keys,$order)) throw new DomainException('Review the menu and try again.');
                foreach ($order as $i=>$rowId) lfQuery($db,"UPDATE $table SET sort_order=? WHERE id=?",[$i+1,$rowId]);
                return;
            }
            if ($action==='remove' && $id) {
                lfQuery($db,"UPDATE $table SET parent_id=0 WHERE parent_id=?",[$id]);
                lfQuery($db,"DELETE FROM $table WHERE id=?",[$id]);return;
            }
            if ($action!=='save') throw new DomainException('Unknown menu action.');
            $link=trim((string)($_POST['link']??''));
            $label=trim((string)($_POST['label']??''));
            if ($label==='' || mb_strlen($label)>75) throw new DomainException('Use a label up to 75 characters.');
            $external=!$adminShortcuts && filter_var($link,FILTER_VALIDATE_URL) && str_starts_with($link,'https://') && !isset(parse_url($link)['user']);
            if ((!isset($targets[$link]) && !$external) || strlen($link)>255) throw new DomainException('Choose a listed page or enter a valid HTTPS link for customers.');
            $parent=$adminShortcuts?0:(int)($_POST['parent_id']??0);
            if ($parent && ($parent===$id || !isset($rows[$parent]) || $rows[$parent]['parent_id'] || $link==='#')) throw new DomainException('Choose a top-level group.');
            foreach ($rows as $r) {
                if ((int)$r['id']===$id) continue;
                if ($link!=='#' && $link===$r['link']) throw new DomainException('That page is already on the menu. Edit its existing link.');
                if ($parent && $id && (int)$r['parent_id']===$id) throw new DomainException('Move the child links first.');
            }
            $values=['label'=>$label,'link'=>$link,'parent_id'=>$parent,$flag=>isset($_POST['enabled'])?1:0];
            if (!$adminShortcuts) {
                $icon=$_POST['icon']??'grid';
                $values['icon']='fa-solid fa-'.(isset($icons[$icon])?$icon:'grid');
                $values['icon_color']=preg_match('/^#[\da-f]{6}$/iD',$_POST['color']??'')?$_POST['color']:null;
                $values['placement']=!$parent && $link!=='#' && ($_POST['placement']??'')==='more'?'more':'main';
            }
            $set=implode('=?,',array_keys($values)).'=?';
            if ($id) lfQuery($db,"UPDATE $table SET $set WHERE id=?",[...array_values($values),$id]);
            else {
                $pos=$rows?max(array_column($rows,'sort_order'))+1:1;
                lfQuery($db,"INSERT INTO $table SET $set,sort_order=?",[...array_values($values),$pos]);
            }
        });
        header('Location: '.$here.'?saved=1',true,303);exit;
    } catch (DomainException $e) { $error=$e->getMessage(); }
    catch (Throwable $e) { $error='Could not save the menu. Please try again.'; }
}
$entries=$loadMenu();
$version=$revision($entries);
$selected=$entries[(int)($_GET['edit']??0)]??[];
$iconName=preg_replace('/^.*fa-/','',$selected['icon']??'grid');
$token=generateCsrfToken();
include __DIR__.'/../panel/_header.php';
?>
<main class="il-dash il-menu-editor">
    <div class="il-topline"><div><span class="il-kicker">Navigation</span><h1 class="il-heading"><?=lfE($title)?></h1></div>
    <a class="il-light" href="<?=$adminShortcuts?'menus.php':'admin_menu_manager.php'?>"><?=$adminShortcuts?'Customer menu':'Admin shortcuts'?> <?=lfIcon('arrow',16)?></a></div>
    <?php if ($error!==''):?><p class="il-panel" role="alert"><?=lfE($error)?></p><?php elseif (isset($_GET['saved'])):?><p role="status" class="il-kicker"><?=lfIcon('check')?> Changes saved</p><?php endif;?>
    <div class="il-split">
        <section class="il-panel">
            <div class="il-section-head"><h2><?=count($entries)?> links</h2><a href="<?=$here?>">Add link</a></div>
            <p class="il-note">Drag to reorder or use the arrows. <?=$adminShortcuts?'Enabled shortcuts appear in the admin sidebar.':'The menu also includes shortcuts to tools and wallet activity. Empty groups stay hidden.'?></p>
            <ol id="il-sequence">
            <?php foreach ($entries as $id=>$entry): ?>
                <li draggable="true" data-id="<?=$id?>">
                    <div><a href="<?=$here?>?edit=<?=$id?>#editor"><?=lfE($entry['label'])?></a>
                    <small><?=!$entry['enabled']?'Hidden · ':''?><?=isset($entries[$entry['parent_id']])?lfE($entries[$entry['parent_id']]['label']).' / ':''?><?=lfE($entry['link']==='#'?'Group':$entry['link'])?></small></div>
                    <button class="il-light" aria-label="Move up" type="button" data-step="-1">↑</button>
                    <button class="il-light" aria-label="Move down" type="button" data-step="1">↓</button>
                </li>
            <?php endforeach;?>
            </ol>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?=$token?>"><input type="hidden" name="revision" value="<?=$version?>">
                <input type="hidden" name="sequence" id="il-order" value="<?=implode(',',array_keys($entries))?>">
                <button class="il-action" name="action" value="sort" id="il-sort" disabled>Save order</button>
            </form>
        </section>
        <form id="editor" class="il-panel" method="post">
            <h2><?=$selected?'Edit link':'Add link'?></h2>
            <input type="hidden" name="csrf_token" value="<?=$token?>"><input type="hidden" name="revision" value="<?=$version?>">
            <input type="hidden" name="id" value="<?=(int)($selected['id']??0)?>">
            <label>Choose a page<select id="il-page">
                <option value="">Choose a destination</option>
                <?php foreach ($targets as $url=>$text):?><option value="<?=lfE($url)?>" <?=($selected['link']??'')===$url?'selected':''?>><?=lfE($text)?></option><?php endforeach;?>
            </select></label>
            <label><?=$adminShortcuts?'Page':'Destination or external HTTPS link'?><input name="link" maxlength="255" required <?=$adminShortcuts?'readonly':''?> value="<?=lfE($selected['link']??'')?>"></label>
            <label>Display label<input name="label" required maxlength="75" value="<?=lfE($selected['label']??'')?>"></label>
            <?php if (!$adminShortcuts):?>
            <label>Placement<select name="placement"><option value="main">Main menu</option><option value="more" <?=($selected['placement']??'')==='more'?'selected':''?>>More menu</option></select></label>
            <label>Parent link<select name="parent_id"><option value="0">None</option>
                <?php foreach ($entries as $id=>$entry):if ($entry['parent_id'] || $id==($selected['id']??0))continue;?>
                <option value="<?=$id?>" <?=($selected['parent_id']??0)==$id?'selected':''?>><?=lfE($entry['label'])?></option>
                <?php endforeach;?>
            </select></label>
            <div class="il-actions"><label>Icon<select name="icon"><?php foreach ($icons as $key=>$name):?><option value="<?=$key?>" <?=$iconName===$key?'selected':''?>><?=$name?></option><?php endforeach;?></select></label>
            <label>Color<input type="color" name="color" value="<?=lfE(($selected['shade']??'')?:lfBrand()['theme_primary'])?>"></label></div>
            <?php endif;?>
            <label><input type="checkbox" name="enabled" <?=($selected['enabled']??true)?'checked':''?>> Show in menu</label>
            <div class="il-actions"><button class="il-action" name="action" value="save">Save link</button>
            <?php if ($selected):?><button class="il-light" name="action" value="remove" formnovalidate onclick="return confirm('Remove this link? Its children will move to the main menu.')">Remove</button><?php endif;?></div>
        </form>
    </div>
</main>
<script>
const editor=document.querySelector('#editor'),pageSelect=document.querySelector('#il-page');
pageSelect.addEventListener('change',()=>{
    editor.elements.link.value=pageSelect.value;
    if(!editor.elements.label.value && pageSelect.value) editor.elements.label.value=pageSelect.selectedOptions[0].text;
});
const seq=document.querySelector('#il-sequence');
let dragging;
function updateSequence(){
  document.querySelector('#il-order').value=Array.from(seq.children,li=>li.dataset.id).join(',');
  document.querySelector('#il-sort').disabled=false;
}
seq.addEventListener('click',e=>{
    const btn=e.target.closest('[data-step]');
    if (!btn)return;
    const li=btn.closest('li');
    const other=+btn.dataset.step===1?li.nextElementSibling:li.previousElementSibling;
    if(!other)return;
    if(+btn.dataset.step===1)other.after(li);else other.before(li);
    updateSequence();btn.focus();
});
seq.addEventListener('dragstart',e=>{dragging=e.target.closest('li');e.dataTransfer.setData('text/plain',dragging.dataset.id);});
seq.addEventListener('dragover',e=>e.preventDefault());
seq.addEventListener('drop',e=>{
    e.preventDefault();
    const li=e.target.closest('li');
    if(!li || !dragging || li===dragging)return;
    const rect=li.getBoundingClientRect();
    if (e.clientY>rect.top+rect.height/2)li.after(dragging);else li.before(dragging);
    updateSequence();
});
seq.addEventListener('dragend',()=>dragging=null);
</script>
<?php include __DIR__.'/../panel/_footer.php';

