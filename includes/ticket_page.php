<?php
if (!isset($staffInbox)) { http_response_code(404); exit; }
require_once __DIR__.'/support.php';
$panelInbox=$panelInbox??false;
header('Cache-Control: private, no-store');
try {
    $inbox=new SupportInbox($db,(int)$_SESSION['user_id'],$staffInbox);
} catch (DomainException $e) {
    http_response_code(403);exit('Support access unavailable.');
}
$ticketId=(int)($_GET['id']??0);
$orderId=$staffInbox?0:(int)($_GET['order']??0);
$create=!$staffInbox && (isset($_GET['new']) || $orderId);
$state=$_GET['state']??'all';
if (!is_string($state) || !isset(SupportInbox::STATES[$state])) $state='all';
$q=mb_substr(trim((string)($_GET['q']??'')),0,120);
$ticketPage=max(1,(int)($_GET['page']??1));
$query=['q'=>$q,'state'=>$state,'page'=>$ticketPage];
$scope=$staffInbox && !$panelInbox?['desk'=>'1']:[];
$query+=$scope;
$url=static fn(array $args=[])=>'tickets.php?'.http_build_query($args+$query);
$notice='';
$ticket=null;
$orderInfo=null;
$before=max(0,(int)($_GET['before']??0));
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['action'])) {
    try {
        if (!verifyCsrfToken((string)($_POST['csrf_token']??''))) throw new DomainException('Refresh the page and try again.');
        $action=(string)$_POST['action'];
        $saved=$inbox->submit($action,$ticketId,(string)($_POST['message']??''),(string)($_POST['subject']??''),$orderId);
        if ($panelInbox) logActivity('tickets',"Ticket #$saved · $action");
        elseif ($staffInbox) {
            try {
                lfQuery($db,"INSERT INTO admin_logs(admin_id,action_type,description,ip_address) VALUES(?,'tickets',?,?)",
                    [$_SESSION['user_id'],"Ticket #$saved · $action",$_SERVER['REMOTE_ADDR']??'']);
            } catch (Throwable $e) {error_log('Ticket update could not be logged.');}
        }
        header('Location: '.$url(['id'=>$saved]),true,303);exit;
    } catch (Throwable $e) {
        $notice=$e instanceof DomainException?$e->getMessage():'Unable to confirm your update. Check the conversation before retrying.';
    }
}
try {
    if ($ticketId) {
        $ticket=$inbox->thread($ticketId);
        [$messages,$older]=$inbox->messages($ticketId,$before);
    } elseif ($orderId) $orderInfo=$inbox->order($orderId);
} catch (DomainException $e) {
    http_response_code(404);
    $notice=$e->getMessage();
    $ticketId=0;
    $create=false;
}
if (!$ticket && !$create) {
    [$tickets,$ticketPage,$ticketPages,$total]=$inbox->listing($state,$q,$ticketPage);
}
$fragment=isset($_GET['conversation']) && $_SERVER['REQUEST_METHOD']==='GET';
if ($fragment && !$ticket) {http_response_code(404);exit;}
if (!$fragment):
    include __DIR__.($panelInbox?'/../panel/_header.php':'/../user/_smm_header.php');
