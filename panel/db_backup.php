<?php
require_once __DIR__.'/_auth_check.php';
header('Location: system_controls.php?scope=database#backup',true,303);
exit;
