<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/iron_core.php';
require_once __DIR__.'/../includes/AiEngine.php';
requireAdmin();
activateIronCore();
if (!hasPermission('access_settings')) { http_response_code(403); exit; }
$writer=new AiEngine($db);
$alert='';$message='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken((string)($_POST['csrf_token']??''))) throw new DomainException('Refresh this page and try again.');
        switch ($_POST['action']??'') {
            case 'save':
                $writer->save((string)($_POST['provider']??''),trim((string)($_POST['model']??'')),trim((string)($_POST['key']??'')),trim((string)($_POST['prompt']??'')));
                $message='Settings saved. Run a connection test before enabling writing tools.';break;
            case 'disconnect':
                $db->exec("UPDATE ai_settings SET is_active=0, lf_secret=NULL WHERE is_active=1");
                $message='Provider disconnected.';break;
            case 'test':
                $result=$writer->respond('notice','Write the words Connection confirmed.',lfBrand()['site_name']);
                $message='Response received from the configured model.';break;
            default: throw new DomainException('Choose a valid action.');
        }
    } catch (DomainException $e) { $alert=$e->getMessage(); }
    catch (Throwable $e) { $alert='Provider settings could not be processed. Check the server configuration.'; }
}
$ai=$writer->current();
include '_header.php';
?>
<main class="il-dash">
    <span class="il-kicker">Integrations</span><h1 class="il-heading">AI writing tools</h1>
    <?php if ($alert):?><p class="il-panel" role="alert"><?=lfE($alert)?></p><?php endif;?>
    <?php if ($message):?><p class="il-panel" role="status"><?=lfE($message)?></p><?php endif;?>
    <div class="il-split">
        <form class="il-form il-panel" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
            <h2>Provider settings</h2>
            <label>Provider<select name="provider">
            <?php foreach (['groq'=>'Groq','openai'=>'OpenAI','gemini'=>'Google Gemini'] as $id=>$label):?>
                <option value="<?=$id?>" <?=($ai['provider']??'')===$id?'selected':''?>><?=$label?></option>
            <?php endforeach;?></select></label>
            <label>Chat model ID<input required maxlength="50" name="model" value="<?=lfE($ai['model']??'')?>" placeholder="Enter a model available on your account"></label>
            <label>API key<input type="password" autocomplete="new-password" name="key" maxlength="1000" placeholder="<?=$ai?'Leave blank to keep the current key':'Enter your provider key'?>"></label>
            <label>Writing instructions<textarea maxlength="2000" name="prompt" rows="5"><?=lfE($ai['system_prompt']??'')?></textarea></label>
            <button name="action" value="save" class="il-action">Save provider</button>
        </form>
        <section class="il-panel">
            <span class="il-kicker"><?=$ai?'Configured':'Setup required'?></span>
            <p class="il-copy"><?=$ai?lfE($ai['provider'].' · '.$ai['model']):'Enter a provider key and model to enable generation. After an upgrade, reconnect with a new key. The service finder works locally.'?></p>
            <p>Each generation sends the brief, tool instruction and brand name to this provider. Provider usage fees may apply. Never put passwords or personal information in writing instructions.</p>
            <p class="il-note">Enable or hide customer tools in <a href="settings.php">Main settings</a>. Keep a private backup of includes/ai-key.php with your deployment secrets.</p>
            <?php if ($ai):?><form class="il-actions" method="post">
                <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
                <button class="il-action" name="action" value="test">Test connection</button>
                <button class="il-light" onclick="return confirm('Remove the current encrypted key?')" name="action" value="disconnect">Disconnect</button>
            </form><?php endif;?>
        </section>
    </div>
</main>
<?php include '_footer.php';