?>
<link rel="stylesheet" href="<?=lfE(lfAsset('assets/css/support.css'))?>">
<section class="il-wrap il-work-list il-support">
    <?php if ($notice):?><p class="il-note-box" role="alert"><?=lfE($notice)?></p><?php endif;?>
    <?php if ($ticket || $create):?>
        <a class="is-back" href="<?=lfE($url())?>"><?=lfIcon('support',17)?> All tickets</a>
    <?php endif;?>
    <?php if ($create && !$ticket):?>
        <div class="il-panel">
            <span class="il-kicker">Support</span><h1 class="il-heading">New ticket</h1>
            <?php if ($orderInfo):?>
                <p class="il-note-box">Order #<?=$orderId?> · <?=lfE($orderInfo['service_name']?:'Service')?> · <?=lfE(ucfirst(str_replace('_',' ',$orderInfo['status'])))?></p>
            <?php endif;?>
            <form method="post" class="is-compose">
                <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
                <input type="hidden" name="action" value="new">
                <label>Subject
                    <select name="subject"><?php foreach (SupportInbox::TOPICS as $topic):?>
                        <option <?=($_POST['subject']??'')===$topic?'selected':''?>><?=lfE($topic)?></option>
                    <?php endforeach;?></select>
                </label>
                <label>Message
                    <textarea name="message" rows="6" required maxlength="5000" placeholder="What can we help you with?"><?=lfE($_POST['message']??'')?></textarea>
                </label>
                <button class="il-action"><?=lfIcon('send',16)?> Send ticket</button>
            </form>
        </div>
    <?php elseif (!$ticket):?>
        <div class="il-section-head">
            <div><span class="il-kicker"><?=$staffInbox?'Customer care':'Help center'?></span>
                <h1 class="il-heading"><?=$staffInbox?'Support inbox':'My tickets'?></h1></div>
            <?php if (!$staffInbox):?><a href="tickets.php?new=1" class="il-action"><?=lfIcon('plus',16)?> New ticket</a><?php endif;?>
        </div>
        <?php if (!empty($canWorkTickets)):?>
            <a class="il-light" href="<?=$staffInbox?'tickets.php':'tickets.php?desk=1'?>"><?=lfIcon('support',18)?> <?=$staffInbox?'My tickets':'Open support inbox'?></a>
        <?php endif;?>
        <form class="il-ledger-filter">
            <?php if ($scope):?><input type="hidden" name="desk" value="1"><?php endif;?>
            <input type="search" maxlength="120" name="q" value="<?=lfE($q)?>" aria-label="Search tickets" placeholder="<?=$staffInbox?'Email, ticket, order or subject':'Ticket, order or subject'?>">
            <select name="state" aria-label="Ticket status">
                <?php foreach (SupportInbox::STATES as $key=>$label):?><option value="<?=$key?>" <?=$state===$key?'selected':''?>><?=$label?></option><?php endforeach;?>
            </select>
            <button class="il-action"><?=lfIcon('search',16)?> Filter</button>
        </form>
        <div class="is-line"><span><?=number_format($total)?> <?=$total===1?'ticket':'tickets'?></span>
            <?php if ($state!=='all' || $q!==''):?><a href="<?=lfE($url(['page'=>1,'state'=>'all','q'=>'']))?>">Clear filters</a><?php endif;?>
        </div>
        <?php if (!$tickets):?><div class="il-panel il-empty"><?=lfIcon('support',30)?><h2>No tickets here</h2>
            <?php if (!$staffInbox):?><p>For help with an order, choose Support in your order history.</p>
                <a class="il-light" href="smm_history.php">View orders <?=lfIcon('arrow',16)?></a><?php endif;?>
        </div><?php endif;?>
        <?php foreach ($tickets as $item):?>
            <a class="il-panel is-ticket" href="<?=lfE($url(['id'=>(int)$item['id']]))?>">
                <div class="is-line"><span>#<?=(int)$item['id']?><?php if ($item['smm_order_id']):?> · Order #<?=(int)$item['smm_order_id']?><?php endif;?></span>
                    <strong class="is-state"><?=lfE(SupportInbox::STATES[$item['status']]??'Open')?></strong></div>
                <h2><?=lfE($item['subject'])?> <?=lfIcon('arrow',17)?></h2>
                <small><?=lfE($staffInbox?$item['email'].' · ':'')?><?=date('j M Y · g:i a',strtotime($item['updated_at']))?></small>
            </a>
        <?php endforeach;?>
        <?php if ($ticketPages>1):?><nav class="is-line" aria-label="Ticket pages">
            <?php if ($ticketPage>1):?><a href="<?=lfE($url(['page'=>$ticketPage-1]))?>">Previous</a><?php endif;?>
            <span>Page <?=$ticketPage?> of <?=$ticketPages?></span>
            <?php if ($ticketPage<$ticketPages):?><a href="<?=lfE($url(['page'=>$ticketPage+1]))?>">Next</a><?php endif;?>
        </nav><?php endif;?>
    <?php else:?>
        <div class="il-panel">
            <span class="il-kicker">Ticket #<?=$ticketId?></span><h1 class="il-heading"><?=lfE($ticket['subject'])?></h1>
            <?php if ($staffInbox):?><small><?=lfE($ticket['email'])?></small><?php endif;?>
            <?php if ($ticket['smm_order_id'] && $staffInbox && (!$panelInbox || !$inbox->canSeeOrders)):?>
                <p>Order #<?=(int)$ticket['smm_order_id']?></p>
            <?php elseif ($ticket['smm_order_id'] && $inbox->canSeeOrders):?>
                <p><a href="<?=$staffInbox?'smm_orders.php':'smm_history.php'?>?search=<?=(int)$ticket['smm_order_id']?>">Order #<?=(int)$ticket['smm_order_id']?> <?=lfIcon('arrow',15)?></a></p>
            <?php endif;?>
<?php endif; endif;?>
<?php if ($ticket):?>
            <div id="is-thread" data-state="<?=lfE($ticket['status'])?>">
                <div class="is-line">
                    <span class="is-state"><?=lfE(SupportInbox::STATES[$ticket['status']]??'Open')?></span>
                    <?php if ($before):?><a href="<?=lfE($url(['id'=>$ticketId]))?>">Latest messages</a><?php endif;?>
                </div>
                <?php if ($older):?><a href="<?=lfE($url(['id'=>$ticketId,'before'=>(int)$messages[0]['id']]))?>">Earlier messages</a><?php endif;?>
                <div class="is-messages" role="log" aria-label="Conversation" tabindex="0">
                    <?php foreach ($messages as $m): $mine=$m['sender']===($staffInbox?'admin':'user');?>
                    <div class="is-msg <?=$mine?'is-mine':''?>">
                        <small><?=$m['sender']==='admin'?'Support':'Customer'?> · <?=date('j M, g:i a',strtotime($m['created_at']))?></small>
                        <div><?=lfE($m['message'])?></div>
                    </div>
                    <?php endforeach;?>
                </div>
            </div>
<?php endif;?>
<?php if (!$fragment):?>
    <?php if ($ticket):?>
            <?php if ($ticket['status']!=='closed' && !$before):?>
                <small id="is-sync" role="status"></small>
                <script defer src="<?=lfE(lfAsset('assets/js/support.js'))?>"></script>
                <?php if ($inbox->canReply):?>
                    <form method="post" class="is-compose" id="is-reply">
                        <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
                        <label>Reply<textarea name="message" required rows="3" maxlength="5000" placeholder="Type a reply"><?=lfE($_POST['message']??'')?></textarea></label>
                        <div class="is-line">
                            <button class="il-action" name="action" value="reply"><?=lfIcon('send',16)?> Send reply</button>
                            <?php if ($staffInbox):?>
                                <button class="il-light" name="action" value="close" formnovalidate onclick="return confirm('Close this ticket?')">Close ticket</button>
                            <?php endif;?>
                        </div>
                    </form>
                <?php else:?><p>Read-only access</p><?php endif;?>
            <?php endif;?>
        </div>
    <?php endif;?>
</section>
<?php include __DIR__.($panelInbox?'/../panel/_footer.php':'/../user/_smm_footer.php'); endif;
