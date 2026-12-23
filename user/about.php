<?php
// One owner profile and one canonical address for both visitors and customers.
require_once __DIR__.'/../includes/helpers.php';
header('Location: '.lfBase('about.php'),true,302);
exit;
